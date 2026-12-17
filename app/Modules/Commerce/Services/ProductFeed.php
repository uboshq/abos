<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use XMLWriter;

/**
 * ⭐ D6খ (27 Dec 2026) — দোকানের পণ্যের ফিড, Google Merchant Center-এর RSS 2.0 + g: ছাঁচে
 *    (একই ফাইল Facebook/Instagram Commerce Manager আর TikTok Shop ক্যাটালগও "Google ফিড" হিসেবে নেয়)।
 *
 * ⛔ এক ইঞ্জিন: দাম, ফ্ল্যাশ সেল আর মজুদের অবস্থা দোকানের তাক থেকে ([[ShopShelf]]) — ক্রেতা যা দেখেন ফিডে ঠিক তাই;
 *    দাম নেই এমন পণ্য বাদ; প্রকাশিত না হলে বাদ; মজুদ নেই = out_of_stock (লুকানো নয় — Google নিজে দেখায় না)।
 * ⓘ ছবি দোকানের নিজের পাবলিক পথে ([[ProductFeedController::image()]]); ছবি না থাকলে Google সেই পণ্য নেয় না — কর্মী দেখবেন।
 * ⓘ এক ঘণ্টা মনে রাখা — Google দিনে কয়েকবার আনে, প্রতিবার গোনা নয়।
 */
final class ProductFeed
{
    public const MAX_ITEMS = 5000;

    public function __construct(private readonly ShopShelf $shelf) {}

    public function xml(Storefront $shop): string
    {
        return Cache::remember('commerce:feed:'.CompanyContext::id().':'.$shop->id, 3600, fn () => $this->build($shop));
    }

    public function build(Storefront $shop): string
    {
        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->limit(self::MAX_ITEMS)->pluck('product_id');
        $products = Product::query()->with('brandRow')->whereIn('id', $ids)->where('is_active', true)->orderBy('id')->get();
        $lines = $this->shelf->linesFor($shop, $products->all());
        $pages = ProductPage::query()->whereIn('product_id', $ids)->get()->keyBy('product_id');
        $bn = $shop->default_locale === 'bn';

        $w = new XMLWriter();
        $w->openMemory();
        $w->startDocument('1.0', 'UTF-8');
        $w->startElement('rss');
        $w->writeAttribute('version', '2.0');
        $w->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $w->startElement('channel');
        $w->writeElement('title', $shop->name());
        $w->writeElement('link', route('commerce.storefront.show', $shop->public_id));
        $w->writeElement('description', $shop->name());

        foreach ($products as $product) {
            $line = $lines[$product->id] ?? null;

            // ⓘ ক্রেতা যা দেখতে পান কেবল তাই — মজুদ নেই তো out_of_stock, অন্য সব কারণে বাদ
            if ($line === null || $line->price === null
                || ! in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW, ShelfState::SOLD_OUT, ShelfState::SOLD_OUT_HIDDEN], true)) {
                continue;
            }

            $page = $pages->get($product->id);
            $title = $this->pick($bn, $page?->title_bn, $page?->title_en) ?? $this->pick($bn, $product->name_bn, $product->name_en) ?? $product->code;
            $about = $this->pick($bn, $page?->description_bn, $page?->description_en) ?? $page?->seo_description ?? $title;
            $brand = $product->brandRow?->name_en ?? (filled($product->brand) ? (string) $product->brand : null);
            $gtin = preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', (string) $product->barcode) === 1 ? (string) $product->barcode : null;
            $inStock = in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW], true);

            $w->startElement('item');
            $w->writeElement('g:id', (string) $product->code);
            $w->writeElement('g:title', Str::limit(strip_tags($title), 150, ''));
            $w->writeElement('g:description', Str::limit(strip_tags($about), 5000, ''));
            $w->writeElement('g:link', route('commerce.storefront.show', $shop->public_id).'#p-'.$product->id);

            if ($product->primary_image_id !== null) {
                $w->writeElement('g:image_link', route('commerce.storefront.image', [$shop->public_id, $product->id]));
            }

            $w->writeElement('g:availability', $inStock ? 'in_stock' : 'out_of_stock');
            $w->writeElement('g:condition', 'new');

            // ⓘ ফ্ল্যাশ সেলে: আসল দাম price, ছাড়ের দাম sale_price আর তার সময়
            if ($line->flash !== null && $line->flash->sale !== null && $line->regular !== null) {
                $w->writeElement('g:price', $this->money($line->regularShown ?? $line->regular, $shop->currency));
                $w->writeElement('g:sale_price', $this->money($line->shownPrice(), $shop->currency));
                $w->writeElement('g:sale_price_effective_date', $line->flash->sale->starts_at?->toIso8601String().'/'.$line->flash->sale->ends_at?->toIso8601String());
            } else {
                $w->writeElement('g:price', $this->money($line->shownPrice(), $shop->currency));
            }

            if ($brand !== null) {
                $w->writeElement('g:brand', $brand);
            }

            if ($gtin !== null) {
                $w->writeElement('g:gtin', $gtin);
            }

            if ($brand === null && $gtin === null) {
                $w->writeElement('g:identifier_exists', 'no');
            } else {
                $w->writeElement('g:mpn', (string) $product->code);
            }

            if ($product->variant_of_id !== null) {
                $w->writeElement('g:item_group_id', 'G'.$product->variant_of_id);
            }

            $w->endElement();
        }

        $w->endElement();
        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }

    private function pick(bool $bn, ?string $bangla, ?string $english): ?string
    {
        $value = $bn && filled($bangla) ? $bangla : (filled($english) ? $english : $bangla);

        return filled($value) ? (string) $value : null;
    }

    private function money(string $amount, string $currency): string
    {
        return Money::round($amount, 2).' '.$currency;
    }
}
