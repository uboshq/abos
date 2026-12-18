<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\ContentPage;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\ShopShelf;
use App\Modules\Commerce\Support\ShelfLine;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ⭐ গ্যাপ ৬ — হেডলেস দোকান (Shopify Storefront API-র মতো): অ্যাপ বা অন্য ফ্রন্টএন্ডের জন্য শুধু-পড়ার JSON।
 *
 * ⓘ দোকান আর কোম্পানি ঠিকানা থেকে ([[OpensTheShopDoor]] — খোলা দোকান, চালু কোম্পানি, কমার্স চালু); চাবি দোকানের নিজের
 *    (`X-Storefront-Key` বা Bearer), sha256 মিলিয়ে; চাবি না থাকলে API বন্ধ (404), ভুল চাবিতে 401।
 * ⛔ দেখায় কেবল যা দোকানের তাকে অতিথি দেখেন: প্রকাশিত পণ্য, দোকানের দাম (ভ্যাটসহ দোকানে ভ্যাটসহ), অবস্থা — মজুদের সংখ্যা,
 *    পাইকারি দাম, খরচ, গ্রাহক বা অর্ডার কখনো নয়। লেখা কিছুই নয় (কেবল GET)।
 */
final class StorefrontApiController extends Controller
{
    public const PER_PAGE = 24;

    public const MAX_PER_PAGE = 50;

    /** ⓘ এক দোকানে কতগুলো পণ্য পর্যন্ত (দোকানের নিজের পাতার মতো) */
    public const MAX_ITEMS = 500;

    public function __construct(private readonly ShopShelf $shelf) {}

    public function shop(Request $request): JsonResponse
    {
        $shop = $this->open($request);

        return $this->json([
            'id' => $shop->public_id,
            'code' => $shop->code,
            'name' => $shop->name(),
            'name_en' => $shop->name_en,
            'name_bn' => $shop->name_bn,
            'currency' => $shop->currency,
            'locale' => $shop->default_locale,
            'prices_include_vat' => $shop->showsVatInside(),
            'url' => route('commerce.storefront.show', $shop->public_id),
            'pages' => ContentPage::query()->where('storefront_id', $shop->id)->where('is_published', true)->orderBy('sort')->orderBy('id')
                ->get(['slug', 'title_en', 'title_bn'])->map(fn (ContentPage $p) => ['slug' => $p->slug, 'title_en' => $p->title_en, 'title_bn' => $p->title_bn])->all(),
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $shop = $this->open($request);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ]);

        $items = $this->items($shop, $data['q'] ?? null);
        $per = (int) ($data['per_page'] ?? self::PER_PAGE);
        $page = (int) ($data['page'] ?? 1);

        return $this->json([
            'data' => array_slice($items, ($page - 1) * $per, $per),
            'meta' => ['page' => $page, 'per_page' => $per, 'total' => count($items), 'last_page' => max(1, (int) ceil(count($items) / $per))],
        ]);
    }

    public function product(Request $request, string $shop, string $slug): JsonResponse
    {
        $store = $this->open($request);
        $page = ProductPage::query()->where('slug', $slug)->first();
        $item = $page === null ? null : collect($this->items($store, null, (int) $page->product_id))->first();
        abort_if($item === null, 404);

        return $this->json(['data' => $item + [
            'description_en' => $page?->description_en,
            'description_bn' => $page?->description_bn,
        ]]);
    }

    public function page(Request $request, string $shop, string $slug): JsonResponse
    {
        $store = $this->open($request);
        $row = ContentPage::query()->where('storefront_id', $store->id)->where('slug', $slug)->where('is_published', true)->first();
        abort_if($row === null, 404);

        return $this->json(['data' => [
            'slug' => $row->slug,
            'title_en' => $row->title_en,
            'title_bn' => $row->title_bn,
            // ⓘ লেখা Markdown থেকে নিরাপদ HTML ([[ContentPage::html()]] — HTML কাটা, অনিরাপদ লিংক নয়)
            'html_en' => $row->html('en'),
            'html_bn' => filled($row->body_bn) ? $row->html('bn') : null,
            'products' => array_values(array_filter($this->items($store, null, null, array_map('intval', (array) ($row->products ?? []))))),
        ]]);
    }

    /**
     * @param  list<int>|null  $only
     * @return list<array<string, mixed>>
     */
    private function items(Storefront $shop, ?string $q, ?int $one = null, ?array $only = null): array
    {
        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)
            ->when($one !== null, fn ($w) => $w->where('product_id', $one))
            ->when($only !== null, fn ($w) => $w->whereIn('product_id', $only))
            ->pluck('product_id');
        $products = Product::query()->whereIn('id', $ids)->where('is_active', true)
            ->when(filled($q), fn ($w) => $w->where(fn ($x) => $x->where('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')->orWhere('code', $q)))
            ->orderBy('name_en')->limit(self::MAX_ITEMS)->get();
        // ⛔ অতিথির দাম — পাইকারি নয় ($trade = false)
        $lines = $this->shelf->linesFor($shop, $products->all(), null, false);
        $slugs = ProductPage::query()->whereIn('product_id', $products->pluck('id'))->pluck('slug', 'product_id');
        $out = [];

        foreach ($products as $product) {
            $line = $lines[$product->id] ?? null;

            if (! $line instanceof ShelfLine || $line->price === null || ! $line->state->buyerSees()) {
                continue;
            }

            $slug = $slugs[$product->id] ?? null;
            $out[] = [
                'code' => (string) $product->code,
                'name_en' => $product->name_en,
                'name_bn' => $product->name_bn,
                'slug' => $slug,
                'url' => $slug !== null
                    ? route('commerce.storefront.product', [$shop->public_id, $slug])
                    : route('commerce.storefront.show', $shop->public_id).'#p-'.$product->id,
                'image' => $product->primary_image_id !== null ? route('commerce.storefront.image', [$shop->public_id, $product->id]) : null,
                'price' => $line->shownPrice(),
                // ⓘ ফ্ল্যাশ সেলে আগের দাম (দোকানে যেমন কাটা দাম)
                'compare_at' => $line->flash !== null ? ($line->regularShown ?? $line->regular) : null,
                'currency' => $shop->currency,
                'available' => in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW], true),
                'state' => $line->state->value,
                'group' => $product->variant_of_id !== null ? 'G'.$product->variant_of_id : null,
            ];
        }

        return $out;
    }

    /** ⛔ চাবি: দোকানে না থাকলে API বন্ধ (404); থাকলে sha256 মিলতে হবে (401) */
    private function open(Request $request): Storefront
    {
        /** @var Storefront $shop */
        $shop = $request->attributes->get('commerce_shop');
        abort_if($shop->api_key_hash === null, 404);

        $key = (string) ($request->header('X-Storefront-Key') ?? $request->bearerToken() ?? '');
        abort_unless($key !== '' && hash_equals((string) $shop->api_key_hash, hash('sha256', $key)), 401);

        return $shop;
    }

    /** @param array<string, mixed> $body */
    private function json(array $body): JsonResponse
    {
        return response()->json($body, 200, ['Cache-Control' => 'private, max-age=60', 'X-Robots-Tag' => 'noindex'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
