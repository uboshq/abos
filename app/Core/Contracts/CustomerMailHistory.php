<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Carbon\CarbonImmutable;

/**
 * গ্রাহকের পাতায় রাখা মেইল (Gmail, Outlook বা কোম্পানির মেইল — মেইল মডিউলের "গ্রাহকের পাতায় রাখুন") — অন্য মডিউল
 * মেইল মডিউলের নাম না জেনে পড়ে (CRM-এর টাইমলাইন, ১৯ ডিসেম্বর ২০২৬)। মেইল বন্ধ থাকলে খালি ([[NoCustomerMailHistory]])।
 *
 * ⓘ কেবল বিষয়, প্রেরক আর সময় — মেইলের লেখা নয়, সেটা মেইলবক্সের অনুমতিতেই খোলে।
 */
interface CustomerMailHistory
{
    /**
     * @param  int  $customerId  ⛔ এই গ্রাহক-ID ধরে — অন্য শাখার একই মানুষের মেইল আসে না
     * @return list<array{id: int, at: CarbonImmutable, subject: ?string, from: ?string}>
     */
    public function forCustomer(int $customerId, ?CarbonImmutable $from, ?CarbonImmutable $to, int $limit): array;
}
