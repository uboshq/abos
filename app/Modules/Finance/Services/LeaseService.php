<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Contracts\LeaseCash;
use App\Core\Services\OpenPeriod;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Finance\Models\Lease;
use App\Modules\Finance\Models\LeaseMonth;
use App\Modules\Finance\Models\RentalAccrual;
use App\Modules\Finance\Models\RentalContract;
use App\Modules\Finance\Support\ActingBranches;
use App\Modules\Finance\Support\LeaseMath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ⭐ ইজারা (IFRS 16) — ভাড়ার চুক্তি সম্পদ ও দায় হিসেবে (২ জানুয়ারি ২০২৭; মালিকের "আন্তর্জাতিক মান, এন্টারপ্রাইজ গ্রেড")।
 *
 * ── কীভাবে ভাড়ার চালু হিসাব না ভেঙে ─────────────────────────────────────────
 * ভাড়া আগের মতোই মাসের শুরুতে খরচে আর প্রদেয়ে বসে, আগের মতোই দেওয়া হয় ([[RentalAccrualService]])। বাছা চুক্তিতে মাস শেষে এক জাবেদা
 * সেটাকে মানে আনে:
 *   ধরা (প্রথম দিন): Dr ব্যবহারাধিকার সম্পদ / Cr ইজারার দায় — বাকি ভাড়ার আজকের মূল্য (IFRS 16.26; পুরনো চুক্তিতে C8(b)(ii))
 *   মাস শেষে:        Dr ইজারার দায় / Cr ভাড়া খরচ · Dr সুদ / Cr ইজারার দায় · Dr অবচয় / Cr সঞ্চিত অবচয়
 *   শর্ত বদলালে:     নতুন দায় − পুরনো দায়, সম্পদের বিপরীতে (16.39, 16.45)
 *   শেষ হলে:         তিন খাতই শূন্য; আগে ছাড়লে তফাত লাভ বা ক্ষতি (16.46(a))
 *
 * ── ⛔ পাহারা ───────────────────────────────────────────────────────────────────
 *   · কোম্পানির সুইচ [[SWITCH]], শুরুতে বন্ধ; চুক্তি ধরে ধরে বাছা — ১২ মাস বা কমের চুক্তি নেওয়া হয় না (16.5(a), 16.6)
 *   · মাস ক্রমে, একবারই; যে মাসের ভাড়া খরচে বসেনি বা অঙ্ক আলাদা, সেই মাস থামে — নইলে ভাড়া খরচ ঋণাত্মক হত
 *   · কেবল শেষ হওয়া মাস, বন্ধ মাসে নয়; টাকা নড়ে না, তাই সই নেই (বীমার অগ্রিমের একই নিয়ম) — ধরা, বদল ও শেষ করা আলাদা চাবিতে
 */
final class LeaseService implements LeaseCash
{
    use ReadsTheRowUnderLock;

    public const SWITCH = 'finance.lease_ifrs16';

    /** ⓘ এর বেশি নয় এমন মেয়াদ স্বল্পমেয়াদি — ভাড়া খরচেই থাকে */
    public const SHORT_TERM_MONTHS = 12;

    public function __construct(
        private readonly VoucherService $vouchers,
        private readonly OpenPeriod $period,
        private readonly SettingsService $settings,
    ) {}

    public function isOn(): bool
    {
        return (bool) $this->settings->get(self::SWITCH, false);
    }

    /**
     * ধরার আগে দেখা — কিছু লেখে না।
     *
     * @return array{liability: string, months: list<array{for_month: string, opening: string, rent: string, interest: string, closing: string, depreciation: string}>}
     */
    public function preview(RentalContract $contract, Carbon $from, string $annualRate, string $paysAt): array
    {
        $from = $from->copy()->startOfMonth();
        $this->assertTerm($contract, $from);
        $rents = $this->rents($contract, $from);
        $liability = LeaseMath::presentValue($rents, $annualRate, $paysAt);

        return ['liability' => $liability, 'months' => $this->dated(LeaseMath::months($rents, $annualRate, $paysAt, $liability), $from)];
    }

