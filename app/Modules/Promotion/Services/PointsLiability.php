<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Promotion\Models\LoyaltyEntry;
use App\Modules\Promotion\Support\LoyaltyKind;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ পয়েন্টের দায় — IFRS 15 "material right" (রিওয়ার্ড পয়েন্ট P2, CO/মালিক ২০ ডিসেম্বর ২০২৬; Lightspeed/NetSuite-এর
 *   "loyalty liability true-up"-এর ধারা)।
 *
 * ⓘ বিলের দিনে ক্রেতা পয়েন্ট পেলে বিক্রির একটা ভাগ আসলে পরে দেওয়ার প্রতিশ্রুতি — আয় নয়, দায়। দায়ের মাপ:
 *   খোলা পয়েন্ট × পয়েন্টের টাকার মূল্য × কতটা খরচ হবে বলে আশা (%)। খাতায় যা আছে ([[StandardChart::LOYALTY_POINTS_LIABILITY]] ২১৬৩)
 *   আর মাপের ফারাকটা একটা জাবেদায় মেলানো হয় ("true-up"): দায় বাড়লে ডেবিট বিক্রি ৪১০০ / ক্রেডিট ২১৬৩, কমলে উল্টো —
 *   পয়েন্ট খরচ হলে বা ফুরোলে আয় ফেরে।
 * ⛔ সেটিং `promotion.points_defer` বন্ধ থাকলে কিছুই লেখে না (শুরুতে বন্ধ)। ⓘ রাতের কাজে চলে ([[\App\Console\Commands\PromotionPointsNightly]]),
 *   আর দায়ের পাতার বোতামে ([[\App\Modules\Promotion\Http\Controllers\PromotionPointsLiabilityController]])।
 * ⓘ গোটা কোম্পানি — দায় কোম্পানির, শাখার নয়; জাবেদা প্রধান শাখায়।
 */
