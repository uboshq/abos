<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\SpreadsheetCell;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Carbon;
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
        return Cache::remember('commerce:feed:'.CompanyContext::id().':'.$shop->id.':'.(int) $shop->feed_in_stock_only, 3600, fn () => $this->build($shop));
    }

    public function build(Storefront $shop): string
    {
        $w = new XMLWriter;
        $w->openMemory();
        $w->startDocument('1.0', 'UTF-8');
        $w->startElement('rss');
        $w->writeAttribute('version', '2.0');
        $w->writeAttribute('xmlns:g', 'http://base.google.com/ns/1.0');
        $w->startElement('channel');
        $w->writeElement('title', $shop->name());
        $w->writeElement('link', route('commerce.storefront.show', $shop->public_id));
        $w->writeElement('description', $shop->name());

        foreach ($this->rows($shop) as $row) {
            $w->startElement('item');
            foreach ($row as $key => $value) {
                if ($value !== null && $value !== '') {
                    $w->writeElement('g:'.$key, $value);
                }
            }
            $w->endElement();
        }

        $w->endElement();
        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }

    /**
     * ⭐ গ্যাপ ৬৭ — একই সারি CSV-তে (Facebook Commerce Manager / Google-এর "ফাইল" ফিড); কলাম ঠিক XML-এর নামে।
     * ⛔ ঘরের শুরুতে = + - @ থাকলে আগে ' — স্প্রেডশিটে খুললে সূত্র হয়ে চলে না (CSV injection)।
     */
    public function csv(Storefront $shop): string
    {
        return Cache::remember('commerce:feed-csv:'.CompanyContext::id().':'.$shop->id.':'.(int) $shop->feed_in_stock_only, 3600, function () use ($shop): string {
            $out = fopen('php://temp', 'r+');
            fputcsv($out, self::COLUMNS, ',', '"', '');
            foreach ($this->rows($shop) as $row) {
                fputcsv($out, array_map(fn (string $c) => SpreadsheetCell::text($c),
                    array_map(fn (string $k) => (string) ($row[$k] ?? ''), self::COLUMNS)), ',', '"', '');
            }
            rewind($out);
            $csv = (string) stream_get_contents($out);
            fclose($out);

            return $csv;
        });
    }

    public const COLUMNS = ['id', 'title', 'description', 'link', 'image_link', 'availability', 'availability_date', 'condition', 'price', 'sale_price',
        'sale_price_effective_date', 'brand', 'gtin', 'mpn', 'identifier_exists', 'item_group_id'];

    /**
     * ⓘ ফিডের সারি — ক্রেতা যা দেখেন কেবল তাই ([[ShopShelf]])।
     * ⭐ গ্যাপ ৬৭ — দোকানে "কেবল মজুদে আছে" চালু হলে শেষ হওয়া, আগাম আর পরে-আসা মাল বাদ; নইলে out_of_stock / preorder / backorder।
     *
     * @return list<array<string, string|null>>
     */
    public function rows(Storefront $shop): array
    {
        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->limit(self::MAX_ITEMS)->pluck('product_id');
        $products = Product::query()->with('brandRow')->whereIn('id', $ids)->where('is_active', true)->orderBy('id')->get();
        $lines = $this->shelf->linesFor($shop, $products->all());
        $pages = ProductPage::query()->whereIn('product_id', $ids)->get()->keyBy('product_id');
        $bn = $shop->default_locale === 'bn';
        $onlyInStock = (bool) $shop->feed_in_stock_only;
        $rows = [];

        foreach ($products as $product) {
            $line = $lines[$product->id] ?? null;
            $inStock = $line !== null && in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW], true);
            $listed = [ShelfState::ON_SALE, ShelfState::LOW, ShelfState::SOLD_OUT, ShelfState::SOLD_OUT_HIDDEN, ShelfState::PREORDER, ShelfState::BACKORDER];

            if ($line === null || $line->price === null || ! in_array($line->state, $listed, true) || ($onlyInStock && ! $inStock)) {
                continue;
            }

            $page = $pages->get($product->id);
            $title = $this->pick($bn, $page?->title_bn, $page?->title_en) ?? $this->pick($bn, $product->name_bn, $product->name_en) ?? $product->code;
            $about = $this->pick($bn, $page?->description_bn, $page?->description_en) ?? $page?->seo_description ?? $title;
            $brand = $product->brandRow?->name_en ?? (filled($product->brand) ? (string) $product->brand : null);
            $gtin = preg_match('/^(\d{8}|\d{12}|\d{13}|\d{14})$/', (string) $product->barcode) === 1 ? (string) $product->barcode : null;
            $flash = $line->flash !== null && $line->flash->sale !== null && $line->regular !== null;

            $rows[] = [
                'id' => (string) $product->code,
                'title' => Str::limit(strip_tags($title), 150, ''),
                'description' => Str::limit(strip_tags($about), 5000, ''),
                'link' => route('commerce.storefront.show', $shop->public_id).'#p-'.$product->id,
                'image_link' => $product->primary_image_id !== null ? route('commerce.storefront.image', [$shop->public_id, $product->id]) : null,
                'availability' => match (true) {
                    $inStock => 'in_stock',
                    $line->state === ShelfState::PREORDER => 'preorder',
                    $line->state === ShelfState::BACKORDER => 'backorder',
                    default => 'out_of_stock',
                },
                'availability_date' => $line->state->isAdvance() && $line->availableOn !== null ? Carbon::parse($line->availableOn)->startOfDay()->toIso8601String() : null,
                'condition' => 'new',
                // ⓘ ফ্ল্যাশ সেলে: আসল দাম price, ছাড়ের দাম sale_price আর তার সময়
                'price' => $this->money($flash ? ($line->regularShown ?? $line->regular) : $line->shownPrice(), $shop->currency),
                'sale_price' => $flash ? $this->money($line->shownPrice(), $shop->currency) : null,
                'sale_price_effective_date' => $flash ? $line->flash->sale->starts_at?->toIso8601String().'/'.$line->flash->sale->ends_at?->toIso8601String() : null,
                'brand' => $brand,
                'gtin' => $gtin,
                'mpn' => $brand === null && $gtin === null ? null : (string) $product->code,
                'identifier_exists' => $brand === null && $gtin === null ? 'no' : null,
                'item_group_id' => $product->variant_of_id !== null ? 'G'.$product->variant_of_id : null,
            ];
        }

        return $rows;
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
