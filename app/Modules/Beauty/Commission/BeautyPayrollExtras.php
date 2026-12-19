<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Commission;

use App\Core\Contracts\PayrollExtras;
use App\Core\Engines\Commission\CommissionEngine;

/**
 * ⭐ বিউটি — বেতনের বাড়তি সারি ([[PayrollExtras]]): কমিশন ইঞ্জিনের অনুমোদিত কমিশন (বেতন-খরচ ৫২০১) আর টিপ
 *   (টিপের দায় ২১৫৮-এর বিপরীতে — টিপ দোকানের আয় নয়, খরচও নয়; বেতনে গেলে দায় শূন্য হয়)। কেবল বেতনভুক্ত ধরনের কর্মী।
 */
final class BeautyPayrollExtras implements PayrollExtras
{
    public const COMMISSION_ACCOUNT = '5201';

    public const TIPS_ACCOUNT = '2158';

    public function __construct(private readonly CommissionEngine $engine, private readonly BeautyCommissionStore $store) {}

    /**
     * ⓘ খসড়ার সময়: মাথা ধরে (কমিশন, টিপ) নিট যোগ; নিট > ০ হলে payslip-এ ওঠে (দুই ঘরে ঠিক গোল) আর সারিগুলোয় খসড়ার দাগ।
     *   নিট ≤ ০ হলে (ফেরতের উল্টো সারি বেশি) কিছু ওঠে না, সারি খোলা থাকে — পরের মাসের পাওনা থেকে কাটে, কাটা হারায় না।
     */
    public function forMonth(int $employeeId, string $month, ?string $payrollRef = null): array
    {
        $key = BeautyCommissionStore::holdKey($employeeId, $month, $payrollRef);
        $heads = $this->heads($this->store->payableLines($employeeId, $month, $key));
        $out = [];
        $hold = [];
        foreach ($heads as $head => $h) {
            if (bccomp($h['sum'], '0', 4) <= 0) {
                continue;
            }
            $amount = self::round2($h['sum']);
            if (bccomp($amount, '0', 2) <= 0) {
                continue;
            }
            $hold = [...$hold, ...$h['ids']];
            $out[] = $head === 'tips'
                ? ['head' => 'BW-TIPS', 'amount' => $amount, 'label_en' => 'Tips', 'label_bn' => 'টিপ', 'account' => self::TIPS_ACCOUNT]
                : ['head' => 'BW-COMMISSION', 'amount' => $amount, 'label_en' => 'Commission', 'label_bn' => 'কমিশন', 'account' => self::COMMISSION_ACCOUNT];
        }
        $this->store->hold($employeeId, $key, $hold);

        return $out;
    }

    /**
     * ⓘ নিশ্চিতের সময়: কেবল খসড়ায় ওঠা সারি paid (Tab2-এর review, CO ১৯ ডিসেম্বর) — খসড়ার পরে অনুমোদিত সারি খোলা থাকে, পরের বেতনে আসে।
     *   গোলের পয়সার বাকি পরের মাসের সারি ([[BeautyCommissionStore::carry()]])।
     */
    public function settled(int $employeeId, string $month, string $payrollRef): void
    {
        // ⓘ রানের দাগ; আগের ধরনের (রান ছাড়া বানানো) খসড়া হলে কর্মী:মাস
        $lines = $this->store->held($employeeId, BeautyCommissionStore::holdKey($employeeId, $month, $payrollRef))
            ?: $this->store->held($employeeId, BeautyCommissionStore::holdKey($employeeId, $month));
        if ($lines === []) {
            return;
        }
        $this->engine->markPaid(array_column($lines, 'id'), $payrollRef);
        foreach ($this->heads($lines) as $head => $h) {
            $left = bcsub($h['sum'], self::round2($h['sum']), 4);
            if (bccomp($left, '0', 4) !== 0) {
                $this->store->carry($h['professional_id'], $head === 'tips' ? 'tip' : 'carry', $left, $month, $payrollRef);
            }
        }
    }

    /** দুই ঘরে গোল — অর্ধেক হলে শূন্য থেকে দূরে (bcmath কাটে, গোল করে না) */
    public static function round2(string $amount): string
    {
        return CommissionEngine::round2($amount);
    }

    /**
     * @param  list<array{id: int, professional_id: int, source: string, amount: string}>  $lines
     * @return array<string, array{sum: string, ids: list<int>, professional_id: int}>
     */
    private function heads(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $head = $l['source'] === 'tip' ? 'tips' : 'commission';
            $out[$head] ??= ['sum' => '0', 'ids' => [], 'professional_id' => $l['professional_id']];
            $out[$head]['sum'] = bcadd($out[$head]['sum'], $l['amount'], 4);
            $out[$head]['ids'][] = $l['id'];
        }

        return $out;
    }

    public function unsettled(string $payrollRef): void
    {
        $this->store->unpay($payrollRef);
    }
}
