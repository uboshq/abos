<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\SalesOrderFreight;

/** ⓘ কমার্স না থাকলে — কোনো বিক্রয় আদেশে ডেলিভারি চার্জ নেই ([[SalesOrderFreight]]) */
final class NoSalesOrderFreight implements SalesOrderFreight
{
    public function chargeFor(int $salesOrderId): string
    {
        return '0';
    }
}
