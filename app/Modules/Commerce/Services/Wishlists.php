<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\SmsOutbox;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Commerce\Support\ShelfLine;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ D5ঝ (26 Dec 2026) — পছন্দের তালিকা।
 *
 * - কেবল লগইন করা ক্রেতা ([[BuyerLogins]]), কেবল এই দোকানে প্রকাশিত পণ্য; একই পণ্য একবার (ইউনিক)।
 * - মজুদ ফেরার খবর: সকালের কাজ ([[runBackInStock()]]) তাক দেখে ([[ShopShelf]] — এক ইঞ্জিন)। আগের দেখায় ছিল না, এখন আছে → একবার SMS
 *   (কোম্পানির SMS সারি), CRM-এর সম্মতি "না" হলে নয়। ⓘ একটা ক্রেতাকে এক দিনে একটাই SMS, যত পণ্যই ফিরুক।
 */
final class Wishlists
{
    public const MAX_ITEMS = 100;

    /** ⭐ গ্যাপ ৪৭ — এর কম নামলে খবর নয় (পয়সার গোলের নড়াচড়ায় SMS নয়) */
    public const DROP_PERCENT = 1;

    public function __construct(
        private readonly ShopShelf $shelf,
        private readonly SmsOutboxService $sms,
        private readonly CustomerConsent $consent,
    ) {}

