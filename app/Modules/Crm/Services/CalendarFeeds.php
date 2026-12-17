<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\CalendarFeed;
use App\Modules\Sales\Models\Lead;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * "আমার দিন" নিজের ক্যালেন্ডারে — iCal (RFC 5545) ফিড; Google, Outlook, Apple "URL দিয়ে ক্যালেন্ডার যোগ" করে পড়ে।
 *
 * ⭐ একজনের নিজের কাজ (খোলা আর শেষ; বাতিল দেখায় CANCELLED) — ৩০ দিন আগে থেকে ৯০ দিন সামনে।
 * ⭐ লিংকের চাবি কেবল sha256-এ; লিংক একবারই দেখানো হয় — হারালে নতুন বানালে আগেরটা বন্ধ।
 * ⛔ ক্যালেন্ডারে যায় কেবল কাজের ধরন, বিষয়, জায়গা আর লিডের নাম — ফোন, ইমেইল বা ফলের লেখা নয় (ক্যালেন্ডার অন্য কোম্পানির সার্ভারে থাকে)।
 * ⓘ সময় UTC-তে (…Z) — ক্যালেন্ডার নিজের সময়-অঞ্চলে দেখায়।
 */
final class CalendarFeeds
{
    /** @return string নতুন খোলা চাবি (একবারই) — আগের লিংক বন্ধ */
    public function issue(int $companyId, int $userId): string
    {
        $token = Str::random(48);
        CalendarFeed::query()->updateOrCreate(['company_id' => $companyId, 'user_id' => $userId],
            ['token_hash' => hash('sha256', $token), 'last_read_at' => null]);

        return $token;
    }

    public function stop(int $companyId, int $userId): void
    {
        CalendarFeed::query()->where('company_id', $companyId)->where('user_id', $userId)->delete();
    }

    public function find(string $token): ?CalendarFeed
    {
        return CalendarFeed::query()->withoutGlobalScopes()->where('token_hash', hash('sha256', $token))->first();
    }

    public function ics(CalendarFeed $feed, ?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();
        $rows = Activity::query()->withoutGlobalScopes()->where('company_id', $feed->company_id)->where('owner_user_id', $feed->user_id)
            ->whereBetween('due_at', [$now->subDays(30), $now->addDays(90)])->orderBy('due_at')->limit(2000)->get();
        $leads = Lead::query()->withoutGlobalScopes()->whereKey($rows->pluck('lead_id')->filter()->unique()->all())->pluck('name', 'id');
        $host = (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'abos');
        $stamp = $now->utc()->format('Ymd\THis\Z');

        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//ABOS//CRM My day//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'X-WR-CALNAME:'.self::text(__('crm::activity.title')), 'REFRESH-INTERVAL;VALUE=DURATION:PT1H', 'X-PUBLISHED-TTL:PT1H'];
        foreach ($rows as $a) {
            $start = CarbonImmutable::parse($a->due_at)->utc();
            $end = $start->addMinutes(max(5, (int) ($a->duration_minutes ?: 30)));
            $who = $a->lead_id ? ($leads[$a->lead_id] ?? null) : null;
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:crm-activity-'.($a->public_id ?? $a->id).'@'.$host;
            $lines[] = 'DTSTAMP:'.$stamp;
            $lines[] = 'DTSTART:'.$start->format('Ymd\THis\Z');
            $lines[] = 'DTEND:'.$end->format('Ymd\THis\Z');
            $lines[] = 'SUMMARY:'.self::text(__('crm::activity.kind.'.$a->kind).': '.$a->subject.($who ? ' — '.$who : ''));
            if ($a->location) {
                $lines[] = 'LOCATION:'.self::text((string) $a->location);
            }
            $lines[] = 'STATUS:'.($a->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED');
            $lines[] = 'TRANSP:'.($a->kind === 'todo' ? 'TRANSPARENT' : 'OPAQUE');
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines))."\r\n";
    }

    /** RFC 5545 §3.3.11 — \ ; , আর নতুন লাইন */
    public static function text(string $value): string
    {
        return str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\\,', '\\n', '\\n', ''], $value);
    }

    /** RFC 5545 §3.1 — ৭৫ অক্টেটের পরে ভাঁজ (CRLF + একটা ফাঁকা), UTF-8 অক্ষর ভাঙে না */
    public static function fold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        $width = 0;
        $limit = 75;
        foreach (mb_str_split($line) as $char) {
            $bytes = strlen($char);
            if ($width + $bytes > $limit) {
                $out .= "\r\n ";
                $width = 1;
                $limit = 75;
            }
            $out .= $char;
            $width += $bytes;
        }

        return $out;
    }
}
