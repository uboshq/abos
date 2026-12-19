<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Journey;

use App\Core\Engines\Booking\BookingFlow;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Support\BranchClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — স্পা-দিনের যাত্রাপথ (মালিকের চূড়ান্ত পরিকল্পনা §13-94; CO ১৯ ডিসেম্বর ২০২৬):
 *   এক বুকিংয়ের লাইনগুলো সময় ধরে — কখন, কোন রুমে (লাইনের রিসোর্স-ধরা), কে করবেন (লাইনের কর্মী আর সহকারী);
 *   আর শাখার আজকের সব যাত্রার "এখন কোথায়" — চলছে, পরেরটা, শেষ।
 * ⓘ কেবল পড়া — বুকিং ইঞ্জিন বা লাইনে কিছু লেখা নয়; রুম আসে bw_slot_holds-এর 'resource' ধরা থেকে, যা বুকিংয়ের সময় বসে।
 */
final class SpaJourney
{
    /** এসব অবস্থার বুকিং আজকের যাত্রায় নেই */
    private const DEAD = [BookingFlow::CANCELLED, BookingFlow::NO_SHOW, BookingFlow::RESCHEDULED];

    /**
     * @return list<array{line_id: int, service: string, starts: CarbonImmutable, ends: CarbonImmutable, rooms: list<string>, people: list<string>, state: string}>
     */
    public function steps(Appointment $appointment, ?CarbonImmutable $now = null): array
    {
        $tz = BranchClock::zone((int) $appointment->branch_id);
        $now ??= CarbonImmutable::now();
        $lines = AppointmentLine::query()->where('appointment_id', $appointment->id)->orderBy('starts_at')->orderBy('id')->get();
        if ($lines->isEmpty()) {
            return [];
        }
        $ids = $lines->pluck('id')->all();
        $rooms = DB::table('bw_slot_holds as h')->join('bw_resources as r', 'r.id', '=', 'h.holder_id')
            ->where('h.company_id', CompanyContext::id())->where('h.holder', 'resource')->whereIn('h.appointment_line_id', $ids)
            ->select('h.appointment_line_id', 'r.name')->distinct()->get()->groupBy('appointment_line_id')
            ->map(fn ($g) => $g->pluck('name')->map(fn ($n) => (string) $n)->sort()->values()->all());
        $helpers = DB::table('bw_appointment_line_staff as s')->join('bw_professionals as p', 'p.id', '=', 's.professional_id')
            ->where('s.company_id', CompanyContext::id())->whereIn('s.appointment_line_id', $ids)
            ->select('s.appointment_line_id', 'p.display_name')->get()->groupBy('appointment_line_id')
            ->map(fn ($g) => $g->pluck('display_name')->map(fn ($n) => (string) $n)->all());
        $leads = DB::table('bw_professionals')->where('company_id', CompanyContext::id())
            ->whereIn('id', $lines->pluck('professional_id')->filter()->all() ?: [0])->pluck('display_name', 'id');
        $services = DB::table('bw_services')->where('company_id', CompanyContext::id())->whereIn('id', $lines->pluck('service_id')->all())
            ->get(['id', 'name_en', 'name_bn'])->keyBy('id');
        $bn = app()->getLocale() === 'bn';
        $done = in_array($appointment->state, [BookingFlow::COMPLETED, BookingFlow::PARTLY_DONE], true);

        $steps = [];
        foreach ($lines as $line) {
            $starts = CarbonImmutable::parse((string) $line->getRawOriginal('starts_at'), 'UTC');
            $ends = CarbonImmutable::parse((string) $line->getRawOriginal('ends_at'), 'UTC');
            $svc = $services->get($line->service_id);
            $people = array_values(array_unique(array_filter([
                $line->professional_id ? (string) ($leads[$line->professional_id] ?? '') : '', ...($helpers[$line->id] ?? []),
            ])));
            $steps[] = [
                'line_id' => (int) $line->id,
                'service' => (string) ($bn && filled($svc?->name_bn) ? $svc->name_bn : ($svc?->name_en ?? '—')),
                'starts' => $starts->setTimezone($tz), 'ends' => $ends->setTimezone($tz),
                'rooms' => $rooms[$line->id] ?? [], 'people' => $people,
                'state' => match (true) {
                    $done || $now->greaterThanOrEqualTo($ends) => 'done',
                    $now->greaterThanOrEqualTo($starts) => 'now',
                    default => 'next',
                },
            ];
        }

        return $steps;
    }

    /**
     * শাখার আজকের প্রতিটা চালু বুকিং (একাধিক লাইন) — এখন কোন ধাপে।
     *
     * @return list<array{appointment: Appointment, steps: list<array<string, mixed>>, current: ?array<string, mixed>, next: ?array<string, mixed>}>
     */
    public function today(int $branchId, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $day = BranchClock::today($branchId, $now);
        // ⓘ শাখার দিনের শুরু আর শেষ, UTC-তে (বুকিংয়ের সময় UTC-তে রাখা)
        $from = CarbonImmutable::parse($day->toDateString(), BranchClock::zone($branchId))->utc();
        $to = $from->addDay();
        $multi = AppointmentLine::query()->select('appointment_id')->groupBy('appointment_id')->havingRaw('COUNT(*) > 1');
        $bookings = Appointment::query()->where('branch_id', $branchId)->whereNotIn('state', self::DEAD)
            ->where('starts_at', '>=', $from->format('Y-m-d H:i:s'))->where('starts_at', '<', $to->format('Y-m-d H:i:s'))
            ->whereIn('id', $multi)->orderBy('starts_at')->get();

        $out = [];
        foreach ($bookings as $a) {
            $steps = $this->steps($a, $now);
            $out[] = ['appointment' => $a, 'steps' => $steps,
                'current' => collect($steps)->firstWhere('state', 'now'), 'next' => collect($steps)->firstWhere('state', 'next')];
        }

        return $out;
    }
}
