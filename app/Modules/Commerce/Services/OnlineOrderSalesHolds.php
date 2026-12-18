<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\SalesOrderHolds;
use App\Modules\Commerce\Models\OnlineOrder;

/**
 * ⭐ গ্যাপ ২৯-এর রিভিউ — আটকানো অনলাইন অর্ডারের বিক্রয় আদেশ থেকে চালান বা বিল নয় ([[SalesOrderHolds]], [[OrderHolds]])।
 * ⓘ ভাগের তালা: Sales-এর লেনদেন চলাকালে কেউ আটকালে সেটা চালান শেষ হলে বসে; আগে আটকানো থাকলে Sales এখানে দেখে ফেরে।
 */
final class OnlineOrderSalesHolds implements SalesOrderHolds
{
    public function heldReason(int $salesOrderId): ?string
    {
        $row = OnlineOrder::query()->where('sales_order_id', $salesOrderId)->sharedLock()->first(['id', 'held_at', 'hold_reason']);

        return $row === null || $row->held_at === null ? null : (string) $row->hold_reason;
    }
}
