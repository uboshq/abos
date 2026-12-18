<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\Storefront;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Inventory\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ E9 (6 Jan 2028) — পণ্যপ্রতি অর্ডারে কম আর বেশির সীমা (Shopify "quantity rules" / Magento "min/max qty allowed in cart"-এর মতো)।
 *
 * - সীমা দোকানের পণ্যের সারিতে (`commerce_storefront_products.min_qty / max_qty`); খালি = সীমা নেই।
 * - যাচাই মিলিয়ে নেওয়া লাইনে: কিটের উপাদান আর একই পণ্যের কয়েক লাইন যোগ করে ([[check()]])।
 * - এক নিয়ম সব পথে: ওয়েবের চেকআউট (দ্রুত অর্ডারের লেখাসহ), নিয়মিত অর্ডারের পরের অর্ডার ([[Subscriptions::runOne()]])।
 */
final class OrderLimits
{
    /**
     * @param  iterable<array{product_id: int|string, qty: int|string|float}>  $lines
     *
     * @throws ValidationException কোনো লাইন সীমার বাইরে হলে, চাবি `qty.{product_id}`
     */
    public function check(Storefront $shop, iterable $lines): void
    {
        $sum = [];

        foreach ($lines as $line) {
            $id = (int) $line['product_id'];
            $sum[$id] = bcadd($sum[$id] ?? '0', (string) $line['qty'], 4);
        }

        $sum = array_filter($sum, fn (string $q) => bccomp($q, '0', 4) > 0);

        if ($sum === []) {
            return;
        }

        $limits = StorefrontProduct::query()->where('storefront_id', $shop->id)->whereIn('product_id', array_keys($sum))
            ->where(fn ($q) => $q->whereNotNull('min_qty')->orWhereNotNull('max_qty'))
            ->get(['product_id', 'min_qty', 'max_qty'])->keyBy('product_id');

        if ($limits->isEmpty()) {
            return;
        }

        $names = Product::query()->whereIn('id', $limits->keys())->get()->mapWithKeys(fn (Product $p) => [(int) $p->id => $p->name()]);
        $errors = [];

        foreach ($limits as $productId => $row) {
            $qty = $sum[(int) $productId];
            $name = $names[(int) $productId] ?? '#'.$productId;

            if ($row->min_qty !== null && bccomp($qty, (string) $row->min_qty, 4) < 0) {
                $errors['qty.'.$productId] = __('commerce::limits.refuse.min', ['product' => $name, 'min' => self::show($row->min_qty)]);
            } elseif ($row->max_qty !== null && bccomp($qty, (string) $row->max_qty, 4) > 0) {
                $errors['qty.'.$productId] = __('commerce::limits.refuse.max', ['product' => $name, 'max' => self::show($row->max_qty)]);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * দোকানের পাতার জন্য: পণ্য => [min, max] (দেখানোর মতো লেখা, খালি = null); একই অনুরোধে একবারই পড়া।
     *
     * @return array<int, array{min: ?string, max: ?string}>
     */
    public static function of(Storefront $shop): array
    {
        $key = 'commerce_order_limits_'.$shop->id;
        $attributes = request()->attributes;

        if (! $attributes->has($key)) {
            $attributes->set($key, StorefrontProduct::query()->where('storefront_id', $shop->id)
                ->where(fn ($q) => $q->whereNotNull('min_qty')->orWhereNotNull('max_qty'))
                ->get(['product_id', 'min_qty', 'max_qty'])
                ->mapWithKeys(fn (StorefrontProduct $r) => [(int) $r->product_id => [
                    'min' => $r->min_qty === null ? null : self::show($r->min_qty),
                    'max' => $r->max_qty === null ? null : self::show($r->max_qty),
                ]])->all());
        }

        return $attributes->get($key);
    }

    /** "2.5000" → "2.5", "3.0000" → "3" */
    public static function show(mixed $qty): string
    {
        $text = Money::round($qty, 4);

        return rtrim(rtrim($text, '0'), '.');
    }
}
