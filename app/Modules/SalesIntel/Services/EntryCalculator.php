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
