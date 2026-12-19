<?php

declare(strict_types=1);

namespace App\Core\Services;

/**
 * ⭐ বিল রাখার ডাকের ভেতরে যে সারিগুলোর দাম কোনো মডিউলের ইঞ্জিন বসিয়েছে — বিক্রির দাম-নিয়ম কেবল এগুলোকে মাফ করে
 *   ([[\App\Core\Contracts\BillPricedElsewhere::pricedLine()]], [[\App\Modules\Sales\Models\PricingRule]])।
 *
 * ⛔ কেবল সার্ভারের ভেতর থেকে: মডিউল নিজে রাখার ডাকটা [[during()]]-এ মোড়ে; অনুরোধের কোনো ঘর এখানে আসে না।
 *   পণ্য আর দর হুবহু মিললে, প্রতিটা একবারই, আর কেবল যে মডিউল জানিয়েছে তার নামে; ডাক শেষে (ভুল হলেও) কিছুই থাকে না।
 * ⓘ ডেমো, 19 Dec 2026: নিয়ম "নিচে নয়, 0%" থাকায় সেলুনের প্যাকেজ/সদস্যের প্রতিটা বিল কাউন্টারে ফেরত আসত; রেস্টুরেন্টের মেনু-কার্ডের দামেও একই।
 */
final class PricedLines
{
    /** @var array<int, array{module: string, product_id: int, rate: string, reason: string}> */
    private static array $vouched = [];

    /**
     * @template T
     *
     * @param  list<array{product_id: int|string, rate: string, reason: string}>  $lines
     * @param  \Closure(): T  $park
     * @return T
     */
    public static function during(string $module, array $lines, \Closure $park): mixed
    {
        $before = self::$vouched;
        foreach ($lines as $l) {
            self::$vouched[] = ['module' => $module, 'product_id' => (int) $l['product_id'], 'rate' => bcadd((string) $l['rate'], '0', 4), 'reason' => (string) $l['reason']];
        }
        try {
            return $park();
        } finally {
            self::$vouched = $before;
        }
    }

    public static function take(string $module, int $productId, string $rate): ?string
    {
        $rate = bcadd($rate, '0', 4);
        foreach (self::$vouched as $i => $v) {
            if ($v['module'] === $module && $v['product_id'] === $productId && bccomp($v['rate'], $rate, 4) === 0) {
                unset(self::$vouched[$i]);

                return $v['reason'];
            }
        }

        return null;
    }
}