    /** @param array{from: Carbon, annual_rate: string, pays_at: string, note?: ?string} $data */
    public function recognise(RentalContract $contract, array $data): Lease
    {
        if (! $this->isOn()) {
            throw ValidationException::withMessages(['lease_from' => __('finance::lease.refuse.off')]);
        }

        $from = $data['from']->copy()->startOfMonth();

        return DB::transaction(function () use ($contract, $data, $from): Lease {
            $this->lockFresh($contract);

            if (! $contract->isActive()) {
                throw ValidationException::withMessages(['lease_from' => __('finance::lease.refuse.contract_not_running')]);
            }

            if (Lease::acrossBranches()->active()->where('rental_contract_id', $contract->id)->exists()) {
                throw ValidationException::withMessages(['lease_from' => __('finance::lease.refuse.already')]);
            }

            if ($from->gt(Carbon::today()->startOfMonth())) {
                throw ValidationException::withMessages(['lease_from' => __('finance::lease.refuse.future')]);
            }

            $this->assertOpen($from, 'lease_from');
            $plan = $this->preview($contract, $from, $data['annual_rate'], $data['pays_at']);

            if (bccomp($plan['liability'], '0', 2) <= 0) {
                throw ValidationException::withMessages(['lease_from' => __('finance::lease.refuse.no_rent')]);
            }

            $lease = Lease::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $contract->branch_id,
                'rental_contract_id' => $contract->id,
                'starts_on' => $from->toDateString(),
                'ends_on' => $contract->ends_on->toDateString(),
                'annual_rate' => $data['annual_rate'],
                'pays_at' => $data['pays_at'],
                'first_liability' => $plan['liability'],
                'asset_cost' => $plan['liability'],
                'status' => Lease::ACTIVE,
                'note' => $data['note'] ?? null,
                'created_by' => auth()->id(),
            ]);
            $this->writeMonths($lease, $plan['months']);

            $voucher = $this->journal($lease, $from, 'recognise', [
                [StandardChart::RIGHT_OF_USE_ASSET, $plan['liability'], '0'],
                [StandardChart::LEASE_LIABILITY, '0', $plan['liability']],
            ]);
            $lease->update(['voucher_id' => $voucher->id]);

            return $lease;
        });
    }

    /**
     * ⭐ মাস শেষের জাবেদা — এই মাস পর্যন্ত যা যা বাকি, পুরনোটা আগে। এক ইজারার ভুল বাকিদের থামায় না।
     *
     * @return array{booked: int, failed: list<string>}
     */
    public function run(Carbon $month, ?Lease $only = null): array
    {
        $month = $month->copy()->startOfMonth();

        if ($month->copy()->endOfMonth()->startOfDay()->gte(Carbon::today())) {
            throw ValidationException::withMessages(['month' => __('finance::lease.refuse.month_not_over')]);
        }

        $booked = 0;
        $failed = [];
        $leases = $only !== null ? collect([$only])
            : ActingBranches::narrow(Lease::acrossBranches()->active(), 'fin_leases.branch_id')->orderBy('id')->get();

        foreach ($leases as $lease) {
            try {
                while ($this->bookNext($lease, $month)) {
                    $booked++;
                }
            } catch (Throwable $e) {
                if (! $e instanceof ValidationException) {
                    report($e);
                }

                $failed[] = __('finance::lease.failed_line', [
                    'no' => $lease->drillDocumentNo(),
                    'why' => $e instanceof ValidationException ? (string) collect($e->errors())->flatten()->first() : __('finance::message.rent_accrual_contract_broke'),
                ]);
            }
        }

        return ['booked' => $booked, 'failed' => $failed];
    }

    /** ভাড়া বা মেয়াদ বা হার বদলেছে — এই মাস থেকে বাকিটা নতুন করে মাপা */
    public function remeasure(Lease $lease, Carbon $from, string $annualRate): Lease
    {
        $from = $from->copy()->startOfMonth();

        return DB::transaction(function () use ($lease, $from, $annualRate): Lease {
            $this->lockFresh($lease);
            $this->assertActive($lease);
            $next = $this->nextMonth($lease);

            // ⛔ ঠিক পরের না-বসা মাস থেকেই — মাঝে ফাঁক থাকলে দায়ের জের মিলত না
            if ($next === null || ! $next->for_month->isSameDay($from)) {
                throw ValidationException::withMessages(['from' => __('finance::lease.refuse.from_next', ['month' => $next?->for_month->translatedFormat('F Y') ?? '—'])]);
            }

            $this->assertOpen($from, 'from');
            $contract = $lease->contract()->firstOrFail();

            if ($from->gt(Carbon::today()->startOfMonth()) || $contract->ends_on->lt($from)) {
                throw ValidationException::withMessages(['from' => __('finance::lease.refuse.future')]);
            }

            $rents = $this->rents($contract, $from);
            $old = bcadd($next->opening, '0', 2);
            $new = LeaseMath::presentValue($rents, $annualRate, $lease->pays_at);
            $change = bcsub($new, $old, 2);
            $carrying = $lease->load('months.voucher')->assetNow();
            // ⓘ দায় যত কমে সম্পদ তার চেয়ে কম থাকলে বাকিটা লাভ (16.39)
            $over = bccomp(bcadd($carrying, $change, 2), '0', 2) < 0 ? bcsub(bcmul($change, '-1', 2), $carrying, 2) : '0.00';
            $asset = bcadd(bcadd($carrying, $change, 2), $over, 2);

            LeaseMonth::query()->where('lease_id', $lease->id)->where('for_month', '>=', $from->toDateString())->delete();
            $this->writeMonths($lease, $this->dated(LeaseMath::months($rents, $annualRate, $lease->pays_at, $asset), $from));

            if (bccomp($change, '0', 2) !== 0) {
                $up = bccomp($change, '0', 2) > 0;
                $size = $up ? $change : bcmul($change, '-1', 2);
                $this->journal($lease, $from, 'remeasure', $up
                    ? [[StandardChart::RIGHT_OF_USE_ASSET, $size, '0'], [StandardChart::LEASE_LIABILITY, '0', $size]]
                    : [[StandardChart::LEASE_LIABILITY, $size, '0'], [StandardChart::RIGHT_OF_USE_ASSET, '0', bcsub($size, $over, 2)], [StandardChart::ASSET_DISPOSAL_GAIN, '0', $over]]);
            }

            $lease->update([
                'annual_rate' => $annualRate, 'ends_on' => $contract->ends_on->toDateString(),
                'asset_cost' => bcadd(bcadd($lease->asset_cost, $change, 2), $over, 2),
            ]);

            return $lease->fresh() ?? $lease;
        });
    }

    /** ইজারা শেষ — মেয়াদ ফুরিয়ে বা আগে ছেড়ে দিয়ে; সম্পদ, সঞ্চিত অবচয় আর দায় তিনটাই খাতা থেকে যায় */
    public function end(Lease $lease, Carbon $on): Lease
    {
        return DB::transaction(function () use ($lease, $on): Lease {
            $this->lockFresh($lease);
            $this->assertActive($lease);

            if ($on->gt(Carbon::today()) || $on->lt($lease->starts_on)) {
                throw ValidationException::withMessages(['ended_on' => __('finance::lease.refuse.end_day')]);
            }

            $next = $this->nextMonth($lease);
            $last = LeaseMonth::query()->where('lease_id', $lease->id)->whereNotNull('voucher_id')->max('for_month');

            if (($next !== null && $next->for_month->copy()->endOfMonth()->lt($on->copy()->startOfDay()))
                || ($last !== null && Carbon::parse((string) $last)->endOfMonth()->startOfDay()->gt($on))) {
                throw ValidationException::withMessages(['ended_on' => __('finance::lease.refuse.end_month', ['month' => $next?->for_month->translatedFormat('F Y') ?? '—'])]);
            }

            $this->assertOpen($on, 'ended_on');

            return $this->derecognise($lease->load('months.voucher'), $on);
        });
    }

    /**
     * ⭐ এই সময়ে ইজারার ভাড়ায় যে টাকা গেছে — নগদ প্রবাহে পরিচালনার নয়, অর্থায়নের (IFRS 16.50)।
     * ⓘ কেবল যে মাস ইজারার হিসাবে বসেছে তার নগদ অংশ, পরিশোধের দিন ধরে।
     */
    public function cashPaid(string $from, string $to, ?int $branchId): string
    {
        $sum = DB::table('fin_rental_adjustments as paid')
            ->join('vouchers as v', 'v.id', '=', 'paid.voucher_id')
            ->join('fin_leases as l', 'l.rental_contract_id', '=', 'paid.rental_contract_id')
            ->join('fin_lease_months as m', fn ($j) => $j->on('m.lease_id', '=', 'l.id')->on('m.for_month', '=', 'paid.for_month'))
            ->where('paid.company_id', CompanyContext::id())->where('l.company_id', CompanyContext::id())
            ->whereNull('paid.deleted_at')->whereNotNull('m.voucher_id')
            ->where('v.status', DocumentStatus::CONFIRMED)
            ->whereBetween('v.trx_date', [$from, $to])
            ->when($branchId !== null, fn ($q) => $q->where('v.branch_id', $branchId))
            ->sum('paid.paid_cash');

        return bcadd((string) ($sum ?: '0'), '0', 4);
    }

    /** @return array{asset: string, liability: string}  কেবল ইজারার ভাউচারের সারি — একই খাতে অন্য লিজ ঋণ থাকলে সেটা নয় */
    public function carryingOn(string $on): array
    {
        $source = Voucher::SOURCE_TYPES[Voucher::JOURNAL];
        $rows = DB::table('ledger_entries as e')
            ->join('accounts as a', 'a.id', '=', 'e.account_id')
            ->join('vouchers as v', 'v.id', '=', 'e.source_id')
            ->where('e.company_id', CompanyContext::id())->where('v.company_id', CompanyContext::id())
            ->whereIn('e.source_type', [$source, $source.':reversal'])
            ->where('v.against_type', Lease::drillSourceType())
            ->whereDate('e.trx_date', '<=', $on)
            ->whereIn('a.code', [StandardChart::RIGHT_OF_USE_ASSET, StandardChart::RIGHT_OF_USE_DEPRECIATION, StandardChart::LEASE_LIABILITY])
            ->groupBy('a.code')->selectRaw('a.code, SUM(e.debit - e.credit) as net')->pluck('net', 'code');
        $net = fn (string $code): string => bcadd((string) ($rows[$code] ?? '0'), '0', 2);

        return [
            'asset' => bcadd($net(StandardChart::RIGHT_OF_USE_ASSET), $net(StandardChart::RIGHT_OF_USE_DEPRECIATION), 2),
            'liability' => bcmul($net(StandardChart::LEASE_LIABILITY), '-1', 2),
        ];
    }

    private function bookNext(Lease $lease, Carbon $until): bool
    {
        return DB::transaction(function () use ($lease, $until): bool {
            $this->lockFresh($lease);
            $month = $lease->isActive() ? $this->nextMonth($lease) : null;

            if ($month === null || $month->for_month->gt($until)) {
                return false;
            }

            $contract = $lease->contract()->firstOrFail();
            $on = $month->for_month->copy()->endOfMonth()->startOfDay();
            $this->assertOpen($on, 'month');
            $expensed = $this->rentInExpense($contract, $month->for_month);

            if (bccomp($expensed, $month->rent, 2) !== 0) {
                throw ValidationException::withMessages(['month' => __(bccomp($expensed, '0', 2) === 0 ? 'finance::lease.refuse.rent_not_booked' : 'finance::lease.refuse.rent_differs', [
                    'month' => $month->for_month->translatedFormat('F Y'), 'booked' => bcadd($expensed, '0', 2), 'planned' => bcadd($month->rent, '0', 2),
                ])]);
            }

            $voucher = $this->journal($lease, $on, 'month', [
                [StandardChart::LEASE_LIABILITY, $month->rent, '0'],
                [(int) $contract->expense_account_id, '0', $month->rent],
                [StandardChart::INTEREST_EXPENSE, $month->interest, '0'],
                [StandardChart::LEASE_LIABILITY, '0', $month->interest],
                [StandardChart::DEPRECIATION_EXPENSE, $month->depreciation, '0'],
                [StandardChart::RIGHT_OF_USE_DEPRECIATION, '0', $month->depreciation],
            ], $month->for_month);
            $month->update(['voucher_id' => $voucher->id]);

            // ⓘ শেষ মাসও বসল — দায় শূন্য, সম্পদ পুরো ক্ষয়; খাতা থেকে নামানো
            if ($this->nextMonth($lease) === null) {
                $this->derecognise($lease->load('months.voucher'), $on);
            }

            return true;
        });
    }

    private function derecognise(Lease $lease, Carbon $on): Lease
    {
        $owed = $lease->liabilityNow();
        $worn = $lease->wornSoFar();
        $gain = bcsub(bcadd($owed, $worn, 2), $lease->asset_cost, 2);
        $voucher = $this->journal($lease, $on, 'end', [
            [StandardChart::LEASE_LIABILITY, $owed, '0'],
            [StandardChart::RIGHT_OF_USE_DEPRECIATION, $worn, '0'],
            [StandardChart::RIGHT_OF_USE_ASSET, '0', bcadd($lease->asset_cost, '0', 2)],
            bccomp($gain, '0', 2) >= 0 ? [StandardChart::ASSET_DISPOSAL_GAIN, '0', $gain] : [StandardChart::ASSET_DISPOSAL_LOSS, bcmul($gain, '-1', 2), '0'],
        ]);
        LeaseMonth::query()->where('lease_id', $lease->id)->whereNull('voucher_id')->delete();
        $lease->update(['status' => Lease::ENDED, 'ended_on' => $on->toDateString(), 'end_voucher_id' => $voucher->id]);

        return $lease;
    }

    /** @param list<array{0: string|int, 1: string, 2: string}> $sides  কোড বা খাতের id, ডেবিট, ক্রেডিট — শূন্য সারি বাদ */
    private function journal(Lease $lease, Carbon $on, string $what, array $sides, ?Carbon $month = null): Voucher
    {
        $lines = [];

        foreach ($sides as [$account, $debit, $credit]) {
            if (bccomp($debit, '0', 2) === 0 && bccomp($credit, '0', 2) === 0) {
                continue;
            }

            $lines[] = ['account_id' => is_int($account) ? $account : $this->account($account)->id, 'debit' => $debit, 'credit' => $credit];
        }

        return $this->vouchers->post($this->vouchers->create([
            'type' => Voucher::JOURNAL,
            'is_adjusting' => true,
            'branch_id' => $lease->branch_id,
            'trx_date' => $on->toDateString(),
            'narration' => __('finance::lease.narration.'.$what, ['who' => $lease->contract?->counterparty, 'month' => ($month ?? $on)->translatedFormat('F Y')]),
            'against_type' => Lease::drillSourceType(),
            'against_id' => $lease->id,
        ], $lines));
    }

    /** এই মাসের যত ভাড়া এখন খরচের খাতে — বসানো প্রদেয় বা অগ্রিম থেকে সরানো; দুটোই না থাকলে সরাসরি পরিশোধের খরচ */
    private function rentInExpense(RentalContract $contract, Carbon $month): string
    {
        $accrual = RentalAccrual::query()->with(['voucher' => fn ($q) => $q->withoutGlobalScope('user-branch')])
            ->where('rental_contract_id', $contract->id)->whereDate('for_month', $month->toDateString())->first();

        if ($accrual !== null && $accrual->voucher !== null && ! $accrual->voucher->isCancelled()) {
            return $accrual->voucher->isPosted() ? (string) $accrual->amount : '0';
        }

        $paid = $contract->adjustments()->whereDate('for_month', $month->toDateString())
            ->with(['voucher' => fn ($q) => $q->withoutGlobalScope('user-branch'), 'voucher.lines'])->first()?->voucher;

        return $paid === null || ! $paid->isPosted() ? '0'
            : bcadd((string) $paid->lines->where('account_id', $contract->expense_account_id)->sum('debit'), '0', 4);
    }

    private function nextMonth(Lease $lease): ?LeaseMonth
    {
        return LeaseMonth::query()->where('lease_id', $lease->id)->whereNull('voucher_id')->orderBy('for_month')->first();
    }

    /** @return list<string> চুক্তির শেষ পর্যন্ত প্রতি মাসের ভাড়া, সামনের ঠিক করা বৃদ্ধিসহ */
    private function rents(RentalContract $contract, Carbon $from): array
    {
        $rents = [];

        for ($month = $from->copy(); $month->lte($contract->ends_on); $month->addMonthNoOverflow()) {
            $rents[] = bcadd($contract->rentFor($month), '0', 2);
        }

        return $rents;
    }

    /**
     * @param  list<array{opening: string, rent: string, interest: string, closing: string, depreciation: string}>  $rows
     * @return list<array{for_month: string, opening: string, rent: string, interest: string, closing: string, depreciation: string}>
     */
    private function dated(array $rows, Carbon $from): array
    {
        return array_map(fn (array $row, int $i) => ['for_month' => $from->copy()->addMonthsNoOverflow($i)->toDateString()] + $row, $rows, array_keys($rows));
    }

    /** @param list<array<string, string>> $rows */
    private function writeMonths(Lease $lease, array $rows): void
    {
        foreach ($rows as $row) {
            LeaseMonth::query()->create(['company_id' => $lease->company_id, 'lease_id' => $lease->id] + $row);
        }
    }

    private function assertTerm(RentalContract $contract, Carbon $from): void
    {
        if ($from->lt($contract->starts_on->copy()->startOfMonth()) || $from->gt($contract->ends_on)) {
            throw ValidationException::withMessages(['lease_from' => __('finance::lease.refuse.outside')]);
        }

        // ⓘ স্বল্পমেয়াদি কি না তা গোটা চুক্তির মেয়াদ ধরে — পুরনো চুক্তি মাঝপথে ধরলে বাকি মেয়াদ কম হতেই পারে
        if ((int) $contract->term_months <= self::SHORT_TERM_MONTHS) {
            throw ValidationException::withMessages(['lease_from' => __('finance::lease.refuse.short', ['months' => self::SHORT_TERM_MONTHS])]);
        }
    }

    private function assertActive(Lease $lease): void
    {
        if (! $lease->isActive()) {
            throw ValidationException::withMessages(['lease' => __('finance::lease.refuse.ended')]);
        }
    }

    private function assertOpen(Carbon $on, string $field): void
    {
        if (($lock = $this->period->lockOn($on)) !== null) {
            throw ValidationException::withMessages([$field => __('finance::lease.refuse.month_closed', ['month' => $lock->label()])]);
        }
    }

    // ⛔ খাত কোড ধরে, মানে ধরেই — পুরনো কোম্পানিতে না থাকলে ছক বসিয়ে নেয় ([[StandardChart::accountFor()]])
    private function account(string $code): Account
    {
        if (StandardChart::find($code) === null) {
            app(StandardChart::class)->install();
        }

        return StandardChart::accountFor($code);
    }
}
