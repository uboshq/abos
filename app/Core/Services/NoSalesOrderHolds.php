<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\SalesOrderHolds;

/** ⓘ কমার্স না থাকলে — কোনো বিক্রয় আদেশ আটকানো নয় ([[SalesOrderHolds]]) */
final class NoSalesOrderHolds implements SalesOrderHolds
{
    public function heldReason(int $salesOrderId): ?string
    {
        return null;
    }
}
