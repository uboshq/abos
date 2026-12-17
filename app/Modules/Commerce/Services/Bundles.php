<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\Bundle;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\ShelfState;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ E3 (1 Jan 2028) — কিট/বান্ডল (Shopify Bundles / BigCommerce "product kit"-এর মতো, ছাড় ছাড়া)।
 *
 * - [[shelf()]]: দোকানের চালু কিট, প্রতিটার দাম = উপাদানের তাকের দামের যোগফল; কেনা যায় কেবল সব উপাদান বিক্রিতে থাকলে।
 * - [[expand()]]: ক্রেতার কিটের সংখ্যা → উপাদানের লাইন (একই পণ্য এক লাইনে); অর্ডার, মজুদ, বিল আগের পথে।
 * ⛔ কিটের নিজের দাম বা ছাড় নেই — ছাড় কেবল প্রোমোশনের সই-করা অফারে (মালিকের নিয়ম)।
 */
final class Bundles
{
    public const MAX_KITS = 100;

    /**
     * @param  array<int, array{product: mixed, price: ?string, state: ShelfState}>  $onSale  product_id => তাকের লাইন
     * @return list<array{bundle: Bundle, price: string, buyable: bool}>
     */
    public function shelf(Storefront $shop, array $onSale): array
    {
        $out = [];

        foreach (Bundle::query()->with('items.product')->where('storefront_id', $shop->id)->where('is_active', true)->orderBy('sort')->orderBy('id')->get() as $bundle) {
            $price = '0';
            $buyable = $bundle->items->isNotEmpty();

            foreach ($bundle->items as $item) {
                $line = $onSale[(int) $item->product_id] ?? null;

                if ($line === null || $line['price'] === null) {
                    $buyable = false;

                    continue;
                }

                $buyable = $buyable && $line['state'] !== ShelfState::SOLD_OUT;
                $price = bcadd($price, bcmul((string) $line['price'], (string) $item->qty, 4), 4);
            }

            // ⓘ কোনো উপাদান দোকানে নেই — কিট দেখানোই হয় না (অর্ধেক দাম দেখানো বিভ্রান্তি)
            if ($bundle->items->every(fn ($i) => isset($onSale[(int) $i->product_id]))) {
                $out[] = ['bundle' => $bundle, 'price' => $price, 'buyable' => $buyable];
            }
        }

        return $out;
    }

    /**
     * @param  array<int|string, mixed>  $kits  bundle_id => সংখ্যা
     * @param  list<array{product_id: int, qty: string}>  $lines  আগের লাইন (পণ্য একা)
     * @return list<array{product_id: int, qty: string}>
     */
    public function expand(Storefront $shop, array $kits, array $lines): array
    {
        $want = [];

        foreach ($kits as $id => $n) {
            $n = (string) $n;

            if (preg_match('/^\d+$/', $n) === 1 && (int) $n > 0) {
                $want[(int) $id] = min((int) $n, self::MAX_KITS);
            }
        }

        if ($want === []) {
            return $lines;
        }

        $bundles = Bundle::query()->with('items')->where('storefront_id', $shop->id)->where('is_active', true)->whereIn('id', array_keys($want))->get();

        if ($bundles->count() !== count($want)) {
            throw ValidationException::withMessages(['kit' => __('commerce::bundle.refuse.unknown')]);
        }

        $merged = [];

        foreach ($lines as $l) {
            $merged[$l['product_id']] = bcadd($merged[$l['product_id']] ?? '0', (string) $l['qty'], 4);
        }

        foreach ($bundles as $bundle) {
            foreach ($bundle->items as $item) {
                $merged[(int) $item->product_id] = bcadd($merged[(int) $item->product_id] ?? '0', bcmul((string) $item->qty, (string) $want[$bundle->id], 4), 4);
            }
        }

        $out = [];

        foreach ($merged as $productId => $qty) {
            $out[] = ['product_id' => (int) $productId, 'qty' => $qty];
        }

        return $out;
    }
}
