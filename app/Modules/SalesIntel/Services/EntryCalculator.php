<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use InvalidArgumentException;

/**
 * এন্ট্রির টাকার হিসাব — পণ্য ধরে আর মোট টাকায়, দুটোই এক সূত্রে (মালিক "ok" নমুনা v2, ১ ডিসেম্বর ২০২৬)।
 *
 * ── সূত্র ───────────────────────────────────────────────────────────
 * সারি:  amount = (qty − qty_returned) × rate                 (ফ্রি মাল টাকায় নেই)
 * মাথা:  gross  = Σ qty × rate      ·   return = Σ qty_returned × rate
 *        net    = gross − return − discount                    (মোট টাকায়: gross, return, discount হাতে)
 * ⓘ তাই Σ amount = gross − return সবসময় — পণ্যের রিপোর্ট আর মোট মেলে।
 *
 * ⛔ ঋণাত্মক নয়: ফেরত গেলের বেশি নয়, ছাড় ফেরতের পরের টাকার বেশি নয়, কোনো সংখ্যা শূন্যের নিচে নয়।
 * ⓘ সব হিসাব bcmath-এ, ৪ দশমিকে (Money::SCALE) — float নয়।
 */
final class EntryCalculator
{
    /**
     * @param  list<array{qty: string|int|float, qty_returned?: string|int|float|null, qty_free?: string|int|float|null, rate: string|int|float}>  $lines
     * @return array{lines: list<string>, gross: string, return: string, discount: string, net: string}
     */
    public static function byProduct(array $lines, string|int|float|null $discount = '0'): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('product-wise entry needs at least one line');
        }

        $gross = '0';
        $returned = '0';
        $amounts = [];

        foreach ($lines as $i => $line) {
            $qty = self::nonNegative($line['qty'], "line {$i} qty");
            $back = self::nonNegative($line['qty_returned'] ?? '0', "line {$i} returned");
            self::nonNegative($line['qty_free'] ?? '0', "line {$i} free");
            $rate = self::nonNegative($line['rate'], "line {$i} rate");

            if (bccomp($back, $qty, 4) > 0) {
                throw new InvalidArgumentException("line {$i}: returned more than went out");
            }

            $lineGross = bcmul($qty, $rate, Money::SCALE);
            $lineBack = bcmul($back, $rate, Money::SCALE);
            $gross = bcadd($gross, $lineGross, Money::SCALE);
            $returned = bcadd($returned, $lineBack, Money::SCALE);
            $amounts[] = bcsub($lineGross, $lineBack, Money::SCALE);
        }

        return ['lines' => $amounts] + self::byValue($gross, $returned, $discount);
    }

    /**
     * ডেলিভারি (নমুনা v3-এর পর্দা ৭): পাঠানো `qty`, পৌঁছানো `qty_reached`, দোকানে ফেরত `qty_returned`।
     * সারি: amount = (পৌঁছানো − ফেরত) × rate · মাথা: gross = Σ পাঠানো × rate (বিলের টাকা),
     *        return = Σ (পাঠানো − পৌঁছানো + ফেরত) × rate (কম পৌঁছানো আর ফেরত), net = gross − return = Σ amount।
     * ⛔ পৌঁছানো পাঠানোর বেশি নয়; ফেরত পৌঁছানোর বেশি নয়। হাতে: 120 পাঠানো, 118 পৌঁছানো × ৳45 → বিল ৳5,400, নিট ৳5,310।
     *
     * @param  list<array{qty: string|int|float, qty_reached: string|int|float, qty_returned?: string|int|float|null, rate: string|int|float}>  $lines
     * @return array{lines: list<string>, gross: string, return: string, discount: string, net: string}
     */
    public static function byDelivery(array $lines): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('a delivery needs at least one line');
        }

        $gross = '0';
        $short = '0';
        $amounts = [];

        foreach ($lines as $i => $line) {
            $sent = self::nonNegative($line['qty'], "line {$i} sent");
            $reached = self::nonNegative($line['qty_reached'], "line {$i} reached");
            $back = self::nonNegative($line['qty_returned'] ?? '0', "line {$i} returned");
            $rate = self::nonNegative($line['rate'], "line {$i} rate");

            if (bccomp($reached, $sent, 4) > 0) {
                throw new InvalidArgumentException("line {$i}: more reached than was sent");
            }
            if (bccomp($back, $reached, 4) > 0) {
                throw new InvalidArgumentException("line {$i}: more returned than reached");
            }

            // ⓘ কম-আর-ফেরতের টাকা = বিল − সারির টাকা, আলাদা গুণ নয় — bcmul ৪ ঘরে কাটে, দুই গুণ দুই জায়গায় কাটলে
            //    Σ সারি ≠ বিল − ফেরত হত এক পয়সার দশ হাজার ভাগে (Mac-এর property test, ২ ডিসেম্বর ২০২৬)
            $lineGross = bcmul($sent, $rate, Money::SCALE);
            $lineAmount = bcmul(bcsub($reached, $back, 4), $rate, Money::SCALE);
            $gross = bcadd($gross, $lineGross, Money::SCALE);
            $short = bcadd($short, bcsub($lineGross, $lineAmount, Money::SCALE), Money::SCALE);
            $amounts[] = $lineAmount;
        }

        return ['lines' => $amounts] + self::byValue($gross, $short, '0');
    }

    /**
     * ফেরত (নমুনা v3-এর পর্দা ৮): সারি amount = qty × rate; মাথা gross = net = Σ amount (ফেরতের নিজের হিসাব)।
     * ⛔ প্রতিটা সারিতে কারণ লাগে ([[REASONS]])। হাতে: 12 × ৳45 + 24 × ৳30 = ৳1,260।
     *
     * @param  list<array{qty: string|int|float, rate: string|int|float, reason?: string|null}>  $lines
     * @return array{lines: list<string>, gross: string, return: string, discount: string, net: string}
     */
    public static function byReturn(array $lines): array
    {
        if ($lines === []) {
            throw new InvalidArgumentException('a return needs at least one line');
        }

        $amounts = [];
        $gross = '0';
        foreach ($lines as $i => $line) {
            if (! in_array($line['reason'] ?? null, self::REASONS, true)) {
                throw new InvalidArgumentException("line {$i}: a return needs a reason");
            }
            $amount = bcmul(self::nonNegative($line['qty'], "line {$i} qty"), self::nonNegative($line['rate'], "line {$i} rate"), Money::SCALE);
            $amounts[] = $amount;
            $gross = bcadd($gross, $amount, Money::SCALE);
        }

        return ['lines' => $amounts] + self::byValue($gross, '0', '0');
    }

    /** ফেরতের কারণ */
    public const REASONS = ['expired', 'damaged', 'unsold', 'other'];

    /** @return array{gross: string, return: string, discount: string, net: string} */
    public static function byValue(string|int|float|null $gross, string|int|float|null $returned = '0', string|int|float|null $discount = '0'): array
    {
        $g = self::nonNegative($gross ?? '0', 'gross');
        $r = self::nonNegative($returned ?? '0', 'return');
        $d = self::nonNegative($discount ?? '0', 'discount');

        if (bccomp($r, $g, Money::SCALE) > 0) {
            throw new InvalidArgumentException('return is more than gross');
        }

        $afterReturn = bcsub($g, $r, Money::SCALE);

        if (bccomp($d, $afterReturn, Money::SCALE) > 0) {
            throw new InvalidArgumentException('discount is more than what is left after returns');
        }

        return ['gross' => $g, 'return' => $r, 'discount' => $d, 'net' => bcsub($afterReturn, $d, Money::SCALE)];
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
