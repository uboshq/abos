<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Modules\Restaurant\Models\RestOrder;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ডেলিভারি আর নিয়ে যাওয়া — রান্না থেকে হাতে পৌঁছানো পর্যন্ত (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ডেলিভারি: তৈরি হচ্ছে → রাইডারের হাতে (বের হলো) → পৌঁছাল। নিয়ে যাওয়া: তৈরি হচ্ছে → তৈরি (ডাকা হলো) → নিয়ে গেল।
 * ⛔ বিল ছাড়া খাবার দরজা পেরোয় না: বের হওয়া/নিয়ে যাওয়ার আগে অর্ডার বিলে তোলা (কাউন্টারে) বা টাকা নেওয়া থাকতে হয়।
 *   ক্যাশ-অন-ডেলিভারি হলে রাইডার ফিরে কাউন্টারে বিলটা মেটান — টাকার পথ একটাই ([[RestaurantOrders::bill()]])।
 */
final class DeliveryDesk
{
    public const PREPARING = 'preparing';

    public const READY = 'ready';

    public const OUT = 'out';

    public const DELIVERED = 'delivered';

    public const COLLECTED = 'collected';

    /** @var array<string, list<string>> ধরন → ধাপগুলো ক্রমে */
    public const STEPS = [
        RestOrder::DELIVERY => [self::PREPARING, self::OUT, self::DELIVERED],
        RestOrder::TAKEAWAY => [self::PREPARING, self::READY, self::COLLECTED],
    ];

    /** ⓘ "ঘর ছাড়ল" — এই ধাপে যেতে বিল লাগে */
    private const LEAVES = [self::OUT, self::COLLECTED];

    public function next(RestOrder $order): ?string
    {
        $steps = self::STEPS[$order->kind] ?? [];
        $at = array_search($order->delivery_state, $steps, true);

        return $at === false ? null : ($steps[$at + 1] ?? null);
    }

    /** ⭐ পরের ধাপে — কেবল পরেরটাতেই; রাইডারের নাম বের হওয়ার সময় লাগে। */
    public function advance(RestOrder $order, ?string $riderName = null, ?string $riderPhone = null): RestOrder
    {
        if ($order->status === RestOrder::CANCELLED) {
            throw ValidationException::withMessages(['order' => __('restaurant::orders.not_open', ['no' => $order->order_no])]);
        }

        $to = $this->next($order);
        if ($to === null) {
            throw ValidationException::withMessages(['order' => __('restaurant::delivery.no_next')]);
        }
        if (in_array($to, self::LEAVES, true) && ! in_array($order->status, [RestOrder::BILLED, RestOrder::PAID], true)) {
            throw ValidationException::withMessages(['order' => __('restaurant::delivery.bill_first')]);
        }
        if ($to === self::OUT && blank($riderName ?? $order->rider_name)) {
            throw ValidationException::withMessages(['rider_name' => __('restaurant::delivery.rider_needed')]);
        }

        $order->forceFill([
            'delivery_state' => $to,
            'rider_name' => $to === self::OUT ? trim((string) ($riderName ?? $order->rider_name)) : $order->rider_name,
            'rider_phone' => $to === self::OUT && filled($riderPhone) ? trim((string) $riderPhone) : $order->rider_phone,
            'dispatched_at' => $to === self::OUT ? now() : $order->dispatched_at,
            'delivered_at' => in_array($to, [self::DELIVERED, self::COLLECTED], true) ? now() : $order->delivered_at,
        ])->save();

        return $order;
    }
}
