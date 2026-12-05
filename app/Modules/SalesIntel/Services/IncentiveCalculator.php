<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use InvalidArgumentException;

/**
 * ইনসেনটিভের হিসাব — তিন ধরনের নিয়ম, এক জায়গায় (নমুনা v3 পর্দা ১১, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ── সূত্র ───────────────────────────────────────────────────────────
 *   পরিমাণ ধরে / কার্টন ধরে:  গুচ্ছ = ⌊পরিমাণ ÷ গুচ্ছের মাপ⌋;  পাওনা = গুচ্ছ × হার
 *       ⓘ কার্টন = গুচ্ছের মাপ কার্টনের পিস (নিয়মে লেখা) — একই সূত্র।
 *       নমুনা: 2,280 পিস, প্রতি ১০০-তে ৳200 → ⌊22.8⌋ = 22 → ৳4,400
 *   লক্ষ্যের % (ধাপে):  অর্জন % ≥ ধাপের % হলে সেই ধাপের টাকা; সবচেয়ে উঁচু যে ধাপ ছুঁয়েছে সেটাই (যোগ নয়)
 *       নমুনা: ১০০%-এ ৳5,000, ১২০%-এ ৳8,000 → ১১০% = ৳5,000; ১২৫% = ৳8,000
 *   শেষে সর্বোচ্চ সীমা:  পাওনা = min(পাওনা, সীমা)   (সীমা না থাকলে যা হল তাই)
 *
 * ⛔ কেবল পূর্ণ গুচ্ছ — ভগ্নাংশ কখনো টাকা হয় না। ⛔ কোনো সংখ্যা ঋণাত্মক নয়; গুচ্ছের মাপ শূন্যের বেশি।
 * ⓘ সব bcmath-এ, ৪ দশমিকে — float নয়।
 */
final class IncentiveCalculator
{
    /**
     * পরিমাণ বা কার্টন ধরে।
     *
     * @return array{groups: string, earned: string, paid: string, capped: bool}
     */
    public static function perGroup(string|int|float $qty, string|int|float $groupSize, string|int|float $rate, string|int|float|null $cap = null): array
    {
        $q = self::nonNegative($qty, 'qty');
        $size = self::nonNegative($groupSize, 'group size');
        $r = self::nonNegative($rate, 'rate');

        if (bccomp($size, '0', Money::SCALE) <= 0) {
            throw new InvalidArgumentException('group size must be more than 0');
        }

        // ⓘ bcdiv scale 0 = শূন্যের দিকে কাটা = ⌊ ⌋ (ঋণাত্মক নয় বলে)
        $groups = bcdiv($q, $size, 0);
        $earned = bcmul($groups, $r, Money::SCALE);

        return ['groups' => $groups] + self::capped($earned, $cap);
    }

    /**
     * লক্ষ্যের % ধরে, ধাপে।
     *
     * @param  list<array{0: string|int|float, 1: string|int|float}>  $steps  [ধাপের %, টাকা] — যে কোনো ক্রমে
     * @return array{step: string|null, earned: string, paid: string, capped: bool}
     */
    public static function byTargetSteps(string|int|float $achievedPercent, array $steps, string|int|float|null $cap = null): array
    {
        $pct = self::nonNegative($achievedPercent, 'achieved %');
        $best = null;
        $earned = '0';

        foreach ($steps as $i => $step) {
            $at = self::nonNegative($step[0], "step {$i} %");
            $amount = self::nonNegative($step[1], "step {$i} amount");

            if (bccomp($pct, $at, Money::SCALE) >= 0 && ($best === null || bccomp($at, $best, Money::SCALE) > 0)) {
                $best = $at;
                $earned = $amount;
            }
        }

        return ['step' => $best] + self::capped(bcadd($earned, '0', Money::SCALE), $cap);
    }

    /** @return array{earned: string, paid: string, capped: bool} */
    private static function capped(string $earned, string|int|float|null $cap): array
    {
        if ($cap === null || $cap === '') {
            return ['earned' => $earned, 'paid' => $earned, 'capped' => false];
        }

        $limit = self::nonNegative($cap, 'cap');
        $over = bccomp($earned, $limit, Money::SCALE) > 0;

        return ['earned' => $earned, 'paid' => $over ? $limit : $earned, 'capped' => $over];
    }

    private static function nonNegative(string|int|float $value, string $what): string
    {
        $v = Money::of($value);

        if (! is_numeric($v) || bccomp($v, '0', Money::SCALE) < 0) {
            throw new InvalidArgumentException("{$what} must be a number ≥ 0");
        }

        return bcadd($v, '0', Money::SCALE);
    }
}
