<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\OnlineOrder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ২৯ — অর্ডার আটকে রাখা আর ছাড়া।
 * ⛔ আটকানো থাকলে তৈরি আর হাতে দেওয়া ([[OnlineOrders::move()]]) আর কুরিয়ার বুক ([[Shipments::assertShippable()]]) হয় না;
 *    বাতিল চলে — আটকে রাখা মানে থামা, বাতিলের পথ বন্ধ নয়।
 * ⓘ ক্রেতা কেবল "প্রক্রিয়াধীন" দেখেন — কারণ আর আটকানোর খবর তাঁর কোনো পাতায় যায় না।
 * ⓘ অর্ডারের সারিতে তালা — দুই কর্মী একসাথে আটকালে বা ছাড়লে একটাই হয়।
 */
final class OrderHolds
{
    public function hold(OnlineOrder $order, string $reason, ?int $userId): OnlineOrder
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['hold_reason' => __('commerce::order_hold.refuse.no_reason')]);
        }

        /*
         * ⛔ রিভিউ (Service Mgt) — কুরিয়ার বুক আর আটকানো একসাথে নয়: বুক করা কুরিয়ারের API-তে যায় লেনদেনের বাইরে,
         *    [[Shipments::book()]]-এর একই Cache তালার ভেতরে। আটকানোও সেই তালা নেয় — বুক চলাকালে "ব্যস্ত", পরে আবার।
         */
        $lock = Cache::lock('commerce.ship.'.$order->id, 60);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['hold_reason' => __('commerce::shipment.refuse.busy')]);
        }

        try {
            return $this->holdLocked($order, $reason, $userId);
        } finally {
            $lock->release();
        }
    }

    private function holdLocked(OnlineOrder $order, string $reason, ?int $userId): OnlineOrder
    {
        return DB::transaction(function () use ($order, $reason, $userId) {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $fresh->status->isOpen()) {
                throw ValidationException::withMessages(['hold_reason' => __('commerce::order.refuse.not_open')]);
            }

            if ($fresh->held_at !== null) {
                throw ValidationException::withMessages(['hold_reason' => __('commerce::order_hold.refuse.already')]);
            }

            $fresh->update(['held_at' => now(), 'hold_reason' => mb_substr($reason, 0, 255), 'held_by' => $userId]);

            return $fresh;
        });
    }

    public function release(OnlineOrder $order): OnlineOrder
    {
        return DB::transaction(function () use ($order) {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($fresh->held_at === null) {
                throw ValidationException::withMessages(['hold_reason' => __('commerce::order_hold.refuse.not_held')]);
            }

            $fresh->update(['held_at' => null, 'hold_reason' => null, 'held_by' => null]);

            return $fresh;
        });
    }
}
