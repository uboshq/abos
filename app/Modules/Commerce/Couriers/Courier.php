<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\Shipment;

/**
 * একটা কুরিয়ারের চালক (D4, 20 Dec 2026)।
 *
 * ⛔ নিয়ম, প্রতিটা চালকের:
 *   ১. `book()`-এ COD-এর অঙ্ক আমাদের হিসাব থেকে (বিক্রয় আদেশ − আগে পাওয়া), ফর্ম থেকে নয়।
 *   ২. `track()` কুরিয়ারের সার্ভারে জিজ্ঞেস করে — webhook-এর কথা কেবল "আবার দেখো" ডাক, তার ধাপ বিশ্বাস করা হয় না।
 *   ৩. চাবি কেবল [[CourierAccount::secret()]] থেকে; লগে বা ভুলের বার্তায় চাবি যায় না।
 */
interface Courier
{
    /** @param array{invoice: string, name: string, phone: string, address: string, cod: string, weight_grams: int, note: ?string, items: int} $parcel */
    public function book(CourierAccount $account, array $parcel, ?DeliveryZone $zone): Booked;

    public function track(CourierAccount $account, Shipment $shipment): Tracked;

    /**
     * ⓘ webhook-এর অনুরোধ এই কুরিয়ারের কিনা (সই/টোকেন) আর কোন পার্সেলের — নম্বর ফেরে, না মিললে null।
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $headers  ছোট হাতের নাম
     */
    public function hookConsignment(CourierAccount $account, array $input, array $headers): ?string;
}
