<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use Closure;

/**
 * ⭐ পুরনো পণ্য কিনে টাকা "পাওনা হিসেবে রাখা" — কোন মানুষের কত (৩০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ খাতায় এটা গ্রাহকের পাওনার খাতে ক্রেডিট, তাই স্থিতিপত্রে এতদিন "গ্রাহকের অগ্রিম"-এর ভেতরে মিশে ছিল — অথচ অগ্রিম মানে
 * মাল দিতে হবে, আর এটা মানে টাকা দিতে হবে (IAS 1.55: ভিন্ন ধরনের দায় আলাদা লাইনে)। হিসাব কেবল এই চুক্তি চেনে;
 * বিক্রয় বন্ধ থাকলে [[NoSellersOwed]] — কারও কাছে কিছু কেনা হয়নি।
 */
interface SellersOwed
{
    /**
     * @param  Closure(mixed, string): mixed  $branches  শাখার দেয়াল — স্থিতিপত্র যেটা খাতায় বসায়, ঠিক সেটাই
     * @return array<int, string> গ্রাহকের id => ঐ দিন পর্যন্ত রাখা মোট টাকা
     */
    public function kept(int $companyId, string $asOf, Closure $branches): array;
}
