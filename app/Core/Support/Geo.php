<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ অক্ষাংশ/দ্রাঘিমাংশ আর মাপের (মিটার) হিসাব — এক জায়গায়।
 *
 * ⓘ মানচিত্র, দূরত্ব আর পথের জন্য সংখ্যাটা float হতেই হয় (sin/cos/deg2rad কেবল float নেয়)।
 *   টাকা নয় — টাকা থাকে bcmath-এ ([[Money]])। আগে তিনটা ফাইলে আলাদা আলাদা `(float)` ছিল
 *   (লগইনের জায়গা, মাঠের ভিজিট, বার্তার অবস্থান); এখন সবাই এখানে আসে, তাই float-এর
 *   ছাড় একটাই ([[MoneyIsNeverAFloatTest]])।
 */
final class Geo
{
    /** পৃথিবীর ব্যাস, কিমি — haversine-এর 2R */
    private const EARTH_DIAMETER_KM = 12742;

    /** একটা অঙ্ক (অক্ষাংশ, দ্রাঘিমাংশ, মিটার) float হিসেবে; অঙ্ক না হলে 0.0 */
    public static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /** ঘর পর্যন্ত গোল করা লেখা — মানচিত্রের লিংক আর ক্যাশের চাবির জন্য */
    public static function rounded(mixed $value, int $places): string
    {
        return (string) round(self::number($value), $places);
    }

    /** দুই বিন্দুর সরল দূরত্ব, কিমি (haversine) */
    public static function km(mixed $lat1, mixed $lng1, mixed $lat2, mixed $lng2): float
    {
        [$la1, $lo1, $la2, $lo2] = array_map(fn (mixed $v): float => deg2rad(self::number($v)), [$lat1, $lng1, $lat2, $lng2]);
        $h = sin(($la2 - $la1) / 2) ** 2 + cos($la1) * cos($la2) * sin(($lo2 - $lo1) / 2) ** 2;

        return self::EARTH_DIAMETER_KM * asin(min(1.0, sqrt($h)));
    }
}
