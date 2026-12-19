<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\Storefront;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Support\PartyKinds;

/**
 * ⭐ D5গ (23 Dec 2026) — B2B দোকান: কে প্রাতিষ্ঠানিক ক্রেতা।
 *
 * ⓘ আলাদা "B2B অ্যাকাউন্ট" নেই — গ্রাহকের নিজের দলের ধরন (মাস্টার তালিকা, segment = b2b: প্রাতিষ্ঠানিক, পাইকারি, খুচরা বিক্রেতা,
 *    পরিবেশক…) আর দোকানে B2B চালু। ক্রেতা লগইন করা থাকতে হয় ([[BuyerLogins]]) — অচেনা ব্রাউজার কখনো পাইকারি দাম দেখে না।
 * ⓘ বাকিতে অর্ডারে বাকির সীমা বিক্রয়ের নিজের নিয়মে সবসময় দেখা হয় ([[OnlineOrders::limitSkipped()]])।
 */
final class TradeBuyers
{
    public function isTrade(Storefront $shop, ?Customer $customer): bool
    {
        if ($customer === null || ! (bool) $shop->trade_open || ! (bool) $customer->is_active || (int) $customer->branch_id !== (int) $shop->branch_id) {
            return false;
        }

        // ⓘ a channel partner (segment chn, owner 20 Dec 2026) buys at trade terms too
        return PartyKinds::isBusiness($customer->partyType?->segment);
    }
}
