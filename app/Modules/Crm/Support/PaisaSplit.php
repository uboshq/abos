<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

/**
 * টাকা ভাগ পয়সায় — একটাই নিয়ম ([[Forecasts]], [[DealCredits]])।
 *
 * ⭐ প্রত্যেকের ভাগ নিচে গোল (floor), বাকি পয়সা তালিকার শুরু থেকে একটা একটা করে — যোগফল ঠিক মোটের ভাগের সমান, এক পয়সাও
 *    এদিক-ওদিক নয়। ভাগ বেসিস-পয়েন্টে (১০০% = ১০০০০)।
 */
final class PaisaSplit
{
    /**
     * @param  array<int, int>  $bp  চাবি => বেসিস-পয়েন্ট
     * @return array<int, int> চাবি => পয়সা
     */
    public static function of(int $paisa, array $bp): array
    {
        $parts = array_map(fn (int $b) => intdiv($paisa * $b, 10000), $bp);
        $left = intdiv($paisa * array_sum($bp), 10000) - array_sum($parts);
        foreach (array_keys($parts) as $key) {
            if ($left <= 0) {
                break;
            }
            $parts[$key]++;
            $left--;
        }

        return $parts;
    }

    /** "1234.56" → 123456 (অর্ধেক পয়সা উপরে) */
    public static function paisa(string $taka): int
    {
        return (int) bcadd(bcmul($taka, '100', 4), bccomp($taka, '0', 4) < 0 ? '-0.5' : '0.5', 0);
    }

    /** শতাংশ "33.33" → ৩৩৩৩ বেসিস-পয়েন্ট */
    public static function bp(string $pct): int
    {
        return (int) bcmul($pct, '100', 0);
    }
}
