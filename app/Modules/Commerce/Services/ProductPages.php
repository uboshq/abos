<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Modules\Commerce\Models\PageRedirect;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Inventory\Models\Product;

/**
 * ⭐ E1 (31 Dec 2026) — পণ্যের পাতার ঠিকানা, পুরনো ঠিকানার 301 আর sitemap.xml।
 *
 * - [[find()]]: slug → পাতা; না পেলে পুরনো ঠিকানার খাতা → এখনকার slug (301-এর জন্য)।
 * - [[moved()]]: ঠিকানা বদলালে পুরনোটা খাতায়; নতুনটা খাতায় থাকলে সেটা মোছে (নইলে নিজেকেই পাঠাত)।
 * - [[sitemap()]]: দোকানে প্রকাশিত, চালু পণ্যের যেগুলোর পাতা আছে।
 * ⛔ পণ্য, দাম বা মজুদ এখানে লেখা হয় না — শুধু ঠিকানা।
 */
final class ProductPages
{
    /** @return array{page: ?ProductPage, moved_to: ?string} */
    public function find(Storefront $shop, string $slug): array
    {
        $page = ProductPage::query()->where('slug', $slug)->first();

        if ($page !== null) {
            return ['page' => $this->onShop($shop, (int) $page->product_id) ? $page : null, 'moved_to' => null];
        }

        $old = PageRedirect::query()->where('from_slug', $slug)->first();
        $now = $old === null ? null : ProductPage::query()->where('product_id', $old->product_id)->value('slug');

        if ($old === null || ! is_string($now) || ! $this->onShop($shop, (int) $old->product_id)) {
            return ['page' => null, 'moved_to' => null];
        }

        $old->forceFill(['hits' => $old->hits + 1, 'last_hit_at' => now()])->save();

        return ['page' => null, 'moved_to' => $now];
    }

    public function moved(ProductPage $page, string $from, ?int $by): void
    {
        if ($from === '' || $from === $page->slug) {
            return;
        }

        PageRedirect::query()->where('from_slug', $page->slug)->delete();
        PageRedirect::query()->updateOrCreate(['from_slug' => $from], ['product_id' => $page->product_id, 'created_by' => $by]);
    }

    /** @return array<int, string> product_id => slug, এই দোকানে প্রকাশিত পণ্যের */
    public function slugsFor(Storefront $shop): array
    {
        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->pluck('product_id');

        return ProductPage::query()->whereIn('product_id', $ids)->pluck('slug', 'product_id')->map(fn ($s) => (string) $s)->all();
    }

    /** @return list<array{loc: string, lastmod: ?string}> */
    public function sitemap(Storefront $shop): array
    {
        $out = [['loc' => route('commerce.storefront.show', $shop->public_id), 'lastmod' => $shop->updated_at?->toDateString()]];
        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->pluck('product_id');
        $active = Product::query()->whereIn('id', $ids)->where('is_active', true)->pluck('id');

        foreach (ProductPage::query()->whereIn('product_id', $active)->orderBy('slug')->limit(5000)->get(['slug', 'updated_at']) as $page) {
            $out[] = ['loc' => route('commerce.storefront.product', [$shop->public_id, $page->slug]), 'lastmod' => $page->updated_at?->toDateString()];
        }

        // ⭐ দোকানের নিজের প্রকাশিত পাতা আর পিকআপের পাতা
        foreach (\App\Modules\Commerce\Models\ContentPage::query()->where('storefront_id', $shop->id)->where('is_published', true)->orderBy('slug')->limit(500)->get(['slug', 'updated_at']) as $page) {
            $out[] = ['loc' => route('commerce.storefront.page', [$shop->public_id, $page->slug]), 'lastmod' => $page->updated_at?->toDateString()];
        }

        $out[] = ['loc' => route('commerce.storefront.pickups', $shop->public_id), 'lastmod' => $shop->updated_at?->toDateString()];

        return $out;
    }

    private function onShop(Storefront $shop, int $product): bool
    {
        return StorefrontProduct::query()->where('storefront_id', $shop->id)->where('product_id', $product)->where('published', true)->exists()
            && Product::query()->whereKey($product)->where('is_active', true)->exists();
    }
}
