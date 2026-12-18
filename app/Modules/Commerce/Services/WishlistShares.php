<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\WishlistItem;
use App\Modules\Commerce\Models\WishlistShare;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Str;

/**
 * ⭐ E5 (2 Jan 2028) — পছন্দের তালিকা শেয়ার (Magento "Share Wishlist"): পড়ার-লিংক, ৪০ অক্ষরের টোকেন।
 *
 * - [[make()]]: না থাকলে বানায়; `$fresh` হলে নতুন টোকেন — পুরনো লিংক তখনই মরে। [[stop()]]: সারি মোছে, লিংক 404।
 * - [[page()]]: কেবল পণ্যের নাম, দাম আর অবস্থা — তাক যা দেখায় ([[ShopShelf]], এক ইঞ্জিন; খুচরো দাম, পাইকারি নয়)।
 * ⛔ ক্রেতার নাম, ফোন বা কিছুই পাতায় নেই; পাতা noindex। দোকানে আর না-দেখানো পণ্য বাদ।
 */
final class WishlistShares
{
    public function __construct(private readonly ShopShelf $shelf) {}

    public function of(Storefront $shop, Customer $buyer): ?WishlistShare
    {
        return WishlistShare::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->first();
    }

    public function make(Storefront $shop, Customer $buyer, bool $fresh): WishlistShare
    {
        $share = $this->of($shop, $buyer);

        if ($share === null) {
            return WishlistShare::query()->create(['company_id' => CompanyContext::id(), 'storefront_id' => $shop->id,
                'customer_id' => $buyer->id, 'token' => Str::random(40)]);
        }

        if ($fresh) {
            $share->forceFill(['token' => Str::random(40)])->save();
        }

        return $share;
    }

    public function stop(Storefront $shop, Customer $buyer): void
    {
        WishlistShare::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->delete();
    }

    /**
     * ⓘ টোকেনের তালিকা, এই দোকানের; অচেনা বা বন্ধ লিংক = null
     *
     * @return list<array{product: Product, price: ?string, state: \App\Modules\Commerce\Support\ShelfState}>|null
     */
    public function page(Storefront $shop, string $token): ?array
    {
        $share = WishlistShare::query()->where('storefront_id', $shop->id)->where('token', $token)->first();

        if ($share === null) {
            return null;
        }

        $ids = WishlistItem::query()->where('storefront_id', $shop->id)->where('customer_id', $share->customer_id)->latest('id')
            ->limit(Wishlists::MAX_ITEMS)->pluck('product_id');
        $products = Product::query()->whereIn('id', $ids)->get()->keyBy('id');
        $lines = $this->shelf->linesFor($shop, $products->all());
        $out = [];

        foreach ($ids as $id) {
            $line = $lines[(int) $id] ?? null;
            $product = $products->get((int) $id);

            if ($line === null || $product === null || ! $line->state->buyerSees()) {
                continue;
            }

            $out[] = ['product' => $product, 'price' => $line->shownPrice(), 'state' => $line->state];
        }

        return $out;
    }
}
