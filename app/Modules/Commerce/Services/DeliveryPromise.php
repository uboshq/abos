<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\Hub;
use App\Modules\Commerce\Models\OnlineOrder;
use Carbon\CarbonImmutable;

/**
 * ⭐ গ্যাপ ৩৫ — আনুমানিক পৌঁছানোর দিন (Shopify "delivery promise", BigCommerce/Magento-র "estimated delivery")।
 * ⓘ অর্ডারের মুহূর্তে একবার ঠিক হয়, অর্ডারে লেখা থাকে — পরে জোনের দিন বদলালে আগের কথা বদলায় না।
 * ⓘ ক্রমে: ক্রেতার বাছা দিন (E4) → হাবের অর্ডারে কিছু নয় (তার নিজের মিনিটের কথা, D7) → জোনের দিন (আজ + দিন)।
 * ⛔ কেবল দেখানো — দাম, মজুদ, অর্ডারের ধাপ কিছুই বদলায় না।
 */
final class DeliveryPromise
{
    public function on(?DeliveryZone $zone, mixed $slotDate, ?Hub $hub): ?string
    {
        if ($slotDate !== null && $slotDate !== '') {
            return CarbonImmutable::parse((string) $slotDate)->toDateString();
        }

        if ($hub !== null || $zone === null || (int) $zone->days <= 0) {
            return null;
        }

        return CarbonImmutable::today()->addDays((int) $zone->days)->toDateString();
    }

    /** ⓘ কথার দিন পেরোল অথচ অর্ডার এখনো দোকানে (হাতে দেওয়া হয়নি) */
    public function late(OnlineOrder $order): bool
    {
        return $order->expected_on !== null && $order->status->isOpen() && $order->expected_on->lt(CarbonImmutable::today());
    }
}
