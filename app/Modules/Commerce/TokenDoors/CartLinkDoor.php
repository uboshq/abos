<?php

declare(strict_types=1);

namespace App\Modules\Commerce\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\Storefront;

/**
 * ⭐ ফেলে যাওয়া কার্টের মনে-করানো থামানোর লিংকের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ দোকান আগে চেনে [[OpensTheShopDoor]] (দোকান চালু, কোম্পানি খোলা); এই দরজা টোকেনটা খাতায় আছে কিনা দেখে,
 *   আর নিয়ন্ত্রক নিজে দোকান ধরে আবার মেলায় (দুই স্তর)। থামানো একবারই কাজ করে, আবার চাপলে কিছু বদলায় না।
 */
final class CartLinkDoor implements OpensByToken
{
    public function module(): string
    {
        return 'commerce';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'ফেলে যাওয়া কার্টের SMS মনে-করানো থামানো — কেবল সেই কার্টের, আর কিছু বদলায় না';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $row = Cart::acrossAllCompanies()->where('token', $token)->first();
        if ($row === null) {
            return null;
        }
        $shop = Storefront::acrossAllCompanies()->whereKey($row->storefront_id)->first();

        return $shop === null || (int) $shop->company_id !== (int) $row->company_id ? null
            : new TokenDoorKey((int) $row->company_id, $shop->branch_id === null ? null : (int) $shop->branch_id, $row);
    }
}
