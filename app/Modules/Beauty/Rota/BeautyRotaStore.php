<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Rota;

use App\Core\Engines\Rota\Contracts\RotaStore;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Booking\BeautyWorkingTime;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Shift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — রোস্টার ইঞ্জিনের ডাটা-দরজা ([[RotaEngine]]): CO-র bw_shifts (নতুন শিফট-টেবিল নয়), ছুটি HR থেকে
 *   ([[BeautyWorkingTime::onLeave()]]), বুকিং bw_appointments/lines — শাখার সময়-অঞ্চলে (bw_branch_profiles.timezone)।
 */
final class BeautyRotaStore implements RotaStore
{
    /** ⓘ বাতিল/না-আসা/সরানো বুকিং গোনা হয় না */
    private const DEAD = ['cancelled', 'no_show', 'rescheduled'];

    public function shiftsOn(int $professionalId, string $date): array
    {
        return Shift::query()->where('professional_id', $professionalId)->whereDate('date', $date)->get(['branch_id', 'start', 'end'])
            ->map(fn (Shift $s): array => ['branch_id' => (int) $s->branch_id, 'start' => substr((string) $s->start, 0, 5), 'end' => substr((string) $s->end, 0, 5)])->all();
    }

    public function save(int $professionalId, int $branchId, string $date, string $start, string $end, array $breaks, ?int $by): void
    {
        $shift = Shift::query()->lockForUpdate()->where('professional_id', $professionalId)->where('branch_id', $branchId)->whereDate('date', $date)->first()
            ?? new Shift(['professional_id' => $professionalId, 'branch_id' => $branchId, 'date' => $date]);
        // ⓘ breaks json string — CO-র পড়ার পথ json_decode করে ([[BeautyWorkingTime]])
        $shift->forceFill(['start' => $start, 'end' => $end, 'breaks' => $breaks === [] ? null : json_encode($breaks)])->save();
    }

    public function delete(int $professionalId, int $branchId, string $date): bool
    {
        return Shift::query()->where('professional_id', $professionalId)->where('branch_id', $branchId)->whereDate('date', $date)->get()
            ->each(fn (Shift $s) => $s->delete())->isNotEmpty();
    }

    public function onLeave(int $professionalId, string $date): bool
    {
        return BeautyWorkingTime::onLeave($professionalId, $date);
    }

    public function bookingsOutside(int $professionalId, int $branchId, string $date, ?string $start, ?string $end, array $breaks = []): int
    {
        $tz = $this->tz($branchId);
        $dayStart = CarbonImmutable::parse($date.' 00:00', $tz);
        $lines = DB::table('bw_appointment_lines as l')->join('bw_appointments as a', 'a.id', '=', 'l.appointment_id')->where('a.company_id', CompanyContext::id())
            ->where('l.professional_id', $professionalId)->where('a.branch_id', $branchId)->whereNotIn('a.state', self::DEAD)
            ->where('l.starts_at', '>=', $dayStart->utc())->where('l.starts_at', '<', $dayStart->addDay()->utc())
            ->get(['l.starts_at', 'l.ends_at']);
        if ($start === null || $end === null) {
            return $lines->count();
        }
        $from = CarbonImmutable::parse($date.' '.$start, $tz)->utc();
        $to = CarbonImmutable::parse($date.' '.$end, $tz)->utc();

        // ⓘ বিরতির ভেতরে (একটুও ছুঁলে) পড়া বুকিংও বাইরে — নইলে ক্যালেন্ডারে বুকিং বিরতির ওপর বসে থাকে (Tab2-এর review, CO ১৯ ডিসেম্বর)
        $gaps = array_map(fn (array $b): array => [CarbonImmutable::parse($date.' '.$b[0], $tz)->utc(), CarbonImmutable::parse($date.' '.$b[1], $tz)->utc()], $breaks);

        return $lines->filter(function ($l) use ($from, $to, $gaps): bool {
            $s = CarbonImmutable::parse((string) $l->starts_at, 'UTC');
            $e = CarbonImmutable::parse((string) $l->ends_at, 'UTC');
            if ($s->lt($from) || $e->gt($to)) {
                return true;
            }
            foreach ($gaps as [$a, $b]) {
                if ($s->lt($b) && $a->lt($e)) {
                    return true;
                }
            }

            return false;
        })->count();
    }

    public function shiftsBetween(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return Shift::query()->where('branch_id', $branchId)->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())
            ->orderBy('date')->get(['professional_id', 'date', 'start', 'end', 'breaks'])
            ->map(fn (Shift $s): array => ['professional_id' => (int) $s->professional_id, 'date' => CarbonImmutable::parse((string) $s->date)->toDateString(),
                'start' => substr((string) $s->start, 0, 5), 'end' => substr((string) $s->end, 0, 5),
                'breaks' => array_values(array_filter((array) (json_decode((string) $s->breaks, true) ?: []), fn ($b): bool => is_array($b) && count($b) === 2))])->all();
    }

    public function people(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $listed = DB::table('bw_professional_branches')->where('company_id', CompanyContext::id())->where('branch_id', $branchId)
            ->where(fn ($q) => $q->whereNull('from')->orWhereDate('from', '<=', $to->toDateString()))
            ->where(fn ($q) => $q->whereNull('to')->orWhereDate('to', '>=', $from->toDateString()))->select('professional_id');
        $shifted = Shift::query()->where('branch_id', $branchId)->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->select('professional_id');

        return Professional::query()->where('active', true)
            ->where(fn ($q) => $q->where('home_branch_id', $branchId)->orWhereIn('id', $listed)->orWhereIn('id', $shifted))
            ->orderBy('display_name')->get(['id', 'display_name', 'home_branch_id'])
            ->map(fn (Professional $p): array => ['id' => (int) $p->id, 'name' => (string) $p->display_name, 'home_branch_id' => $p->home_branch_id !== null ? (int) $p->home_branch_id : null])->all();
    }

    private function tz(int $branchId): string
    {
        return (string) (DB::table('bw_branch_profiles')->where('company_id', CompanyContext::id())->where('branch_id', $branchId)->value('timezone') ?: 'Asia/Dhaka');
    }
}
