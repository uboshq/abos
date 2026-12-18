<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Commission;

use App\Core\Engines\Commission\Contracts\CommissionStore;
use App\Core\Engines\Schedule\ScheduleEngine;
use App\Modules\Beauty\Models\Commission\CommissionLine;
use App\Modules\Beauty\Models\Commission\PayTerm;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Beauty\Models\Tip;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — কমিশন ইঞ্জিনের ডাটা-দরজা ([[CommissionEngine]]): bw_pay_terms + bw_commission_plans, bw_commission_lines;
 *   আবার-বুকিং bw_appointments থেকে, পুলের টিপ bw_tips থেকে (abos-64), কাজের মিনিট Schedule ইঞ্জিন থেকে (শিফট − বিরতি − ছুটি)।
 */
final class BeautyCommissionStore implements CommissionStore
{
    public function __construct(private readonly ScheduleEngine $schedule) {}

    public function terms(int $professionalId): ?array
    {
        // ⓘ ধরন কর্মীর সারিতে (bw_professionals.engagement, CO ১৯ ডিসেম্বর: "এক জিনিস এক জায়গায়"); হার/ভাড়া bw_pay_terms-এ
        $engagement = Professional::query()->whereKey($professionalId)->value('engagement');
        if ($engagement === null) {
            return null;
        }
        $t = PayTerm::query()->with('plan')->where('professional_id', $professionalId)->first();

        return ['model' => (string) $engagement, 'rules' => $t?->plan !== null && $t->plan->active ? (array) $t->plan->rules : [],
            'rent_amount' => $t?->rent_amount !== null ? (string) $t->rent_amount : null,
            'freelance_percent' => $t?->freelance_percent !== null ? (string) $t->freelance_percent : null];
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
        return bcadd((string) (Tip::acrossBranches()->where('branch_id', $branchId)->whereNull('professional_id')
            ->whereDate('created_at', $day->toDateString())->sum('amount') ?: '0'), '0', 4);
    }

    public function poolDays(string $period): array
    {
        [$from, $to] = \App\Core\Engines\Commission\CommissionEngine::month($period);

        return Tip::acrossBranches()->whereNull('professional_id')->whereBetween('created_at', [$from, $to->endOfDay()])
            ->selectRaw('branch_id, DATE(created_at) as d')->groupBy('branch_id', DB::raw('DATE(created_at)'))->get()
            ->map(fn ($r): array => ['branch_id' => (int) $r->branch_id, 'day' => (string) $r->d])->all();
    }

    public function directTips(string $period): array
    {
        [$from, $to] = \App\Core\Engines\Commission\CommissionEngine::month($period);

        return Tip::acrossBranches()->whereNotNull('professional_id')->whereBetween('created_at', [$from, $to->endOfDay()])->get(['id', 'branch_id', 'professional_id', 'amount'])
            ->map(fn (Tip $t): array => ['ref' => 'tip:'.$t->id, 'branch_id' => $t->branch_id !== null ? (int) $t->branch_id : null,
                'professional_id' => (int) $t->professional_id, 'amount' => bcadd((string) $t->amount, '0', 4)])->all();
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
        $pros = Professional::query()->where('employee_id', $employeeId)->where('engagement', 'staff')->pluck('id');
        $lines = CommissionLine::query()->whereIn('professional_id', $pros)->where('period', $period)->where('state', 'approved')->whereNull('payroll_ref')->get(['id', 'source', 'amount']);

        return ['commission' => $lines->where('source', '!=', 'tip')->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0'),
            'tips' => $lines->where('source', 'tip')->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0'),
            'ids' => $lines->pluck('id')->map(fn ($id): int => (int) $id)->all()];
    }

    public function markPaid(array $ids, string $payrollRef): void
    {
        CommissionLine::query()->whereKey($ids)->where('state', 'approved')->update(['state' => 'paid', 'payroll_ref' => $payrollRef]);
        // ⓘ নাম-ধরা টিপের সারিতেও বেতনের সূত্র (abos-64 এটা খালি রেখেছেন HR-এর জন্য)
        Tip::acrossBranches()->whereIn('id', $this->tipIds($ids))->whereNull('paid_ref')->update(['paid_ref' => $payrollRef]);
    }

    /** @param list<int> $lineIds @return list<int> */
    private function tipIds(array $lineIds): array
    {
        return CommissionLine::query()->whereKey($lineIds)->where('source', 'tip')->where('source_ref', 'like', 'tip:%')->pluck('source_ref')
            ->map(fn (string $r): int => (int) substr($r, 4))->all();
    }

    /** নিশ্চিত বেতন বাতিল — সেই রানের সারি আবার অনুমোদিত, পাওনা */
    public function unpay(string $payrollRef): void
    {
        CommissionLine::query()->where('payroll_ref', $payrollRef)->update(['state' => 'approved', 'payroll_ref' => null]);
        Tip::acrossBranches()->where('paid_ref', $payrollRef)->update(['paid_ref' => null]);
    }
}
