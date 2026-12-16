<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

/**
 * অনলাইন অর্ডার কীভাবে ক্রেতার হাতে যায় (D2, 18 Dec 2026)।
 *
 * - DELIVERY: বাড়িতে পৌঁছানো (কুরিয়ার D4-এ)।
 * - PICKUP: ক্লিক-অ্যান্ড-কালেক্ট — অনলাইনে কিনে দোকান থেকে নেয়।
 * - AISLE: এন্ডলেস আইল — কাউন্টারে মাল নেই, অন্য গুদামের মাল অর্ডার করে দেওয়া; দোকানে বা বাড়িতে পৌঁছায়।
 */
enum Fulfilment: string
{
    case DELIVERY = 'delivery';
    case PICKUP = 'pickup';
    case AISLE = 'aisle';

    /** ⓘ ঠিকানা লাগে বাড়িতে পাঠালে; শাখা লাগে দোকান থেকে নিলে */
    public function needsAddress(): bool
    {
        return $this === self::DELIVERY;
    }

    public function needsPickupBranch(): bool
    {
        return $this !== self::DELIVERY;
    }
}
