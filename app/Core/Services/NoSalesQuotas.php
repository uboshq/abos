<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\SalesQuotas;

/** বিক্রয় মডিউল নেই — লক্ষ্য-অর্জন জানা নেই, null ([[SalesQuotas]])। ⛔ মিথ্যা "০ অর্জন" নয়। */
final class NoSalesQuotas implements SalesQuotas
{
    public function month(string $month, ?array $branchIds): ?array
    {
        return null;
    }
}
