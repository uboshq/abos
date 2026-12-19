<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ বিক্রয় আদেশের একটা সারির দর কি অন্য মডিউলের দোকান ঠিক করেছে — ডিজিটাল কমার্স (CO, 20 Dec 2026, ডেমো হাঁটায় পাওয়া)।
 *
 * ⓘ অনলাইন দোকান নিজের দর তালিকায় বেচে; বিলের দাম-নিয়ম ([[\App\Modules\Sales\Models\PricingRule]]) মান দাম ধরে
 *   [[\App\Modules\Sales\Services\SalesPrice]] থেকে, তাই দোকানের প্রতিটা অর্ডারের বিল আটকাত। এই চুক্তি বলে: বিলের সারি চালানের
 *   সারি → আদেশের সারি পর্যন্ত বাঁধা থাকলে মান দাম = দোকানের রাখা দর।
 * ⛔ কেবল দোকান যে দর বসিয়েছিল সেটাই — আদেশে কেউ হাতে দর বদলালে null (মাফ নেই)। বিলের সারির দর হাতে নামালে নিয়ম আগের মতোই থামায়,
 *   কারণ মাপা হয় বিলের দর বনাম এই দর। Sales কমার্স চেনে না; কমার্স না থাকলে [[\App\Core\Services\NoOrderLinePricedElsewhere]]।
 */
interface OrderLinePricedElsewhere
{
    /** ⓘ দোকানের রাখা দর (চার দশমিকের লেখা), নইলে null */
    public function agreedRate(int $salesOrderLineId): ?string;
}
