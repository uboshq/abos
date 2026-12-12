<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

/**
 * ⭐ IMEI-র শেষ অঙ্কের পরীক্ষা (Luhn) — ৩GPP TS 23.003: ১৪ অঙ্কের পরিচয় + ১টা যাচাই-অঙ্ক = ১৫ অঙ্ক।
 *
 * ⓘ কাউন্টারে একটা অঙ্ক ভুল টাইপ বা স্ক্যান হলে ধরা পড়ে, পিস খাতায় ঢোকার আগেই। ⛔ এটা চুরি বা নকল ধরে না —
 *   ওটা NEIR-এর কাজ (হাতে যাচাই, কে করলেন সহ)।
 */
final class Imei
{
    /** ⓘ ঠিক ১৫টা অঙ্ক, আর শেষটা বাকি চৌদ্দটার যাচাই-অঙ্ক */
    public static function valid(string $imei): bool
    {
        $imei = trim($imei);

        if (preg_match('/^\d{15}$/', $imei) !== 1) {
            return false;
        }

        return self::checkDigit(substr($imei, 0, 14)) === (int) $imei[14];
    }

    /**
     * ⓘ ডান দিক থেকে প্রতি দ্বিতীয় অঙ্ক দ্বিগুণ (৯-এর বেশি হলে ৯ বাদ), সব যোগ, আর যোগফলকে দশের গুণিতকে তুলতে যা লাগে।
     */
    public static function checkDigit(string $body): int
    {
        $sum = 0;
        $digits = strrev($body);

        for ($i = 0, $n = strlen($digits); $i < $n; $i++) {
            $d = (int) $digits[$i];

            if ($i % 2 === 0) {
                $d *= 2;
                $d = $d > 9 ? $d - 9 : $d;
            }

            $sum += $d;
        }

        return (10 - $sum % 10) % 10;
    }
}
