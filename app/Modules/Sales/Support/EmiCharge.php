<?php

declare(strict_types=1);

namespace App\Modules\Sales\Support;

use App\Core\Support\Money;

/**
 * ⭐ EMI-র দোকানের চার্জ — একটা সূত্র, এক জায়গায় (১২ ডিসেম্বর ২০২৬)।
 *
 *   চার্জ = অঙ্ক × হার ÷ ১০০, পয়সায় গোল (অর্ধেক হলে উপরে — [[Money::round()]])
 *   ব্যাংকে আসে = অঙ্ক − চার্জ
 *
 * ⓘ হাতে মেলানো (সমন্বয়কারী): ৳44,839 × 4.5% = 2,017.755 → ৳2,017.76; ব্যাংকে ৳42,821.24।
 * ⛔ float নয় — bcmath; গোল একবারই, শেষে। ব্যাংকে যা আসে তা চার্জ থেকে বিয়োগে, আলাদা গোল করে নয়: তাহলে দুই ভাগের যোগফল
 *   কখনো অঙ্ক থেকে এক পয়সা সরে যেত।
 */
final class EmiCharge
{
    /** @param  string  $ratePercent  4.5 = ৪.৫% */
    public static function charge(string $amount, string $ratePercent): string
    {
        return Money::round(bcdiv(bcmul(Money::of($amount), Money::of($ratePercent), 8), '100', 8), 2);
    }

    /** ব্যাংক যা জমা দেয় — অঙ্ক থেকে চার্জ বাদ */
    public static function net(string $amount, string $ratePercent): string
    {
        return bcsub(Money::of($amount), self::charge($amount, $ratePercent), 2);
    }
}
