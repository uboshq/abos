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

    public function forMonth(int $employeeId, string $month): array
    {
        $due = $this->engine->payrollExtras($employeeId, $month);
        $out = [];
        if (bccomp($due['commission'], '0', 2) > 0) {
            $out[] = ['head' => 'BW-COMMISSION', 'amount' => bcadd($due['commission'], '0', 2), 'label_en' => 'Commission', 'label_bn' => 'কমিশন', 'account' => self::COMMISSION_ACCOUNT];
        }
        if (bccomp($due['tips'], '0', 2) > 0) {
            $out[] = ['head' => 'BW-TIPS', 'amount' => bcadd($due['tips'], '0', 2), 'label_en' => 'Tips', 'label_bn' => 'টিপ', 'account' => self::TIPS_ACCOUNT];
        }

        return $out;
    }

    public function settled(int $employeeId, string $month, string $payrollRef): void
    {
        $this->engine->markPaid($this->engine->payrollExtras($employeeId, $month)['ids'], $payrollRef);
    }

    public function unsettled(string $payrollRef): void
    {
        $this->store->unpay($payrollRef);
    }
}
