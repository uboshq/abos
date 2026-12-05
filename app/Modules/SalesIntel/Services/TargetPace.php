<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use InvalidArgumentException;

/**
 * লক্ষ্যের হিসাব — অর্জন আর "দিনের গতিতে মাস শেষে" (নমুনা v3 পর্দা ১০, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ── সূত্র ───────────────────────────────────────────────────────────
 *   অর্জন %          = এ পর্যন্ত ÷ লক্ষ্য × ১০০                     (লক্ষ্য শূন্য হলে অর্জন নেই — null)
 *   মাস শেষে (গতিতে) = এ পর্যন্ত ÷ পেরোনো দিন × মাসের দিন
 *   নমুনা: ৳1,16,659.20 ÷ 1 × 31 = ৳36,16,435.20;  ৳1,16,659.20 ÷ ৳25,00,000 = 4.7%
 *
 * ⓘ সব bcmath-এ, ৪ দশমিকে (Money::SCALE) — float নয়; দেখানোর সময় গোল করা হয়, হিসাবে নয়।
 * ⛔ পেরোনো দিন ১ থেকে মাসের দিন পর্যন্ত; এ পর্যন্ত ঋণাত্মক নয়।
 */
final class TargetPace
{
    /** মাস শেষে এই গতিতে কত হবে */
    public static function monthEnd(string|int|float $soFar, int $daysPassed, int $daysInMonth): string
    {
        $done = self::nonNegative($soFar, 'so far');

        if ($daysInMonth < 28 || $daysInMonth > 31 || $daysPassed < 1 || $daysPassed > $daysInMonth) {
            throw new InvalidArgumentException("days passed {$daysPassed} must be 1..{$daysInMonth}");
        }

        // ⓘ আগে গুণ, তারপর ভাগ — ভাগের গোলমাল একবারই, শেষে
        return bcdiv(bcmul($done, (string) $daysInMonth, Money::SCALE), (string) $daysPassed, Money::SCALE);
    }

    /** অর্জন % — চার দশমিকে; লক্ষ্য শূন্য হলে null (শূন্য দিয়ে ভাগ নয়, "০%"-ও নয়) */
    public static function achievement(string|int|float $soFar, string|int|float $target): ?string
    {
        $done = self::nonNegative($soFar, 'so far');
        $goal = self::nonNegative($target, 'target');

        if (bccomp($goal, '0', Money::SCALE) === 0) {
            return null;
        }

        return bcdiv(bcmul($done, '100', Money::SCALE), $goal, Money::SCALE);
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
