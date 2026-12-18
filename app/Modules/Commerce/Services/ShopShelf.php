<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\Money;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\ShelfLine;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\PriceListItem;
use DateTimeInterface;

/**
 * দোকানের তাক: কোন পণ্য এই দোকানে কত দামে, কতটা বিক্রয়যোগ্য, আর ক্রেতা দেখবে কিনা।
 *
 * ── ⛔ এক ইঞ্জিন (মালিক, ১৬ ডিসেম্বর ২০২৬) ──────────────────────────────
 * - দাম আসে দোকানের দামের তালিকা থেকে, বিক্রির দামের একই সারি থেকে (PriceListItem)।
 * - মজুদ আসে StockService থেকে। বিক্রয়যোগ্য মানে সেখানকার `available`: তাকে যা আছে, তা থেকে অন্য অর্ডারে
 *   ধরে রাখা মাল, আটকানো মাল আর মেয়াদ পেরোনো লট বাদ দিয়ে যা থাকে।
 * - দোকানের সব গুদামের মজুদ যোগ হয়।
 *
 * ── কখন লুকায় (NEXUS StorefrontPublishingService-এর নিয়ম) ──────────────
 * - দোকান চালু নয়, বা পণ্যটা দোকানে চালু নয়, বা প্রকাশের মেয়াদের বাইরে।
 * - পণ্য নিজে বন্ধ।
 * - দামের তালিকায় আজকের দাম নেই। ⛔ এখানে পণ্যের নিজের দামে নামা হয় না: ওয়েবে ভুল দাম গেলে ক্রেতা সেই দামেই অর্ডার করে।
 * - মজুদ শূন্য আর দোকানের নিয়ম "লুকাও"। নিয়ম "শেষ দেখাও" হলে পণ্যটা দেখায়, কিন্তু কেনা যায় না।
 *
 * ⓘ দামের তালিকায় শুধু পণ্যের নিজের এককের সারি ধরা হয়; কার্টনের দামের সারি অনলাইনে খাটে না।
 */
final class ShopShelf
{
    /** ⭐ গ্যাপ ৬৫ — আগাম অর্ডারে "কতটা কেনা যায়" (মজুদ নয়; সীমা অর্ডারপ্রতি/ক্রেতাপিছু নিয়মে) */
    public const ADVANCE_QTY = '100000';

    public function __construct(private readonly StockService $stock) {}

