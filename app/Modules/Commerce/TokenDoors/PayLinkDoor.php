<?php

declare(strict_types=1);

namespace App\Modules\Commerce\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;

/**
 * ⭐ অনলাইন অর্ডারের পেমেন্ট লিংকের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ দোকান আগে চেনে [[OpensTheShopDoor]] (দোকান চালু, কোম্পানি খোলা); এই দরজা টোকেনটা খাতায় আছে কিনা দেখে,
 *   আর নিয়ন্ত্রক নিজে দোকান ধরে আবার মেলায় (দুই স্তর)। লিংক অর্ডার যতদিন ততদিন খোলে (আগের মতোই)।
 */
final class PayLinkDoor implements OpensByToken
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
        return 'অনলাইন অর্ডারের পেমেন্ট লিংক — কেবল সেই অর্ডার দেখা, বাকি অঙ্কে গেটওয়ে বা গিফট কার্ডে পরিশোধ, সীমার ভিতরে ফেরত চাওয়া';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $row = OnlineOrder::acrossAllCompanies()->where('pay_token', $token)->first();
        if ($row === null) {
            return null;
        }
        $shop = Storefront::acrossAllCompanies()->whereKey($row->storefront_id)->first();

        return $shop === null || (int) $shop->company_id !== (int) $row->company_id ? null
            : new TokenDoorKey((int) $row->company_id, $shop->branch_id === null ? null : (int) $shop->branch_id, $row);
    }
}
