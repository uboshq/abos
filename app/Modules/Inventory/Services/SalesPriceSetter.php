<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Engines\Audit\AuditEngine;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ পণ্যের বিক্রয় দাম বসানোর একটাই দরজা — কোঅর্ডিনেটরের শর্ত (ঘ), 12 Dec 2026 (রিটেইল ক্রয় কাউন্টার)।
 *
 * ⓘ আগে তিন জায়গা নিজে নিজে `sale_price` লিখত — ক্রয় বিল পাকা, সরাসরি ক্রয়, মাল গ্রহণ — আর কোথাও অডিটে "আগের → নতুন" থাকত না।
 * এখন তিনটাই, আর পরে একসাথে দাম বদলও, এখানে আসে:
 * - দাম সত্যিই বদলালে অডিটে `price_changed` — আগের আর নতুন দাম, আর কোন কাগজে (শর্ত গ)।
 * - ডাকা হয় কাগজ পাকা হওয়ার লেনদেনের ভেতরে (শর্ত খ) — খসড়া কখনো দাম ছোঁয় না।
 */
final class SalesPriceSetter
{
    public function __construct(private readonly AuditEngine $audit) {}

    /**
     * @param  array<string, mixed>  $policy  দামের নীতি (`pricing_anchor`, `pricing_pct`) — বলা থাকলে
     * @param  Model|null  $line  কাগজের সারি — দাম বদলালে তার `prior_sale_price`-এ আগের দাম (বিলের কাগজে "আগের → নতুন", শর্ত ক)
     * @return bool দাম বদলাল কি না
     */
    public function apply(Product $product, string $newPrice, array $policy, string $paperNo, ?Model $line = null): bool
    {
        $old = (string) ($product->sale_price ?? '0');
        $changed = bccomp($old, $newPrice, 4) !== 0;

        $product->forceFill(['sale_price' => $newPrice] + $policy)->save();

        if ($changed) {
            $line?->forceFill(['prior_sale_price' => $old])->saveQuietly();

            $this->audit->recordAction($product, 'price_changed', __('inventory::message.price_changed', [
                'old' => self::plain($old), 'new' => self::plain($newPrice), 'paper' => $paperNo,
            ]));
        }

        return $changed;
    }

    /**
     * ⭐ The wholesale price's twin of [[apply()]] (owner, 20 Dec 2026): the same door, the same audit ("old → new, which paper").
     *   Called inside the paper's posting transaction, only when the line names a wholesale price - blank never clears the product's.
     *
     * @return bool whether the price changed
     */
    public function applyWholesale(Product $product, string $newPrice, string $paperNo): bool
    {
        $old = $product->wholesale_price === null ? null : (string) $product->wholesale_price;
        $changed = $old === null || bccomp($old, $newPrice, 4) !== 0;
        if (! $changed) {
            return false;
        }

        $product->forceFill(['wholesale_price' => $newPrice])->save();
        $this->audit->recordAction($product, 'price_changed', __('inventory::message.wholesale_price_changed', [
            'old' => $old === null ? '-' : self::plain($old), 'new' => self::plain($newPrice), 'paper' => $paperNo,
        ]));

        return true;
    }

    private static function plain(string $n): string
    {
        return str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n;
    }
}