    /**
     * অনেক পণ্য একবারে — দাম একটা কোয়েরিতে, মজুদ গুদামপিছু একটা কোয়েরিতে।
     *
     * @param  iterable<Product>  $products
     * @return array<int, ShelfLine>
     */
    public function linesFor(Storefront $shop, iterable $products, ?DateTimeInterface $at = null, bool $trade = false, ?int $customerId = null): array
    {
        $at ??= now();
        $byId = [];

        foreach ($products as $product) {
            $byId[(int) $product->id] = $product;
        }

        // ⭐ গ্যাপ ১৩ — প্রতিষ্ঠানের নিজের ক্যাটালগ: "কেবল বাছা পণ্য" হলে বাকিগুলো তাকে নেই (অর্ডারেও নয়) ([[TradeCatalogs]])
        $catalog = $trade ? app(TradeCatalogs::class)->for($shop, $customerId) : null;

        if ($catalog !== null && $catalog->only_listed) {
            $byId = array_intersect_key($byId, array_flip(app(TradeCatalogs::class)->productIds($catalog)));
        }

        if ($byId === []) {
            return [];
        }

        // ⓘ ভ্যাটসহ দেখাতে প্রতিটা পণ্যের হার লাগে — একবারে টানা ([[shown()]])
        if ($shop->showsVatInside()) {
            (new \Illuminate\Database\Eloquent\Collection(array_values($byId)))->loadMissing('tax');
        }

        $placed = StorefrontProduct::query()
            ->where('storefront_id', $shop->id)
            ->whereIn('product_id', array_keys($byId))
            ->get()
            ->keyBy('product_id');

        $prices = $this->pricesFor($shop->price_list_id === null ? null : (int) $shop->price_list_id, $byId, $at);

        // ⭐ D5গ — প্রাতিষ্ঠানিক ক্রেতার পাইকারি দাম; তালিকায় না থাকা পণ্য দোকানের সাধারণ দামে ([[TradeBuyers]])
        if ($trade && $shop->trade_price_list_id !== null) {
            $prices = $this->pricesFor((int) $shop->trade_price_list_id, $byId, $at) + $prices;
        }

        // ⭐ গ্যাপ ১৩ — প্রতিষ্ঠানের নিজের দামের তালিকা সবার আগে; তাতে না থাকা পণ্য আগের দামে
        if ($catalog !== null && $catalog->price_list_id !== null) {
            $prices = $this->pricesFor((int) $catalog->price_list_id, $byId, $at) + $prices;
        }

        // ⭐ D5চ — সই হওয়া, সময়ের ভেতরের ফ্ল্যাশ সেল: তাকের দাম আর সেলের দামের কমটা; তাকের দাম না থাকলে সেলও নয়
        $flash = FlashSales::liveLines($shop, array_keys($byId), $at);
        // ⭐ D6খ — সেলের আগের দাম (ফিডে price, সেলের দাম sale_price)
        $regular = $prices;

        foreach ($flash as $id => $line) {
            if (! isset($prices[$id]) || bccomp((string) $line->price, $prices[$id], 4) >= 0) {
                unset($flash[$id]);

                continue;
            }

            $prices[$id] = Money::round((string) $line->price, 4);
        }

        $sellable = $this->sellableFor($shop, array_keys($byId));
        $shopIsLive = $shop->status->value === 'live';

        $out = [];

        foreach ($byId as $id => $product) {
            $row = $placed->get($id);
            $price = $prices[$id] ?? null;
            $qty = $sellable[$id] ?? '0';

            $state = match (true) {
                ! $shopIsLive => ShelfState::SHOP_NOT_LIVE,
                ! $row instanceof StorefrontProduct || ! $row->published => ShelfState::NOT_PUBLISHED,
                ! $row->isInWindow($at) => ShelfState::OUT_OF_WINDOW,
                ! (bool) $product->is_active => ShelfState::PRODUCT_OFF,
                $price === null => ShelfState::NO_PRICE,
                // ⭐ গ্যাপ ৬৫ — প্রি-অর্ডার (আসার দিন না পেরোনো পর্যন্ত) আর শেষ হলে ব্যাক-অর্ডার; মজুদ ধরা হয় না
                $row->advance_mode === StorefrontProduct::PREORDER && ($row->available_on === null || $row->available_on->isFuture()) => ShelfState::PREORDER,
                bccomp($qty, '0', 4) <= 0 && $row->advance_mode === StorefrontProduct::BACKORDER => ShelfState::BACKORDER,
                bccomp($qty, '0', 4) <= 0 => $shop->show_sold_out ? ShelfState::SOLD_OUT : ShelfState::SOLD_OUT_HIDDEN,
                $shop->low_stock_below !== null && bccomp($qty, (string) $shop->low_stock_below, 4) < 0 => ShelfState::LOW,
                default => ShelfState::ON_SALE,
            };

            // ⓘ গ্যাপ ৬৫ — আগাম অর্ডারে মজুদের সীমা নেই (অর্ডারপ্রতি আর ক্রেতাপিছু সীমা তবু থাকে, [[OrderLimits]])
            if ($state->isAdvance()) {
                $qty = self::ADVANCE_QTY;
            }

            // ⓘ সেলের সীমা মজুদের চেয়ে কম হলে কেনা যায় ততটাই
            $left = isset($flash[$id]) ? $flash[$id]->left() : null;
            $qty = $left !== null && bccomp($left, $qty, 4) < 0 ? $left : $qty;

            $regularPrice = isset($flash[$id]) ? ($regular[$id] ?? null) : null;
            $out[$id] = new ShelfLine($id, $price, $qty, $state, $flash[$id] ?? null, $regularPrice,
                self::shown($shop, $product, $price), self::shown($shop, $product, $regularPrice),
                $state->isAdvance() ? $row?->available_on?->toDateString() : null);
        }

        return $out;
    }

