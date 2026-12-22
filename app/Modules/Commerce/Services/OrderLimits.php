<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\Money;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\DB;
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
    public const MAX_PER_DAY = 100000;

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
     * ⭐ গ্যাপ ৪৫ — ক্রেতাপিছু মোট সীমা: এই দোকানে এই ক্রেতার আগের (বাতিল নয়) অর্ডার + এই অর্ডার।
     * ⛔ ডাকতে হবে অর্ডার বসার লেনদেনের ভেতরে, অর্ডার লেখার আগে: সীমার পণ্যের সারিতে তালা, তাই একই ক্রেতার
     *    একসাথে দুই অর্ডার দুটোই পার পায় না; আগের অর্ডার গোনা হয় তালা দিয়ে পড়ে (সবশেষ লেখা দেখে)।
     * ⓘ কেবল দোকানের চেকআউটে ([[OnlineOrders::place()]]-এর `checkout`) — কর্মীর হাতের অর্ডার আর নিয়মিত অর্ডারের পরের দফা আগেই মেনে নেওয়া।
     * ⓘ রিভিউ (abos-64) — নিট পরিমাণ: অর্ডারের পরিমাণ − ফেরানো সারি (rejected_qty) − মেনে নেওয়া/পাওয়া ফেরত।
     * ⚠ সীমাবদ্ধতা (জেনে রাখা): মাপ গ্রাহক ধরে (customer_id; একই ফোন = একই গ্রাহক, শাখাপিছু আলাদা গ্রাহক — মালিকের নিয়ম)।
     *    নতুন ফোন নম্বরে অতিথি হয়ে কেউ সীমা পেরোতে পারেন — Shopify/Magento-র মতোই; কড়া চাইলে দোকান "কেবল নিজের ক্রেতা" চালু করে।
     *
     * @param  array<int|string, int|string|float>  $lines  পণ্য => পরিমাণ (কিটের উপাদান যোগ করা)
     *
     * @throws ValidationException চাবি `qty.{product_id}`
     */
    public function perBuyer(Storefront $shop, int $customerId, array $lines): void
    {
        $ids = array_map('intval', array_keys($lines));

        if ($ids === []) {
            return;
        }

        $caps = StorefrontProduct::query()->where('storefront_id', $shop->id)->whereIn('product_id', $ids)->whereNotNull('max_per_buyer')
            ->orderBy('id')->lockForUpdate()->get(['id', 'product_id', 'max_per_buyer'])->keyBy('product_id');

        if ($caps->isEmpty()) {
            return;
        }

        $had = DB::table('commerce_orders as o')->join('sal_orders as so', 'so.id', '=', 'o.sales_order_id')
            ->join('sal_order_lines as l', 'l.sales_order_id', '=', 'so.id')->whereNull('so.deleted_at')
            ->where('o.company_id', $shop->company_id)->where('o.storefront_id', $shop->id)->where('o.customer_id', $customerId)
            ->where('o.status', '!=', OnlineOrderStatus::CANCELLED->value)->whereIn('l.product_id', $caps->keys()->all())
            ->groupBy('l.product_id')->sharedLock()->selectRaw('l.product_id, COALESCE(SUM(l.ordered_qty - COALESCE(l.rejected_qty, 0)), 0) as q')->pluck('q', 'product_id')->all();

        // ⓘ মেনে নেওয়া বা হাতে পাওয়া ফেরত বাদ (চাওয়া বা না-করা ফেরত নয়)
        $returns = \App\Modules\Commerce\Models\OnlineReturn::query()
            ->whereIn('status', [\App\Modules\Commerce\Models\OnlineReturn::APPROVED, \App\Modules\Commerce\Models\OnlineReturn::RECEIVED])
            ->whereIn('online_order_id', \App\Modules\Commerce\Models\OnlineOrder::query()->select('id')->where('storefront_id', $shop->id)
                ->where('customer_id', $customerId)->where('status', '!=', OnlineOrderStatus::CANCELLED->value))
            ->sharedLock()->get(['lines']);

        foreach ($returns as $return) {
            foreach ((array) $return->lines as $l) {
                $pid = (int) ($l['product_id'] ?? 0);
                if (isset($had[$pid])) {
                    $had[$pid] = bcsub((string) $had[$pid], (string) ($l['qty'] ?? '0'), 4);
                }
            }
        }

        $names = Product::query()->whereIn('id', $caps->keys())->get()->mapWithKeys(fn (Product $p) => [(int) $p->id => $p->name()]);
        $errors = [];

        foreach ($caps as $productId => $row) {
            $before = (string) ($had[$productId] ?? '0');
            $before = bccomp($before, '0', 4) < 0 ? '0' : $before;
            $wanted = bcadd($before, (string) $lines[$productId], 4);

            if (bccomp($wanted, (string) $row->max_per_buyer, 4) > 0) {
                $left = bcsub((string) $row->max_per_buyer, $before, 4);
                $errors['qty.'.$productId] = __('commerce::limits.refuse.per_buyer', ['product' => $names[(int) $productId] ?? '#'.$productId,
                    'max' => self::show($row->max_per_buyer), 'left' => self::show(bccomp($left, '0', 4) > 0 ? $left : '0')]);
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * দোকানের পাতার জন্য: পণ্য => [min, max] (দেখানোর মতো লেখা, খালি = null); একই অনুরোধে একবারই পড়া।
     *
     * @return array<int, array{min: ?string, max: ?string, each: ?string}>
     */
    public static function of(Storefront $shop): array
    {
        $key = 'commerce_order_limits_'.$shop->id;
        $attributes = request()->attributes;

        if (! $attributes->has($key)) {
            $attributes->set($key, StorefrontProduct::query()->where('storefront_id', $shop->id)
                ->where(fn ($q) => $q->whereNotNull('min_qty')->orWhereNotNull('max_qty')->orWhereNotNull('max_per_buyer'))
                ->get(['product_id', 'min_qty', 'max_qty', 'max_per_buyer'])
                ->mapWithKeys(fn (StorefrontProduct $r) => [(int) $r->product_id => [
                    'min' => $r->min_qty === null ? null : self::show($r->min_qty),
                    'max' => $r->max_qty === null ? null : self::show($r->max_qty),
                    'each' => $r->max_per_buyer === null ? null : self::show($r->max_per_buyer),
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

    /**
     * ⭐ গ্যাপ ৫১ — দোকানে আজ সর্বোচ্চ অর্ডার ([[Storefront::$max_orders_per_day]]); কেবল দোকানের চেকআউটে।
     * ⛔ ডাকতে হবে অর্ডার লেখার লেনদেনের ভেতরে: দোকানের সারিতে তালা, তাই দুই ক্রেতা একসাথে শেষ জায়গাটা নিতে পারেন না।
     * ⓘ বাতিল অর্ডার গোনা হয় না (জায়গা ফেরে); কর্মীর হাতে লেখা অর্ডার সীমার বাইরে।
     *
     * @throws ValidationException চাবি `lines`
     */
    public function perDay(Storefront $shop): void
    {
        $cap = (int) ($shop->max_orders_per_day ?? 0);

        if ($cap <= 0) {
            return;
        }

        Storefront::acrossBranches()->whereKey($shop->id)->lockForUpdate()->first(['id']);

        $today = (int) DB::table('commerce_orders')->where('company_id', $shop->company_id)->where('storefront_id', $shop->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->where('status', '!=', OnlineOrderStatus::CANCELLED->value)
            ->count();

        if ($today >= $cap) {
            throw ValidationException::withMessages(['lines' => __('commerce::limits.refuse.per_day')]);
        }
    }
}
