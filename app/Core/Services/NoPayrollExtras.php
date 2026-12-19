<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\PayrollExtras;

/** ⭐ ডিফল্ট — বাড়তি কিছু নেই; বিউটি চালু না থাকা কোম্পানির বেতন আগের মতোই ([[PayrollExtras]])। */
final class NoPayrollExtras implements PayrollExtras
{
    public function forMonth(int $employeeId, string $month, ?string $payrollRef = null): array
    {
        return [];
    }

    public function settled(int $employeeId, string $month, string $payrollRef): void {}

    public function unsettled(string $payrollRef): void {}
}