    /**
     * ⭐ ক্রেতাকে দেখানো এক এককের দাম: দোকান ভ্যাটসহ দেখালে দর + পণ্যের নিজের হারের ভ্যাট, পয়সায় গোল ([[Storefront::showsVatInside()]])।
     * ⓘ পণ্যের হার "দামের ভেতরে" হলে, হার না থাকলে, বা দোকান ভ্যাট ছাড়া দেখালে — দরই।
     * ⛔ বিল এই দামেই মেলে: অর্ডারের সারিতে ভ্যাট = দেখানো × পরিমাণ − দর × পরিমাণ ([[lineTax()]])।
     */
    public static function shown(Storefront $shop, Product $product, ?string $rate): ?string
    {
        if ($rate === null || ! $shop->showsVatInside()) {
            return $rate;
        }

        $tax = $product->tax;

        if ($tax === null || (bool) $tax->is_inclusive || bccomp((string) $tax->rate, '0', 4) <= 0) {
            return $rate;
        }

        return Money::round(bcadd($rate, $tax->amountOn($rate), 4), 2);
    }

    /**
     * ⓘ অর্ডারের সারির ভ্যাট যাতে সারির মোট হুবহু দেখানো দাম × পরিমাণ হয়; দেখানো দাম = দর হলে null (ইঞ্জিন নিজের নিয়মে গোনে)।
     */
    public static function lineTax(?string $shown, string $rate, string $qty): ?string
    {
        if ($shown === null || bccomp($shown, $rate, 4) === 0) {
            return null;
        }

        return bcsub(bcmul($shown, $qty, 4), bcmul($rate, $qty, 4), 4);
    }

    public function lineFor(Storefront $shop, Product $product, ?DateTimeInterface $at = null): ShelfLine
    {
        return $this->linesFor($shop, [$product], $at)[(int) $product->id];
    }

    /**
     * আজকের দাম, দোকানের দামের তালিকা থেকে। একই পণ্যের কয়েকটা চালু সারি থাকলে নতুন `valid_from`, তারপর নতুন সারি
     * — বিক্রির দামের একই নিয়ম ([[SalesPrice]])।
     *
     * @param  array<int, Product>  $byId
     * @return array<int, string>
     */
    private function pricesFor(?int $listId, array $byId, DateTimeInterface $at): array
    {
        if ($listId === null) {
            return [];
        }

        $day = $at->format('Y-m-d');
        $out = [];

        $items = PriceListItem::query()
            ->where('price_list_id', $listId)
            ->whereIn('product_id', array_keys($byId))
            ->whereDate('valid_from', '<=', $day)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $day))
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->get();

        foreach ($items as $item) {
            $id = (int) $item->product_id;
            $unit = $item->unit_id;

            if (isset($out[$id]) || ($unit !== null && (int) $unit !== (int) $byId[$id]->unit_id)) {
                continue;
            }

            $out[$id] = Money::round((string) $item->price, 4);
        }

        return $out;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function sellableFor(Storefront $shop, array $ids): array
    {
        $out = [];
        $warehouseIds = $shop->warehouses()->pluck('warehouse_id')->all();

        foreach (Warehouse::query()->whereIn('id', $warehouseIds)->get() as $warehouse) {
            foreach ($this->stock->statesForAll($warehouse) as $productId => $state) {
                if (in_array($productId, $ids, true)) {
                    $out[$productId] = bcadd($out[$productId] ?? '0', $state['available'], 4);
                }
            }
        }

        return $out;
    }
}
