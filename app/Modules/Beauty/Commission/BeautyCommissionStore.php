<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Commission;

use App\Core\Engines\Commission\Contracts\CommissionStore;
use App\Core\Engines\Schedule\ScheduleEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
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
    public function __construct(private readonly ScheduleEngine $schedule, private readonly SettingsService $settings) {}

    public function terms(int $professionalId): ?array
    {
        // ⓘ ধরন কর্মীর সারিতে (bw_professionals.engagement, CO ১৯ ডিসেম্বর: "এক জিনিস এক জায়গায়"); হার/ভাড়া bw_pay_terms-এ
        $engagement = Professional::query()->whereKey($professionalId)->value('engagement');
        if ($engagement === null) {
            return null;
        }
        $t = PayTerm::query()->with('plan')->where('professional_id', $professionalId)->first();

        // ⓘ সবচেয়ে নির্দিষ্টটা জেতে: কর্মীর নিজের নিয়ম পরিকল্পনার ওপরে, সেবা ধরে নিয়ম চাবি ধরে মেলে
        $plan = $t?->plan !== null && $t->plan->active ? (array) $t->plan->rules : [];
        $own = (array) ($t?->rules ?? []);
        $rules = array_replace($plan, array_diff_key($own, ['per_service' => 1]));
        $perService = (array) ($own['per_service'] ?? []) + (array) ($plan['per_service'] ?? []);
        if ($perService !== []) {
            $rules['per_service'] = $perService;
        }

        return ['model' => (string) $engagement, 'rules' => $rules,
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
            // ⓘ একই মুহূর্তে দুই ডাক — unique (bwcml_once) দেয়াল; দ্বিতীয়টা কিছু না করে ফেরে। অন্য যেকোনো ভাঙা (public_id …) ছুড়ে দেয়:
            //   সারিটা সত্যিই আছে কি না আবার দেখে ঠিক করে (বার্তার ভাষা ডাটাবেস ভেদে আলাদা)
            if (CommissionLine::query()->where('professional_id', $line['professional_id'])->where('source', $line['source'])->where('source_ref', $line['source_ref'])->exists()) {
                return false;
            }
            throw $e;
        }

        return true;
    }

    public function fillZeroLine(string $sourceRef, int $professionalId, string $source, string $base, string $amount): bool
    {
        return DB::transaction(function () use ($sourceRef, $professionalId, $source, $base, $amount): bool {
            $line = CommissionLine::query()->where('source_ref', $sourceRef)->where('professional_id', $professionalId)->where('source', $source)
                ->where('state', 'open')->whereNull('accrual_ref')->whereNull('payroll_ref')->where('base', 0)->where('amount', 0)->lockForUpdate()->first();
            if ($line === null) {
                return false;
            }
            $line->fill(['base' => $base, 'amount' => $amount])->save();

            return true;
        });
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
        $visits = DB::table('bw_appointments as a')->join('bw_appointment_lines as l', 'l.appointment_id', '=', 'a.id')->where('a.company_id', CompanyContext::id())
            ->where('l.professional_id', $professionalId)->where('a.state', 'completed')->whereNotNull('a.customer_id')
            ->whereBetween('a.starts_at', [$from->utc(), $to->utc()])->distinct()->get(['a.id', 'a.customer_id', 'a.starts_at', 'a.ends_at']);
        $n = 0;
        foreach ($visits as $v) {
            $day = CarbonImmutable::parse((string) $v->starts_at);
            if (DB::table('bw_appointments')->where('company_id', CompanyContext::id())->where('customer_id', $v->customer_id)->where('id', '!=', $v->id)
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
            ->where('posted_on', $day->toDateString())->sum('amount') ?: '0'), '0', 4);
    }

    public function poolShares(int $branchId, CarbonImmutable $day): array
    {
        $ref = 'pool:'.$branchId.':'.$day->toDateString();
        $lines = CommissionLine::query()->lockForUpdate()->where('source', 'tip')
            ->where(fn ($q) => $q->where('source_ref', $ref)->orWhere('source_ref', 'like', $ref.':%'))->get(['professional_id', 'source_ref', 'amount']);
        $shares = [];
        foreach ($lines as $l) {
            $shares[(int) $l->professional_id] = bcadd($shares[(int) $l->professional_id] ?? '0', (string) $l->amount, 4);
        }

        return ['shares' => $shares, 'rounds' => $lines->pluck('source_ref')->unique()->count()];
    }

    public function poolDays(string $period): array
    {
        [$from, $to] = \App\Core\Engines\Commission\CommissionEngine::month($period);

        // ⓘ টিপের দিন = তার ভাউচারের তারিখ (posted_on), ধরে রাখার দিন নয় — বিল পরের দিন নিশ্চিত হলে টিপ সেই দিনের (Tab2-এর review)
        return Tip::acrossBranches()->whereNull('professional_id')->whereBetween('posted_on', [$from->toDateString(), $to->toDateString()])
            ->select(['branch_id', 'posted_on'])->distinct()->get()
            ->map(fn ($r): array => ['branch_id' => (int) $r->branch_id, 'day' => CarbonImmutable::parse($r->posted_on)->toDateString()])->all();
    }

    public function directTips(string $period): array
    {
        [$from, $to] = \App\Core\Engines\Commission\CommissionEngine::month($period);

        return Tip::acrossBranches()->whereNotNull('professional_id')->whereBetween('posted_on', [$from->toDateString(), $to->toDateString()])->get(['id', 'branch_id', 'professional_id', 'amount'])
            ->map(fn (Tip $t): array => ['ref' => 'tip:'.$t->id, 'branch_id' => $t->branch_id !== null ? (int) $t->branch_id : null,
                'professional_id' => (int) $t->professional_id, 'amount' => bcadd((string) $t->amount, '0', 4)])->all();
    }

    public function minutesWorked(int $branchId, CarbonImmutable $day): array
    {
        $out = [];
        foreach (DB::table('bw_shifts')->where('company_id', CompanyContext::id())->where('branch_id', $branchId)->whereDate('date', $day->toDateString())->distinct()->pluck('professional_id') as $pro) {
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

    /** ⓘ এই মাস আর আগের মাসের এখনো-না-দেওয়া অনুমোদিত সারি — খসড়ার পরে অনুমোদিত বা নিট ≤ ০ বলে খোলা রাখা সারি পরের বেতনে আসে */
    public function payable(int $employeeId, string $period): array
    {
        $lines = $this->payableQuery($employeeId, $period)->get(['id', 'source', 'amount']);

        return ['commission' => $lines->where('source', '!=', 'tip')->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0'),
            'tips' => $lines->where('source', 'tip')->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0'),
            'ids' => $lines->pluck('id')->map(fn ($id): int => (int) $id)->all()];
    }

    /**
     * বেতনের খসড়ায় ওঠা সারিতে দাগ ("<employee>:<YYYY-MM>"); আগের খসড়ার দাগ (এখনো না-দেওয়া সারিতে) মুছে নতুন করে —
     *   আবার খসড়া বানালে শেষেরটাই সত্য। @param list<int> $ids
     */
    public function hold(int $employeeId, string $key, array $ids): void
    {
        // ⓘ এক রানের সব কর্মীর দাগ একই ("payroll:<id>") — মোছা কেবল এই কর্মীর সারিতে
        CommissionLine::query()->whereIn('professional_id', $this->staffOf($employeeId))->where('payroll_hold', $key)->whereNull('payroll_ref')->update(['payroll_hold' => null]);
        if ($ids !== []) {
            // ⓘ অন্য মাসের খসড়ায় ধরা সারি নয় — নইলে সেই খসড়ার payslip-এ ওঠা সারি নিশ্চিতে paid হতো না, পরে দুবার যেত (Tab2)
            CommissionLine::query()->whereKey($ids)->whereNull('payroll_ref')->whereNull('payroll_hold')->update(['payroll_hold' => $key]);
        }
    }

    /** খসড়ায় ওঠা, এখনো অনুমোদিত আর না-দেওয়া সারি। @return list<array{id: int, professional_id: int, source: string, amount: string}> */
    public function held(int $employeeId, string $key): array
    {
        return CommissionLine::query()->lockForUpdate()->whereIn('professional_id', $this->staffOf($employeeId))->where('payroll_hold', $key)
            ->where('state', 'approved')->whereNull('payroll_ref')->orderBy('id')->get(['id', 'professional_id', 'source', 'amount'])
            ->map(fn (CommissionLine $l): array => ['id' => (int) $l->id, 'professional_id' => (int) $l->professional_id,
                'source' => (string) $l->source, 'amount' => (string) $l->amount])->all();
    }

    /**
     * খসড়ার জন্য: অন্য মাসের (এখনো নিশ্চিত না হওয়া) খসড়ায় ধরা সারি বাদ — সেটা সেই খসড়ার; নিশ্চিত বা বাতিল হলে আর এখানে নেই/আবার খোলা।
     *
     * @return list<array{id: int, professional_id: int, source: string, amount: string}>
     */
    public function payableLines(int $employeeId, string $period, string $key): array
    {
        return $this->payableQuery($employeeId, $period)->where(fn ($q) => $q->whereNull('payroll_hold')->orWhere('payroll_hold', $key))->orderBy('id')->get(['id', 'professional_id', 'source', 'amount'])
            ->map(fn (CommissionLine $l): array => ['id' => (int) $l->id, 'professional_id' => (int) $l->professional_id,
                'source' => (string) $l->source, 'amount' => (string) $l->amount])->all();
    }

    /**
     * পয়সার বাকি: payslip দুই ঘরে গোল করা টাকা দিল, সারিগুলো চার ঘরের — বাকিটা (±) পরের মাসের অনুমোদিত সারি হয়ে থাকে,
     *   তাই এক পয়সাও হারায় না। বাতিলে [[unpay()]] তা ফিরিয়ে নেয়।
     */
    public function carry(int $professionalId, string $source, string $amount, string $period, string $payrollRef): void
    {
        $next = CarbonImmutable::createFromFormat('Y-m-d', $period.'-01')->addMonthNoOverflow()->format('Y-m');
        $ref = mb_substr('carry:'.$payrollRef.':'.$source, 0, 60);
        if (CommissionLine::query()->where('professional_id', $professionalId)->where('source', $source)->where('source_ref', $ref)->exists()) {
            return;
        }
        CommissionLine::query()->create(['branch_id' => null, 'professional_id' => $professionalId, 'source' => $source, 'source_ref' => $ref,
            'base' => '0', 'amount' => $amount, 'period' => $next, 'state' => 'approved', 'approved_at' => now(), 'note' => 'rounding '.$payrollRef]);
    }

    private function payableQuery(int $employeeId, string $period): \Illuminate\Database\Eloquent\Builder
    {
        $pros = Professional::query()->where('employee_id', $employeeId)->where('engagement', 'staff')->pluck('id');

        return CommissionLine::query()->whereIn('professional_id', $pros)->where('period', '<=', $period)->where('state', 'approved')->whereNull('payroll_ref');
    }

    /** খসড়ার দাগ: বেতনের রান জানা থাকলে "payroll:<id>" (বাতিলে [[unpay()]] সেটা ধরে খোলে), নইলে "<employee>:<YYYY-MM>" */
    public static function holdKey(int $employeeId, string $period, ?string $payrollRef = null): string
    {
        return $payrollRef !== null && $payrollRef !== '' ? mb_substr($payrollRef, 0, 40) : $employeeId.':'.$period;
    }

    /** @return \Illuminate\Support\Collection<int, mixed> */
    private function staffOf(int $employeeId): \Illuminate\Support\Collection
    {
        return Professional::query()->where('employee_id', $employeeId)->pluck('id');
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
        // ⓘ বাতিল খসড়া (বা নিশ্চিত রান) — তার দাগ খোলে, সারি পরের বেতনে ওঠে (CO ১৯ ডিসেম্বর)
        CommissionLine::query()->where('payroll_hold', mb_substr($payrollRef, 0, 40))->whereNull('payroll_ref')->update(['payroll_hold' => null]);
        // ⓘ সেই রানের পয়সার বাকি ([[carry()]]) — এখনো না-দেওয়া হলে সরে যায়; দেওয়া হয়ে থাকলে উল্টো সারি
        foreach (CommissionLine::query()->where('source_ref', 'like', 'carry:'.$payrollRef.':%')->get() as $c) {
            if ($c->payroll_ref === null) {
                $c->delete();
            } else {
                // ⓘ carry-র মতোই অনুমোদিত — অনুমোদনের অপেক্ষায় থাকলে পয়সার বাকি দুবার গোনা হতো (Tab2)
                $ref = mb_substr('uncarry:'.$c->id.':'.$payrollRef, 0, 60);
                if (! CommissionLine::query()->where('professional_id', $c->professional_id)->where('source', $c->source)->where('source_ref', $ref)->exists()) {
                    CommissionLine::query()->create(['branch_id' => null, 'professional_id' => (int) $c->professional_id, 'source' => (string) $c->source,
                        'source_ref' => $ref, 'base' => '0', 'amount' => bcmul('-1', (string) $c->amount, 4), 'period' => (string) $c->period,
                        'state' => 'approved', 'approved_at' => now(), 'note' => 'rounding back '.$payrollRef]);
                }
            }
        }
        Tip::acrossBranches()->where('paid_ref', $payrollRef)->update(['paid_ref' => null]);
    }

    public function freelanceCadence(): string
    {
        $c = (string) $this->settings->get('beauty.freelance_settle', 'monthly');

        return in_array($c, ['per_job', 'daily', 'weekly', 'monthly'], true) ? $c : 'monthly';
    }

    public function freelanceWhtPercent(): string
    {
        $p = (string) $this->settings->get('beauty.freelance_wht_percent', '0');

        return is_numeric($p) && bccomp($p, '0', 4) >= 0 && bccomp($p, '100', 4) <= 0 ? $p : '0';
    }

    public function lockFreelanceDue(int $professionalId, CarbonImmutable $upTo): array
    {
        // ⓘ কেবল অনুমোদিত সারি টাকায় যায় (Tab2-এর review, CO ১৯ ডিসেম্বর) — খোলা সারি আগে অনুমোদন পায়
        $lines = CommissionLine::query()->lockForUpdate()->where('professional_id', $professionalId)->where('source', 'freelance')
            ->where('state', 'approved')->whereNull('payroll_ref')->where('created_at', '<=', $upTo)->get(['id', 'amount']);

        return ['ids' => $lines->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'gross' => $lines->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0')];
    }

    public function payout(int $professionalId, string $gross, string $wht, string $net, int $moneyAccountId, array $ids, ?int $by): string
    {
        $vouchers = app(VoucherService::class);
        if (! $vouchers->moneyAccounts()->contains('id', $moneyAccountId)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['money_account_id' => __('beauty::commission.v.money_account')]);
        }
        $name = (string) Professional::query()->whereKey($professionalId)->value('display_name');
        $narration = __('beauty::commission.payout_narration', ['name' => $name]);
        $payable = (int) StandardChart::accountFor(StandardChart::FREELANCE_PAYABLE)->id;
        // ⓘ মাস বন্ধের আগে নিষ্পত্তি (প্রতি কাজে / দিন / সপ্তাহ) — না তোলা সারি আগে খাতায়, যাতে ২১৫৯ ডেবিটে না নামে
        $unaccrued = CommissionLine::query()->whereKey($ids)->whereNull('accrual_ref')->get(['id', 'amount']);
        if ($unaccrued->isNotEmpty()) {
            $this->accrue($unaccrued->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0'),
                $unaccrued->pluck('id')->map(fn ($id): int => (int) $id)->all(), CarbonImmutable::today()->toDateString(), $narration);
        }
        // ⓘ ডেবিট ২১৫৯ ফ্রিল্যান্সারের প্রাপ্য (মোট) / ক্রেডিট টাকার খাত (নিট) আর ২১২১ উৎসে কর
        $lines = [['account_id' => $payable, 'debit' => $gross, 'credit' => '0', 'narration' => $narration],
            ['account_id' => $moneyAccountId, 'debit' => '0', 'credit' => $net, 'narration' => $narration]];
        if (bccomp($wht, '0', 4) > 0) {
            $lines[] = ['account_id' => (int) StandardChart::accountFor(StandardChart::TAX_DEDUCTED_AT_SOURCE)->id, 'debit' => '0', 'credit' => $wht, 'narration' => $narration];
        }
        $voucher = $vouchers->post($vouchers->create(['type' => Voucher::PAYMENT, 'trx_date' => CarbonImmutable::now()->toDateString(),
            'branch_id' => CompanyContext::branchId(), 'narration' => $narration], $lines));
        $ref = 'payout:'.$voucher->id;
        CommissionLine::query()->whereKey($ids)->whereNull('payroll_ref')->update(['state' => 'paid', 'payroll_ref' => $ref, 'approved_by' => $by, 'approved_at' => now()]);

        return $ref;
    }

    public function unaccruedFreelance(string $period): array
    {
        $lines = CommissionLine::query()->lockForUpdate()->where('period', $period)->where('source', 'freelance')->whereNull('accrual_ref')->get(['id', 'amount']);

        return ['ids' => $lines->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'total' => $lines->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0')];
    }

    public function postAccrual(string $period, string $total, array $ids): void
    {
        [, $last] = \App\Core\Engines\Commission\CommissionEngine::month($period);
        $this->accrue($total, $ids, min($last->toDateString(), CarbonImmutable::today()->toDateString()), __('beauty::commission.accrual_narration', ['period' => $period]));
    }

    public function unaccruedRent(string $period): array
    {
        $lines = CommissionLine::query()->lockForUpdate()->where('period', $period)->where('source', 'rent')->where('amount', '<', 0)
            ->whereNull('accrual_ref')->get(['id', 'amount']);

        return ['ids' => $lines->pluck('id')->map(fn ($id): int => (int) $id)->all(),
            'total' => $lines->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0')];
    }

    public function postRentCharge(string $period, string $owed, array $ids): void
    {
        [, $last] = \App\Core\Engines\Commission\CommissionEngine::month($period);
        $narration = __('beauty::commission.rent_narration', ['period' => $period]);
        $vouchers = app(VoucherService::class);
        $voucher = $vouchers->post($vouchers->create(['type' => Voucher::JOURNAL, 'trx_date' => min($last->toDateString(), CarbonImmutable::today()->toDateString()),
            'branch_id' => CompanyContext::branchId(), 'narration' => $narration], [
                ['account_id' => (int) StandardChart::accountFor(StandardChart::RENT_RECEIVABLE)->id, 'debit' => $owed, 'credit' => '0', 'narration' => $narration],
                ['account_id' => (int) StandardChart::accountFor(StandardChart::RENT_INCOME)->id, 'debit' => '0', 'credit' => $owed, 'narration' => $narration],
            ]));
        CommissionLine::query()->whereKey($ids)->whereNull('accrual_ref')->update(['accrual_ref' => 'journal:'.$voucher->id]);
    }

    public function lockRentDue(int $professionalId): string
    {
        $lines = CommissionLine::query()->lockForUpdate()->where('professional_id', $professionalId)->where('source', 'rent')->whereNotNull('accrual_ref')->get(['amount']);

        return bcmul('-1', $lines->reduce(fn (string $s, CommissionLine $l): string => bcadd($s, (string) $l->amount, 4), '0'), 4);
    }

    public function rentReceipt(int $professionalId, string $amount, int $moneyAccountId, ?int $by): string
    {
        $vouchers = app(VoucherService::class);
        if (! $vouchers->moneyAccounts()->contains('id', $moneyAccountId)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['money_account_id' => __('beauty::commission.v.money_account_in')]);
        }
        $name = (string) Professional::query()->whereKey($professionalId)->value('display_name');
        $narration = __('beauty::commission.rent_receipt_narration', ['name' => $name]);
        // ⓘ ডেবিট টাকার খাত / ক্রেডিট ১১২৫ ভাড়া প্রাপ্য
        $voucher = $vouchers->post($vouchers->create(['type' => Voucher::RECEIPT, 'trx_date' => CarbonImmutable::today()->toDateString(),
            'branch_id' => CompanyContext::branchId(), 'narration' => $narration], [
                ['account_id' => $moneyAccountId, 'debit' => $amount, 'credit' => '0', 'narration' => $narration],
                ['account_id' => (int) StandardChart::accountFor(StandardChart::RENT_RECEIVABLE)->id, 'debit' => '0', 'credit' => $amount, 'narration' => $narration],
            ]));
        $ref = 'receipt:'.$voucher->id;
        // ⓘ আদায়ও ভাড়ার সারি (ধনাত্মক) — বিবরণীতে পাওনা আর আদায় এক জায়গায়, যোগফলই বাকি
        CommissionLine::query()->create(['branch_id' => CompanyContext::branchId(), 'professional_id' => $professionalId, 'source' => 'rent', 'source_ref' => 'rentpaid:'.$voucher->id,
            'base' => '0', 'amount' => $amount, 'period' => CarbonImmutable::today()->format('Y-m'), 'note' => $voucher->document_no,
            'state' => 'paid', 'accrual_ref' => $ref, 'payroll_ref' => $ref, 'approved_by' => $by, 'approved_at' => now()]);

        return $ref;
    }

    /**
     * ডেবিট ৫২২৯ ফি / ক্রেডিট ২১৫৯ প্রাপ্য (ঋণাত্মক হলে উল্টো) আর সারিতে সূত্র।
     *
     * @param  list<int>  $ids
     */
    private function accrue(string $total, array $ids, string $date, string $narration): void
    {
        $ref = 'none';
        if (bccomp($total, '0', 4) !== 0) {
            $vouchers = app(VoucherService::class);
            $fees = (int) StandardChart::accountFor(StandardChart::FREELANCE_FEES)->id;
            $payable = (int) StandardChart::accountFor(StandardChart::FREELANCE_PAYABLE)->id;
            $amount = ltrim($total, '-');
            $negative = bccomp($total, '0', 4) < 0; // ⓘ ফেরত বেশি — উল্টো দাখিলা
            $voucher = $vouchers->post($vouchers->create(['type' => Voucher::JOURNAL, 'trx_date' => $date,
                'branch_id' => CompanyContext::branchId(), 'narration' => $narration], [
                    ['account_id' => $negative ? $payable : $fees, 'debit' => $amount, 'credit' => '0', 'narration' => $narration],
                    ['account_id' => $negative ? $fees : $payable, 'debit' => '0', 'credit' => $amount, 'narration' => $narration],
                ]));
            $ref = 'journal:'.$voucher->id;
        }
        CommissionLine::query()->whereKey($ids)->whereNull('accrual_ref')->update(['accrual_ref' => $ref]);
    }
}
