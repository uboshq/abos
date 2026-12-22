<?php

declare(strict_types=1);

namespace App\Core\Support;

/**
 * ⭐ মাটির ওপর দুই বিন্দু — অক্ষাংশ/দ্রাঘিমাংশ (২১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ স্থানাঙ্ক সবসময় স্ট্রিং-এ ঢোকে আর বেরোয় (ডাটাবেজের DECIMAL যেমন দেয়), তুলনা আর ঘর কাটা bcmath-এ।
 *   float কেবল এখানে, কেবল দূরত্বের ত্রিকোণমিতির ভিতরে — sin/cos স্ট্রিং চেনে না। ফল পূর্ণ মিটার, টাকা নয়।
 *   মাঠের ভিজিটের পথ ([[FieldService]]) আর দোকান যাচাইয়ের "কাছের দোকান" ([[ShopVisits]]) একই দূরত্ব মাপে।
 */
final class Geo
{
    private const EARTH_METRES = 6371000;

    /** ফর্ম বা ডাটাবেজের মান → সাত ঘরের স্থানাঙ্ক, ফাঁকা বা অচল হলে null */
    public static function coordinate(mixed $value): ?string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return bcadd((string) $value, '0', 7);
    }

    /** দুই বিন্দুর দূরত্ব, পূর্ণ মিটারে (haversine) */
    public static function metres(string $lat1, string $lng1, string $lat2, string $lng2): int
    {
        [$p1, $l1, $p2, $l2] = array_map(fn (string $d): float => deg2rad((float) $d), [$lat1, $lng1, $lat2, $lng2]);
        $a = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(($l2 - $l1) / 2) ** 2;

        return (int) round(self::EARTH_METRES * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    /** স্থানাঙ্ক নেই, বা ০,০ (ফোন জায়গা না পেলে যা পাঠায়) */
    public static function isNowhere(mixed $lat, mixed $lng): bool
    {
        $lat = self::coordinate($lat);
        $lng = self::coordinate($lng);
        if ($lat === null || $lng === null) {
            return true;
        }

        return bccomp(ltrim($lat, '-'), '0.0001', 7) < 0 && bccomp(ltrim($lng, '-'), '0.0001', 7) < 0;
    }

    /** মানচিত্রের লিংকের জন্য "অক্ষাংশ,দ্রাঘিমাংশ", ছয় ঘরে */
    public static function pair(mixed $lat, mixed $lng): string
    {
        $trim = fn (string $v): string => rtrim(rtrim($v, '0'), '.');

        // ⓘ শেষের শূন্য বাদ — 23.800000 নয়, 23.8 (আগের মানচিত্রের লিংকের মতোই)
        return $trim(Money::round(self::coordinate($lat) ?? '0', 6)).','.$trim(Money::round(self::coordinate($lng) ?? '0', 6));
    }

    /** একটা বিন্দুর চারপাশের বাক্স — SQL-এর মোটা ছাঁকনির জন্য, [নিচে, উপরে] */
    public static function around(string $centre, string $by): array
    {
        return [bcsub($centre, $by, 7), bcadd($centre, $by, 7)];
    }
}
