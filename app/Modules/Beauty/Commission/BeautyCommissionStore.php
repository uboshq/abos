<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Commission;

use App\Core\Engines\Commission\Contracts\CommissionStore;
use App\Core\Engines\Schedule\ScheduleEngine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\PayTerm;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ বিউটি — কমিশন ইঞ্জিনের ডাটা-দরজা ([[CommissionEngine]]): bw_pay_terms + bw_commission_plans, bw_commission_lines;
 *   আবার-বুকিং bw_appointments থেকে, পুলের টিপ bw_tips থেকে (abos-64), কাজের মিনিট Schedule ইঞ্জিন থেকে (শিফট − বিরতি − ছুটি)।
 */
final class BeautyCommissionStore implements CommissionStore
{
    public function __construct(private readonly ScheduleEngine $schedule) {}

    public function terms(int $professionalId): ?array
    {
        $t = PayTerm::query()->with('plan')->where('professional_id', $professionalId)->first();
        if ($t === null) {
            return null;
        }

        return ['model' => (string) $t->model, 'rules' => $t->plan !== null && $t->plan->active ? (array) $t->plan->rules : [],
            'rent_amount' => $t->rent_amount !== null ? (string) $t->rent_amount : null,
            'freelance_percent' => $t->freelance_percent !== null ? (string) $t->freelance_percent : null];
    }

    public function addLine(array $line): bool
    {
        if (CommissionLine::query()->where('professional_id', $line['professional_id'])->where('source', $line['source'])->where('source_ref', $line['source_ref'])->exists()) {
            return false;
        }
        try {
            CommissionLine::query()->create([...$line, 'state' => 'open']);
        } catch (QueryException $e) {
            // ⓘ একই মুহূর্তে দুই ডাক — unique (bwcml_once) দেয়াল; দ্বিতীয়টা কিছু না করে ফেরে
            if (str_contains($e->getMessage(), 'bwcml_once') || str_contains(strtolower($e->getMessage()), 'unique')) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    public function linesByRef(string $sourceRef): array
    {
        return CommissionLine::query()->where('source_ref', $sourceRef)->get()
            ->map(fn (CommissionLine $l): array => ['professional_id' => (int) $l->professional_id, 'branch_id' => $l->branch_id !== null ? (int) $l->branch_id : null,
                'source' => (string) $l->source, 'base' => (string) $l->base, 'amount' => (string) $l->amount, 'period' => (string) $l->period])->all();
    }

    public function sums(int $professionalId, string $period, string $source): array
    {
        $row = CommissionLine::query()->where('professional_id', $professionalId)->where('period', $period)->where('source', $source)
            ->selectRaw('COALESCE(SUM(base), 0) as b, COALESCE(SUM(amount), 0) as a')->first();

        return ['base' => bcadd((string) ($row->b ?? '0'), '0', 4), 'amount' => bcadd((string) ($row->a ?? '0'), '0', 4)];
    }

    public function professionals(string $period): array
    {
        return CommissionLine::query()->where('period', $period)->distinct()->pluck('professional_id')
            ->merge(PayTerm::query()->pluck('professional_id'))->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }

    public function rebookings(int $professionalId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $visits = DB::table('bw_appointments as a')->join('bw_appointment_lines as l', 'l.appointment_id', '=', 'a.id')
            ->where('l.professional_id', $professionalId)->where('a.state', 'completed')->whereNotNull('a.customer_id')
            ->whereBetween('a.starts_at', [$from->utc(), $to->utc()])->distinct()->get(['a.id', 'a.customer_id', 'a.starts_at', 'a.ends_at']);
        $n = 0;
        foreach ($visits as $v) {
            $day = CarbonImmutable::parse((string) $v->starts_at);
            if (DB::table('bw_appointments')->where('customer_id', $v->customer_id)->where('id', '!=', $v->id)
                ->whereNotIn('state', ['cancelled', 'no_show'])->whereBetween('created_at', [$day, $day->addHours(12)])
                ->where('starts_at', '>', $v->ends_at)->exists()) {
                $n++;
            }
        }

        return $n;
    }

    public function pooledTips(int $branchId, CarbonImmutable $day): string
    {
        if (! Schema::hasTable('bw_tips') || ! Schema::hasColumn('bw_tips', 'branch_id')) {
            return '0';
        }

        return bcadd((string) (DB::table('bw_tips')->where('branch_id', $branchId)->whereNull('professional_id')
            ->whereDate('created_at', $day->toDateString())->sum('amount') ?: '0'), '0', 4);
    }

    public function minutesWorked(int $branchId, CarbonImmutable $day): array
    {
        $out = [];
        foreach (DB::table('bw_shifts')->where('branch_id', $branchId)->whereDate('date', $day->toDateString())->distinct()->pluck('professional_id') as $pro) {
            $m = 0;
            foreach ($this->schedule->workable((int) $pro, $branchId, $day) as [$a, $b]) {
                $m += (int) $a->diffInMinutes($b);
            }
            $out[(int) $pro] = $m;
        }

        return $out;
    }

    public function lockOpen(string $period, ?int $professionalId): array
    {
        return CommissionLine::query()->lockForUpdate()->where('period', $period)->where('state', 'open')
            ->when($professionalId !== null, fn ($q) => $q->where('professional_id', $professionalId))->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function markApproved(array $ids, ?int $by): void
    {
        CommissionLine::query()->whereKey($ids)->where('state', 'open')->update(['state' => 'approved', 'approved_by' => $by, 'approved_at' => now()]);
    }

    public function payable(int $employeeId, string $period): array
    {
        $pros = DB::table('bw_professionals as p')->join('bw_pay_terms as t', 't.professional_id', '=', 'p.id')
            ->where('p.employee_id', $employeeId)->where('t.model', 'employee')->pluck('p.id');
        $lines = CommissionLine::query()->whereIn('professional_id', $pros)->where('period', $period)->where('state', 'approved')->whereNull('payroll_ref')->get(['id', 'source', 'amount']);

        return ['commission' => $lines->where('source', '!=', 'tip')->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0'),
            'tips' => $lines->where('source', 'tip')->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0'),
            'ids' => $lines->pluck('id')->map(fn ($id): int => (int) $id)->all()];
    }

    public function markPaid(array $ids, string $payrollRef): void
    {
        CommissionLine::query()->whereKey($ids)->where('state', 'approved')->update(['state' => 'paid', 'payroll_ref' => $payrollRef]);
    }

    /** নিশ্চিত বেতন বাতিল — সেই রানের সারি আবার অনুমোদিত, পাওনা */
    public function unpay(string $payrollRef): void
    {
        CommissionLine::query()->where('payroll_ref', $payrollRef)->update(['state' => 'approved', 'payroll_ref' => null]);
    }
}
