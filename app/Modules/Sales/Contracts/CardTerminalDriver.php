<?php

declare(strict_types=1);

namespace App\Modules\Sales\Contracts;

use App\Modules\Sales\Models\CardCharge;

/**
 * ⭐ কার্ড মেশিনের একটা পথ (মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই যাতে করা যায়")।
 *
 * ⓘ প্রতিটা ব্যাংকের আসল নিয়ম (তারের বার্তা, Android অ্যাপ-থেকে-অ্যাপ, ক্লাউড API) এলে সে একটা নতুন পথ হয়ে
 *   [[CardTerminalDrivers]]-এ বসে; চার্জের খাতা, অঙ্কের পাহারা আর রসিদে খরচ — সবার এক ([[CardChargeService]])।
 */
interface CardTerminalDriver
{
    /** পথের নাম — `sal_card_terminals.driver` */
    public function key(): string;

    /** চার্জটা মেশিনের দিকে পাঠানো। ফল আসে পরে — সই-করা বার্তায় বা হাতে। */
    public function send(CardCharge $charge): void;

    /**
     * ক্যাশিয়ার কি এখন স্লিপ থেকে অনুমোদন নম্বর হাতে লিখতে পারেন?
     *
     * ⛔ জোড়া মেশিনে কেবল মেশিন সাড়া না দিলে — নইলে ক্যাশিয়ার অঙ্ক না মিলিয়েই নম্বর বসাতেন।
     */
    public function allowsByHand(CardCharge $charge): bool;
}
