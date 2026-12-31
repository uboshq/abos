<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Support\ConnectionCheck;

/**
 * একটা কুরিয়ারের চালক (D4, 20 Dec 2026)।
 *
 * ⛔ নিয়ম, প্রতিটা চালকের:
 *   ১. `book()`-এ COD-এর অঙ্ক আমাদের হিসাব থেকে (বিক্রয় আদেশ − আগে পাওয়া), ফর্ম থেকে নয়।
 *   ২. `track()` কুরিয়ারের সার্ভারে জিজ্ঞেস করে — webhook-এর কথা কেবল "আবার দেখো" ডাক, তার ধাপ বিশ্বাস করা হয় না।
 *   ৩. চাবি কেবল [[CourierAccount::secret()]] থেকে; লগে বা ভুলের বার্তায় চাবি যায় না।
 *   ৪. বুকিং পাঠিয়ে উত্তর না এলে [[BookingUnsure]] — "নিল না" নয়; পার্সেল কুরিয়ারের কাছে থাকতে পারে (৩১ ডিসেম্বর ২০২৬)।
 */
interface Courier
{
    /** @param array{invoice: string, name: string, phone: string, address: string, cod: string, weight_grams: int, note: ?string, items: int} $parcel */
    public function book(CourierAccount $account, array $parcel, ?DeliveryZone $zone): Booked;

    public function track(CourierAccount $account, Shipment $shipment): Tracked;

    /** ⭐ চাবি কাজ করে কি না — কোনো পার্সেল ছাড়া */
    public function check(CourierAccount $account): ConnectionCheck;

    /** ⭐ আমাদের চালান-নম্বরের পার্সেল কুরিয়ারের কাছে আছে কি না; `null` = কুরিয়ার বলতে পারে না বা উত্তর নেই */
    public function has(CourierAccount $account, string $invoice): ?bool;

    /** ⭐ কুরিয়ারের কাছে বাতিল; `false` = এই কুরিয়ারে API দিয়ে হয় না (পোর্টালে করতে হয়)। কুরিয়ার না বললে [[Refusal]] */
    public function cancel(CourierAccount $account, Shipment $shipment): bool;

    /**
     * ⭐ কুরিয়ারের নিজের শহর/জোন/এলাকার তালিকা, নামে সাজানো — জোনের পাতায় নম্বর হাতে লেখার বদলে বাছাই।
     *
     * @param  'city'|'zone'|'area'  $level
     * @return list<array{id: int, name: string}>
     */
    public function places(CourierAccount $account, string $level, ?int $parent): array;

    /**
     * ⓘ webhook-এর অনুরোধ এই কুরিয়ারের কিনা (সই/টোকেন) আর কোন পার্সেলের — নম্বর ফেরে, না মিললে null।
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $headers  ছোট হাতের নাম
     */
    public function hookConsignment(CourierAccount $account, array $input, array $headers): ?string;
}