final class PointsLiability
{
    private const SCALE = 4;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly LoyaltyLedger $ledger,
        private readonly VoucherService $vouchers,
    ) {}

    public function on(): bool
    {
        return (bool) $this->settings->get('promotion.points_defer', false);
    }

    /** ⓘ আশা করা খরচের হার, ০–১০০ (%); বাজে মান হলে ১০০ — দায় কম দেখানোর চেয়ে বেশি দেখানো নিরাপদ */
    public function redemptionRate(): string
    {
        $rate = (string) $this->settings->get('promotion.points_redemption_rate', 100);

        if (! is_numeric($rate) || bccomp($rate, '0', 2) < 0 || bccomp($rate, '100', 2) > 0) {
            return '100';
        }

        return bcadd($rate, '0', 2);
    }

    /**
     * ⓘ খোলা পয়েন্ট — ক্রেতা ধরে যোগ, কেবল ধনাত্মক ব্যালান্স (কারও ঘাটতি দায় কমায় না)।
     * ⚠️ মেয়াদের সারি লেখা থাকলে তবেই ঠিক — তাই [[trueUp()]] আগে [[LoyaltyLedger::expireDue()]] চালায়।
     */
    public function openPoints(): string
    {
        $sum = '0';

        LoyaltyEntry::query()->where('company_id', CompanyContext::id())
            ->groupBy('customer_id')->havingRaw('SUM(points) > 0')
            ->selectRaw('customer_id, SUM(points) as balance')
            ->pluck('balance')
            ->each(function ($balance) use (&$sum): void {
                $sum = bcadd($sum, (string) $balance, self::SCALE);
            });

        return $sum;
    }

    /** ⓘ যতটা দায় থাকা উচিত — টাকায়, দুই ঘরে */
    public function target(): string
    {
        $worth = $this->ledger->worthOf($this->openPoints());

        return $this->round(bcdiv(bcmul($worth, $this->redemptionRate(), self::SCALE), '100', self::SCALE));
    }

    /** ⓘ খাতায় যা আছে — ২১৬৩-এর জের (ক্রেডিট ধনাত্মক); খাত না থাকলে শূন্য */
    public function book(): string
    {
        return $this->round((string) (StandardChart::find(StandardChart::LOYALTY_POINTS_LIABILITY)?->balanceOn() ?? '0'));
    }

    /**
     * ⭐ পাতার সংখ্যাগুলো — খোলা পয়েন্ট, মাপ, খাতা, ফারাক, আর সময়ের ভেতরে পাওয়া/খরচ/ফুরোনো পয়েন্ট।
     *
     * @return array<string, string|bool>
     */
    public function figures(Carbon $from, Carbon $to): array
    {
        $open = $this->openPoints();
        $target = $this->target();
        $book = $this->book();

        $moved = LoyaltyEntry::query()->where('company_id', CompanyContext::id())
            ->whereBetween('occurred_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->groupBy('kind')->selectRaw('kind, SUM(points) as total')->pluck('total', 'kind');

        $of = fn (LoyaltyKind $kind): string => bcadd((string) ($moved[$kind->value] ?? '0'), '0', self::SCALE);
        $positive = fn (string $v): string => bccomp($v, '0', self::SCALE) < 0 ? bcmul($v, '-1', self::SCALE) : $v;

        return [
            'on' => $this->on(),
            'open_points' => $open,
            'point_value' => $this->ledger->worthOf('1'),
            'redemption_rate' => $this->redemptionRate(),
            'target' => $target,
            'book' => $book,
            'difference' => bcsub($target, $book, 2),
            'earned' => bcadd($of(LoyaltyKind::EARN), $of(LoyaltyKind::ADJUST), self::SCALE),
            'redeemed' => $positive($of(LoyaltyKind::REDEEM)),
            'expired' => $positive($of(LoyaltyKind::EXPIRE)),
            'reversed' => $of(LoyaltyKind::REVERSE),
        ];
    }

    /**
     * ⭐ খাতা মেলানো — ফারাক থাকলে একটা জাবেদা, না থাকলে কিছুই নয় (`null`)।
     * ⛔ দুই জায়গা একসাথে চালালে দুইবার লেখে না: দায়ের খাতের সারিতে তালা, তারপরে আবার মাপ।
     */
    public function trueUp(?Carbon $at = null): ?Voucher
    {
        if (! $this->on()) {
            return null;
        }

        $at ??= Carbon::now();
        $this->ledger->expireDue($at);

        $liability = StandardChart::accountFor(StandardChart::LOYALTY_POINTS_LIABILITY);
        $sales = StandardChart::accountFor(StandardChart::SALES);

        return DB::transaction(function () use ($liability, $sales, $at): ?Voucher {
            Account::query()->whereKey($liability->id)->lockForUpdate()->first();

            $target = $this->target();
            // ⓘ তালার পরে কাঁচা যোগ — [[Account::balanceOn()]]-এর পাতার স্মৃতি এখানে পুরোনো হতে পারত
            $row = DB::table('ledger_entries')->where('company_id', CompanyContext::id())->where('account_id', $liability->id)
                ->selectRaw('COALESCE(SUM(credit), 0) as c, COALESCE(SUM(debit), 0) as d')->first();
            $book = $this->round(bcsub((string) ($row->c ?? '0'), (string) ($row->d ?? '0'), self::SCALE));
            $difference = bcsub($target, $book, 2);

            if (bccomp($difference, '0', 2) === 0) {
                return null;
            }

            $up = bccomp($difference, '0', 2) > 0;
            $amount = $up ? $difference : bcmul($difference, '-1', 2);
            $branchId = Company::query()->find(CompanyContext::id())?->defaultBranch()?->id;

            return $this->vouchers->post($this->vouchers->create(array_filter([
                'type' => Voucher::JOURNAL,
                'trx_date' => $at->toDateString(),
                'branch_id' => $branchId,
                'narration' => __('promotion::points.liability.narration', [
                    'points' => $this->openPoints(), 'rate' => $this->redemptionRate(), 'target' => $target, 'book' => $book,
                ]),
            ], fn ($v) => $v !== null), $this->vouchers->twoLineEntry(
                type: Voucher::JOURNAL,
                fromAccountId: (int) ($up ? $liability->id : $sales->id),
                toAccountId: (int) ($up ? $sales->id : $liability->id),
                amount: $amount,
            )));
        });
    }

    private function round(string $value): string
    {
        $shift = bccomp($value, '0', self::SCALE) < 0 ? '-0.005' : '0.005';

        return bcadd(bcadd($value, $shift, self::SCALE), '0', 2);
    }
}
