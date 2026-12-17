<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\SalesOrderFreight;
use App\Modules\Commerce\Models\OnlineOrder;

/**
 * ⓘ অনলাইন অর্ডারের জোনের ডেলিভারি চার্জ — বিক্রয় আদেশ থেকে বিল হলে Sales জিজ্ঞেস করে ([[SalesOrderFreight]])।
 */
final class OnlineOrderFreight implements SalesOrderFreight
{
    public function chargeFor(int $salesOrderId): string
    {
        $charge = OnlineOrder::query()->where('sales_order_id', $salesOrderId)->value('delivery_charge');

        return $charge === null ? '0' : (string) $charge;
    }
}
