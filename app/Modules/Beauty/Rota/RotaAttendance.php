<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Rota;

use App\Core\Engines\Rota\Contracts\RotaStore;
use App\Core\Support\CompanyContext;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Support\OtherModules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — রোস্টার বনাম হাজিরা (মালিকের চূড়ান্ত পরিকল্পনা §13-58; CO ১৯ ডিসেম্বর ২০২৬):
 *   শাখার প্রতিটা শিফট ধরে HR-এর হাজিরা (hr_attendance) পাশে বসে — এসেছেন, দেরি (কত মিনিট), আসেননি, ছুটি, ছুটির দিন,
 *   হাজিরা লেখা হয়নি, বা কর্মী HR-এ যুক্তই নন। শিফটের সময় আর হাজিরার সময় দুটোই শাখার ঘড়িতে লেখা।
 * ⓘ হাজিরা লেখে HR — এখানে কেবল পড়া, HR-এর কোডে হাত নেই; HR মডিউল বন্ধ থাকলে কিছুই নয়।
 */
final class RotaAttendance
{
    /** দেরির ছাড় — শিফট শুরুর এতো মিনিট পরে এলে তবেই দেরি */
    public const GRACE_MINUTES = 10;

    public const OUTCOMES = ['ok', 'late', 'absent', 'leave', 'holiday', 'missing', 'no_hr'];

    public function __construct(private readonly RotaStore $store) {}

    /**
     * @return list<array{date: string, professional_id: int, name: string, start: string, end: string, outcome: string, in: ?string, out: ?string, late_minutes: int}>
     */
    public function between(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if (! OtherModules::on('hr')) {
            return [];
        }
        $shifts = $this->store->shiftsBetween($branchId, $from, $to);
        if ($shifts === []) {
            return [];
        }
        $pros = Professional::query()->whereIn('id', array_unique(array_column($shifts, 'professional_id')))->get(['id', 'display_name', 'employee_id'])->keyBy('id');
        $employees = $pros->pluck('employee_id')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();

        $marks = [];
        if ($employees !== [] && Schema::hasTable('hr_attendance')) {
            DB::table('hr_attendance')->where('company_id', CompanyContext::id())->whereIn('employee_id', $employees)
                ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
                ->get(['employee_id', 'work_date', 'status', 'is_late', 'in_time', 'out_time'])
                ->each(function ($r) use (&$marks) {
                    $marks[(int) $r->employee_id.'|'.substr((string) $r->work_date, 0, 10)] = $r;
                });
        }

        $rows = [];
        foreach ($shifts as $s) {
            $pro = $pros->get($s['professional_id']);
            $employee = $pro?->employee_id ? (int) $pro->employee_id : null;
            $mark = $employee !== null ? ($marks[$employee.'|'.$s['date']] ?? null) : null;
            $in = $mark?->in_time ? substr((string) $mark->in_time, 0, 5) : null;
            $late = $in !== null ? max(0, self::minutes($in) - self::minutes($s['start'])) : 0;
            $outcome = match (true) {
                $employee === null => 'no_hr',
                $mark === null => 'missing',
                $mark->status === 'absent' => 'absent',
                $mark->status === 'leave' => 'leave',
                $mark->status === 'holiday' => 'holiday',
                (bool) $mark->is_late || $late > self::GRACE_MINUTES => 'late',
                default => 'ok',
            };
            $rows[] = ['date' => $s['date'], 'professional_id' => (int) $s['professional_id'], 'name' => (string) ($pro?->display_name ?? '—'),
                'start' => $s['start'], 'end' => $s['end'], 'outcome' => $outcome, 'in' => $in,
                'out' => $mark?->out_time ? substr((string) $mark->out_time, 0, 5) : null, 'late_minutes' => $outcome === 'late' ? $late : 0];
        }
        usort($rows, fn ($a, $b) => [$a['date'], $a['start'], $a['name']] <=> [$b['date'], $b['start'], $b['name']]);

        return $rows;
    }

    private static function minutes(string $hm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hm) + [0, 0]);

        return $h * 60 + $m;
    }
}
