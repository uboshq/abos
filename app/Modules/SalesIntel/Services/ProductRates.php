<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use App\Modules\Inventory\Models\Product;
use App\Modules\SalesIntel\Models\ProductPrice;

/**
 * ⭐ এন্ট্রির সারির দর — সব দরজার একটাই নিয়ম (ওয়েব ফর্ম, API, ফোন, Excel আমদানি; সমন্বয়ক, ৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ প্রাইমারি (ডিস্ট্রিবিউটর কোম্পানি থেকে কেনে) = ডিস্ট্রিবিউটর দর (DP); বাকি সব (সেকেন্ডারি, ডেলিভারি, ফেরত — দোকানে যায়) =
 *   দোকানের দর (TP) — FMCG-র চলতি নিয়ম, আর এন্ট্রি-ফর্মের আগের নিয়মও (DP/TP);
 *   নমুনা v4-এর পর্দা ১৪-এর তিন দর ([[ProductPrices]]), এন্ট্রির তারিখে যে দর চালু।
 * ⓘ দর বসানো না থাকলে ইনভেন্টরির দর (প্রাইমারিতে কেনা দর, বাকিতে বেচা দর) — আগের মতোই, যাতে দর ছাড়া পণ্যে এন্ট্রি থেমে না যায়।
 * ⓘ এটা কেবল প্রস্তাব: এন্ট্রি দর নিজের সারিতে লিখে রাখে, তাই পরে দর বদলালে আগের এন্ট্রি বদলায় না।
 */
final class ProductRates
{
    public function __construct(private readonly ProductPrices $prices) {}

    /** একটা পণ্যের দর — `$on` (YYYY-MM-DD) না দিলে আজকের */
    public function for(string $kind, Product $product, ?string $on = null): string
    {
        return $this->forMany($kind, [$product], $on)[(int) $product->id];
    }

    /**
     * অনেক পণ্যের দর একবারে (ফর্মের পণ্য-তালিকা)।
     *
     * @param  iterable<Product>  $products
     * @return array<int, string> পণ্যের id → দর (চার দশমিক)
     */
    public function forMany(string $kind, iterable $products, ?string $on = null): array
    {
        $list = [];
        foreach ($products as $p) {
            $list[(int) $p->id] = $p;
        }
        $set = $this->prices->current(array_keys($list), $on);
        $key = $kind === 'primary' ? 'distributor_rate' : 'outlet_rate';

        $out = [];
        foreach ($list as $id => $p) {
            /** @var ProductPrice|null $price */
            $price = $set[$id] ?? null;
            $rate = $price?->{$key};
            $out[$id] = Money::of($rate ?? ($kind === 'primary' ? $p->purchase_price : $p->sale_price));
        }

        return $out;
    }
}
