<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\CodBlock;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ গ্যাপ ২১ — নির্দিষ্ট ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ (Shopify-র "disable COD for risky customers"-এর মতো)।
 *
 * ⓘ চেকআউটে তাঁর জন্য COD-এর ঘর দেখায় না, আর অর্ডার বসার পথেই ([[OnlineOrders::place()]]) আবার দেখা — কর্মীর বসানো অর্ডারেও।
 * ⛔ গ্রাহক একই শাখার একজনই (প্রতি শাখায় আলাদা গ্রাহক) — অন্য শাখার একই মানুষের ওপর খাটে না; এক গ্রাহকে একটাই চালু বন্ধ (সারি তালা)।
 */
final class CodBlocks
{
    public function blocks(?int $customerId): bool
    {
        return $customerId !== null && CodBlock::query()->where('customer_id', $customerId)->where('is_active', true)->exists();
    }

    public function block(Customer $customer, string $reason, ?int $userId): CodBlock
    {
        return DB::transaction(function () use ($customer, $reason, $userId): CodBlock {
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();

            $open = CodBlock::query()->where('customer_id', $customer->id)->where('is_active', true)->first();

            // ⓘ আগেই বন্ধ — নতুন কারণটাই থাকে (নিরীক্ষার খাতায় আগেরটা), দ্বিতীয় সারি নয়
            if ($open !== null) {
                $open->update(['reason' => $reason]);

                return $open;
            }

            return CodBlock::query()->create(['customer_id' => $customer->id, 'reason' => $reason, 'is_active' => true, 'created_by' => $userId]);
        });
    }

    public function lift(CodBlock $block): void
    {
        DB::transaction(function () use ($block): void {
            CodBlock::query()->whereKey($block->id)->lockForUpdate()->first()?->update(['is_active' => false]);
        });
    }
}
