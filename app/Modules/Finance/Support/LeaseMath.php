<?php

declare(strict_types=1);

namespace App\Modules\Finance\Support;

/**
 * ইজারার অঙ্ক (IFRS 16.26, 16.36) — ভাড়ার আজকের মূল্য, মাসে মাসে সুদ, আর সমান অবচয়।
 *
 * ⓘ মাসিক হার = বার্ষিক হার ÷ ১২। ভাড়া মাসের শুরুতে দিলে প্রথম মাসের ভাড়ায় ছাড় নেই; শেষে দিলে প্রথম মাসেও এক মাসের ছাড়।
 * ⓘ পয়সার গোলটা শেষ মাসের সুদ আর অবচয় মিটিয়ে নেয়, তাই দায় আর সম্পদ দুটোই ঠিক শূন্যে নামে।
 */
final class LeaseMath
{
    public const START = 'start';

    public const END = 'end';

    /** @var list<string> */
    public const PAYS_AT = [self::START, self::END];

    private const SCALE = 14;

    /** @param list<string> $rents */
    public static function presentValue(array $rents, string $annualRate, string $paysAt): string
    {
        $step = bcadd('1', bcdiv($annualRate, '1200', self::SCALE), self::SCALE);
        $factor = $paysAt === self::END ? $step : '1';
        $sum = '0';

        foreach ($rents as $rent) {
            $sum = bcadd($sum, bcdiv($rent, $factor, self::SCALE), self::SCALE);
            $factor = bcmul($factor, $step, self::SCALE);
        }

        return self::paisa($sum);
    }

    /**
     * @param  list<string>  $rents
     * @param  string  $asset  যত টাকা বাকি মাসগুলোয় অবচয় হবে
     * @return list<array{opening: string, rent: string, interest: string, closing: string, depreciation: string}>
     */
    public static function months(array $rents, string $annualRate, string $paysAt, string $asset): array
    {
        $rate = bcdiv($annualRate, '1200', self::SCALE);
        $count = count($rents);
        $owed = self::presentValue($rents, $annualRate, $paysAt);
        $left = self::paisa($asset);
        $each = $count === 0 ? '0' : self::paisa(bcdiv($left, (string) $count, self::SCALE));
        $rows = [];

        foreach ($rents as $i => $rent) {
            $last = $i === $count - 1;
            $rent = self::paisa($rent);
            $base = $paysAt === self::END ? $owed : bcsub($owed, $rent, 2);
            $interest = $last ? bcsub($rent, $owed, 2) : self::paisa(bcmul($base, $rate, self::SCALE));
            $closing = bcsub(bcadd($owed, $interest, 2), $rent, 2);
            $wear = $last || bccomp($each, $left, 2) > 0 ? $left : $each;
            $rows[] = ['opening' => $owed, 'rent' => $rent, 'interest' => $interest, 'closing' => $closing, 'depreciation' => $wear];
            $owed = $closing;
            $left = bcsub($left, $wear, 2);
        }

        return $rows;
    }

    private static function paisa(string $amount): string
    {
        return bcadd($amount, bccomp($amount, '0', self::SCALE) < 0 ? '-0.005' : '0.005', 2);
    }
}