    /** ⓘ থাকলে সরায়, না থাকলে রাখে; ফেরত: এখন তালিকায় আছে কি না */
    public function toggle(Storefront $shop, Customer $buyer, int $productId): bool
    {
        $published = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('product_id', $productId)->where('published', true)->exists();

        return DB::transaction(function () use ($shop, $buyer, $productId, $published): bool {
            $row = WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->where('product_id', $productId)
                ->lockForUpdate()->first();

            if ($row !== null) {
                $row->delete();

                return false;
            }

            if (! $published) {
                throw ValidationException::withMessages(['wish' => __('commerce::wishlist.refuse.not_here')]);
            }

            if (WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->count() >= self::MAX_ITEMS) {
                throw ValidationException::withMessages(['wish' => __('commerce::wishlist.refuse.full', ['n' => self::MAX_ITEMS])]);
            }

            // ⓘ রিভিউ — নতুন পণ্যে ক্রেতার আগের "দাম কমলে জানান" সম্মতিই; দাম ক্রেতার নিজের (প্রতিষ্ঠান হলে পাইকারি)
            $ok = WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->whereNotNull('price_alert_ok')
                ->latest('id')->value('price_alert_ok');
            WishlistItem::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'customer_id' => $buyer->id,
                'product_id' => $productId, 'low_price' => $this->priceNow($shop, $productId, $buyer), 'price_alert_ok' => $ok === null ? null : (bool) $ok]);

            return true;
        });
    }

    /** @return list<int> */
    public function idsFor(Storefront $shop, ?Customer $buyer): array
    {
        if ($buyer === null) {
            return [];
        }

        return WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->pluck('product_id')->map(fn ($id) => (int) $id)->all();
    }

    /** ⓘ এই কোম্পানির সব দোকান; ফেরত: পাঠানো SMS */
    public function runBackInStock(): int
    {
        $sent = 0;

        foreach (Storefront::query()->get() as $shop) {
            $rows = WishlistItem::query()->where('storefront_id', $shop->id)->where('notify', true)->get();

            if ($rows->isEmpty()) {
                continue;
            }

            $products = Product::query()->whereIn('id', $rows->pluck('product_id')->unique())->get();
            $shelf = $this->shelf->linesFor($shop, $products->all());
            $back = [];

            foreach ($rows as $row) {
                $line = $shelf[$row->product_id] ?? null;
                $buyable = $line !== null && $line->price !== null && in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW], true);

                if (! $buyable) {
                    if (! $row->was_out) {
                        $row->forceFill(['was_out' => true])->save();
                    }

                    continue;
                }

                if ($row->was_out) {
                    // ⓘ আগে বসানো — দুবার চললেও একবারই
                    $won = WishlistItem::query()->whereKey($row->id)->where('was_out', true)->update(['was_out' => false, 'notified_at' => now()]);

                    if ($won === 1) {
                        $back[$row->customer_id][] = (string) ($products->firstWhere('id', $row->product_id)?->name_en ?? '');
                    }
                }
            }

            foreach ($back as $customerId => $names) {
                $customer = Customer::query()->find($customerId);

                if ($customer === null || ! (bool) $customer->is_active || blank($customer->phone) || $this->consent->allows((int) $customerId, 'sms') === false) {
                    continue;
                }

                $this->sms->queue((string) $customer->phone, __('commerce::wishlist.sms', [
                    'shop' => $shop->name(), 'items' => mb_substr(implode(', ', array_filter($names)), 0, 80),
                    'link' => route('commerce.storefront.show', $shop->public_id),
                ]), 'commerce_wishlist', (int) $customerId);
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * ⭐ গ্যাপ ৪৭ — পছন্দের পণ্যের দেখানো দাম এ পর্যন্ত দেখা সবচেয়ে কমের চেয়ে অন্তত [[DROP_PERCENT]]% নিচে নামলে ক্রেতাকে SMS।
     * ⓘ কেবল নতুন নিচু দামে (উঠে আবার নামলে আগের নিচুর নিচে না গেলে নয়) — বারবার খবর নয়; প্রথম দেখায় কেবল লেখা।
     * ⓘ ফ্ল্যাশ সেলের দাম নয় (সেলের আগের দাম ধরা) — সকালের SMS পৌঁছানোর আগে সেল শেষ হতে পারে।
     * ⛔ কেবল কেনা যায় এমন পণ্যে; একটা ক্রেতাকে এক চালনায় একটাই SMS; CRM-এর সম্মতি "না" হলে নয়; দুবার চললেও একবারই (শর্তসহ update)।
     *
     * @return int পাঠানো SMS
     */
    /** ⭐ রিভিউ — ক্রেতার আলাদা সম্মতি "দাম কমলে SMS" (নিজের অ্যাকাউন্ট থেকে; এই দোকানের সব পছন্দে) */
    public function setPriceAlerts(Storefront $shop, Customer $buyer, bool $ok): int
    {
        return WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->update(['price_alert_ok' => $ok]);
    }

    public function runPriceDrops(): int
    {
        $sent = 0;

        // ⛔ রিভিউ (abos-64) — বিপণন: দোকানের সুইচ চালু, ক্রেতার আলাদা সম্মতি true (খালি = নয়), CRM-এর "না" মানা, দিনে একবার
        foreach (Storefront::query()->where('price_drop_sms', true)->get() as $shop) {
            $texted = array_flip(array_map('intval', SmsOutbox::query()->where('source', 'commerce_price_drop')
                ->where('created_at', '>=', now()->startOfDay())->pluck('source_id')->all()));
            $rows = WishlistItem::query()->where('storefront_id', $shop->id)->where('price_alert_ok', true)->get()
                ->reject(fn (WishlistItem $r) => isset($texted[(int) $r->customer_id]));

            if ($rows->isEmpty()) {
                continue;
            }

            $products = Product::query()->whereIn('id', $rows->pluck('product_id')->unique())->get();
            $guest = $this->shelf->linesFor($shop, $products->all());
            $buyers = Customer::query()->whereIn('id', $rows->pluck('customer_id')->unique())->get()->keyBy('id');
            $tradeShelf = [];
            $fell = [];

            foreach ($rows as $row) {
                // ⓘ রিভিউ — প্রতিষ্ঠানের ক্রেতার নিজের (পাইকারি) দাম
                $buyer = $buyers[$row->customer_id] ?? null;
                $shelf = $guest;

                if ($buyer !== null && app(TradeBuyers::class)->isTrade($shop, $buyer)) {
                    $shelf = $tradeShelf[$buyer->id] ??= $this->shelf->linesFor($shop, $products->all(), null, true, (int) $buyer->id);
                }

                $line = $shelf[$row->product_id] ?? null;
                $now = $line === null ? null : self::basePrice($line);

                if ($now === null || ! in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW], true)) {
                    continue;
                }

                $low = $row->low_price === null ? null : (string) $row->low_price;

                if ($low === null) {
                    WishlistItem::query()->whereKey($row->id)->whereNull('low_price')->update(['low_price' => $now]);

                    continue;
                }

                $floor = bcdiv(bcmul($low, (string) (100 - self::DROP_PERCENT), 6), '100', 4);

                if (bccomp($now, $floor, 4) > 0) {
                    continue;
                }

                // ⓘ আগে বসানো — দুবার চললেও একবারই
                $won = WishlistItem::query()->whereKey($row->id)->where('low_price', $low)->update(['low_price' => $now, 'price_alerted_at' => now()]);

                if ($won === 1) {
                    $product = $products->firstWhere('id', $row->product_id);
                    // ⓘ রিভিউ — দোকানের ভাষায় নাম
                    $name = $shop->default_locale === 'bn' && filled($product?->name_bn) ? $product->name_bn : ($product?->name_en ?? '');
                    $fell[$row->customer_id][] = (string) $name.' '.$shop->currency.' '.Money::format($now, 2);
                }
            }

            foreach ($fell as $customerId => $items) {
                $customer = $buyers[$customerId] ?? null;

                if ($customer === null || ! (bool) $customer->is_active || blank($customer->phone) || $this->consent->allows((int) $customerId, 'sms') === false) {
                    continue;
                }

                $this->sms->queue((string) $customer->phone, __('commerce::wishlist.price_sms', [
                    'shop' => $shop->name(), 'items' => mb_substr(implode(', ', $items), 0, 90),
                    'link' => route('commerce.storefront.show', $shop->public_id),
                ], $shop->default_locale === 'bn' ? 'bn' : 'en'), 'commerce_price_drop', (int) $customerId);
                $sent++;
            }
        }

        return $sent;
    }

    /** ⓘ দোকানের তাকে এখনকার দেখানো দাম (ফ্ল্যাশ সেল বাদে); না থাকলে null */
    private function priceNow(Storefront $shop, int $productId, ?Customer $buyer = null): ?string
    {
        $product = Product::query()->find($productId);
        $trade = $buyer !== null && app(TradeBuyers::class)->isTrade($shop, $buyer);
        $line = $product === null ? null : ($this->shelf->linesFor($shop, [$product], null, $trade, $buyer?->id)[$productId] ?? null);

        return $line === null ? null : self::basePrice($line);
    }

    private static function basePrice(ShelfLine $line): ?string
    {
        return $line->flash !== null ? ($line->regularShown ?? $line->regular) : $line->shownPrice();
    }
}
