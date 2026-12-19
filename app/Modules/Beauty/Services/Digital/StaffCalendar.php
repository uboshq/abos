<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Models\Professional;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Beauty plan row 18 - a professional's bookings as an iCalendar feed (RFC 5545) her phone calendar subscribes to.
 *
 * - the link is a random 40-letter token; only its sha256 is kept (bw_professionals.calendar_token_hash); a new link ends the
 *   old one, "remove" ends it; an inactive professional's link does not open
 * - read-only; the feed carries the service, the branch and the time - never the customer's name, phone or notes (a phone
 *   calendar syncs to a third party)
 * - her lines and the lines she shares (bw_appointment_line_staff), from PAST_DAYS back to AHEAD_DAYS ahead, live states only;
 *   a requested booking is TENTATIVE
 */
final class StaffCalendar
{
    public const PAST_DAYS = 7;

    public const AHEAD_DAYS = 60;

    public const MAX_EVENTS = 500;

    public const STATES = [BookingFlow::REQUESTED, BookingFlow::CONFIRMED, BookingFlow::ARRIVED, BookingFlow::IN_SERVICE];

    /** A new link (the old one stops); returns the token - shown once, never stored */
    public function issue(Professional $professional): string
    {
        $token = Str::random(40);
        $professional->forceFill(['calendar_token_hash' => hash('sha256', $token)])->save();

        return $token;
    }

    public function revoke(Professional $professional): void
    {
        $professional->forceFill(['calendar_token_hash' => null])->save();
    }

    public function forToken(string $token): ?Professional
    {
        if (preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return null;
        }

        return Professional::acrossAllCompanies()->where('calendar_token_hash', hash('sha256', $token))->where('active', true)->first();
    }

    public function ics(Professional $professional): string
    {
        $companyId = (int) $professional->company_id;
        $proId = (int) $professional->id;
        $now = CarbonImmutable::now('UTC');
        $bn = app()->getLocale() === 'bn';

        $shared = DB::table('bw_appointment_line_staff')->where('company_id', $companyId)->where('professional_id', $proId)->select('appointment_line_id');
        $rows = DB::table('bw_appointment_lines as l')
            ->join('bw_appointments as a', 'a.id', '=', 'l.appointment_id')
            ->join('bw_services as s', 's.id', '=', 'l.service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->where('l.company_id', $companyId)->where('a.company_id', $companyId)->where('s.company_id', $companyId)
            ->where(fn ($q) => $q->where('l.professional_id', $proId)->orWhereIn('l.id', $shared))
            ->whereIn('a.state', self::STATES)
            ->whereBetween('l.starts_at', [$now->subDays(self::PAST_DAYS)->format('Y-m-d H:i:s'), $now->addDays(self::AHEAD_DAYS)->format('Y-m-d H:i:s')])
            ->orderBy('l.starts_at')->limit(self::MAX_EVENTS)
            ->get(['l.id', 'l.starts_at', 'l.ends_at', 'a.public_id', 'a.state', 's.name_en', 's.name_bn', 'b.name_en as branch_en', 'b.name_bn as branch_bn']);

        $out = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//ABOS//Beauty staff calendar//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:'.$this->text((string) $professional->display_name), 'X-PUBLISHED-TTL:PT15M', 'REFRESH-INTERVAL;VALUE=DURATION:PT15M',
        ];
        foreach ($rows as $r) {
            $service = $bn && filled($r->name_bn) ? (string) $r->name_bn : (string) $r->name_en;
            $branch = $bn && filled($r->branch_bn) ? (string) $r->branch_bn : (string) $r->branch_en;
            array_push($out,
                'BEGIN:VEVENT',
                'UID:'.$r->public_id.'-'.$r->id.'@beauty.abos',
                'DTSTAMP:'.$now->format('Ymd\THis\Z'),
                'DTSTART:'.CarbonImmutable::parse((string) $r->starts_at, 'UTC')->format('Ymd\THis\Z'),
                'DTEND:'.CarbonImmutable::parse((string) $r->ends_at, 'UTC')->format('Ymd\THis\Z'),
                'SUMMARY:'.$this->text($service),
                'LOCATION:'.$this->text($branch),
                'STATUS:'.($r->state === BookingFlow::REQUESTED ? 'TENTATIVE' : 'CONFIRMED'),
                'TRANSP:OPAQUE',
                'END:VEVENT',
            );
        }
        $out[] = 'END:VCALENDAR';

        return implode("\r\n", array_map(fn (string $l) => $this->fold($l), $out))."\r\n";
    }

    /** RFC 5545 3.3.11 - TEXT escapes */
    private function text(string $s): string
    {
        return str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\\,', '\\n', '\\n', '\\n'], $s);
    }

    /** RFC 5545 3.1 - lines longer than 75 octets fold (CRLF + space), never inside a UTF-8 letter */
    private function fold(string $line): string
    {
        $parts = [];
        $limit = 75;
        while (strlen($line) > $limit) {
            $cut = $limit;
            while ($cut > 0 && (ord($line[$cut]) & 0xC0) === 0x80) {
                $cut--;
            }
            $parts[] = substr($line, 0, $cut);
            $line = substr($line, $cut);
            $limit = 74;
        }
        $parts[] = $line;

        return implode("\r\n ", $parts);
    }
}
