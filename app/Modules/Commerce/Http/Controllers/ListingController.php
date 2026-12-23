<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\ProductPages;
use App\Modules\Commerce\Services\ShopShelf;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * অনলাইন পণ্য — কোন পণ্য কোন দোকানে, কবে থেকে কবে; আর পণ্যের পাতা (নমুনার পর্দা ৪ ও ৫, মালিকের "ok", ১৬ ডিসেম্বর ২০২৬)।
 *
 * ⛔ পণ্য নিজে Inventory-র — এখানে নতুন পণ্য তৈরি হয় না, কেবল দোকানে তোলা/নামানো।
 * ⓘ "ক্রেতা কী দেখে" ঘরটা [[ShopShelf]] থেকে: দাম দোকানের তালিকা থেকে, মজুদ = গুদামের মাল − অন্য অর্ডারে ধরা।
 */
final class ListingController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly ShopShelf $shelf) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.listing.manage', except: ['index', 'editPage']),
        ];
    }

    public function index(Request $request): View
    {
        $shops = Storefront::query()->inViewedBranch()->orderBy('code')->get();
        $shop = $shops->firstWhere('id', (int) $request->query('shop')) ?? $shops->first();

        $listed = $shop ? StorefrontProduct::query()->where('storefront_id', $shop->id)->get()->keyBy('product_id') : collect();
        $only = $request->query('only');

        $filtered = Product::query()
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($query, $term) => $query->where(
                fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('name_en', 'like', "%{$term}%")
                    ->orWhere('name_bn', 'like', "%{$term}%")->orWhere('barcode', 'like', "%{$term}%")
            ))
            ->when($only === 'listed', fn ($q) => $q->whereIn('id', $listed->keys()))
            ->when($only === 'not_listed', fn ($q) => $q->whereNotIn('id', $listed->keys()))
            ->orderBy('code');
        $products = (clone $filtered)->paginate(PerPage::of())->withQueryString();

        return view('commerce::listing.index', [
            'menu' => $this->menu->forUser($request->user()),
            'shops' => $shops,
            'shop' => $shop,
            'products' => $products,
            'listed' => $listed,
            'lines' => $shop ? $this->shelf->linesFor($shop, $products->getCollection()) : [],
            'pages' => ProductPage::query()->whereIn('product_id', $products->getCollection()->pluck('id'))->pluck('slug', 'product_id'),
            'q' => $request->query('q'),
            'only' => $only,
            'grand' => $shop ? ['sellable' => $this->sellableTotal($shop, $filtered)] : [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = CompanyContext::id();
        $data = $request->validate([
            'storefront_id' => ['required', 'integer', Rule::exists('commerce_storefronts', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'product_id' => ['required', 'integer', Rule::exists('inv_products', 'id')->where('company_id', $company)->whereNull('deleted_at')],
        ]);

        // ⛔ হেডারের শাখার বাইরের দোকানে পণ্য তোলা নয় (abos-64-এর চোখে পড়া, E9)
        if (! Storefront::viewedIds()->whereKey($data['storefront_id'])->exists()) {
            throw ValidationException::withMessages(['storefront_id' => __('validation.exists', ['attribute' => 'storefront'])]);
        }

        StorefrontProduct::query()->firstOrCreate(
            ['storefront_id' => $data['storefront_id'], 'product_id' => $data['product_id']],
            ['published' => true, 'created_by' => $request->user()->id],
        );

        return back()->with('saved', __('commerce::listing.listed'));
    }

    public function update(Request $request, StorefrontProduct $listing): RedirectResponse
    {
        // ⛔ অন্য শাখার দোকানের পণ্য প্রকাশ/অপ্রকাশ নয় — অস্তিত্বও জানানো হয় না
        abort_unless(Storefront::viewedIds()->whereKey($listing->storefront_id)->exists(), 404);

        $data = $request->validate([
            'published' => ['sometimes', 'boolean'],
            'publish_from' => ['nullable', 'date'],
            'publish_to' => ['nullable', 'date', 'after:publish_from'],
        ]);

        $listing->fill([
            'published' => $request->boolean('published'),
            'publish_from' => $data['publish_from'] ?? null,
            'publish_to' => $data['publish_to'] ?? null,
        ])->save();

        return back()->with('saved', __('commerce::listing.saved'));
    }

    public function editPage(Request $request, Product $product): View
    {
        return view('commerce::listing.page', [
            'menu' => $this->menu->forUser($request->user()),
            'product' => $product,
            'page' => ProductPage::query()->firstOrNew(['product_id' => $product->id], [
                'slug' => Str::slug((string) $product->name_en) ?: Str::lower((string) $product->code),
                'title_en' => $product->name_en,
                'title_bn' => $product->name_bn,
            ]),
        ]);
    }

    public function updatePage(Request $request, Product $product): RedirectResponse
    {
        $company = CompanyContext::id();
        $page = ProductPage::query()->firstOrNew(['product_id' => $product->id]);

        $data = $request->validate([
            // ⓘ ঠিকানার শেষ অংশ — ছোট হাতের ইংরেজি, অঙ্ক আর হাইফেন; কোম্পানিতে একটাই
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('commerce_product_pages', 'slug')->where('company_id', $company)->ignore($page->id)],
            'title_en' => ['required', 'string', 'max:255'],
            'title_bn' => ['nullable', 'string', 'max:255'],
            'description_en' => ['nullable', 'string', 'max:20000'],
            'description_bn' => ['nullable', 'string', 'max:20000'],
            'seo_title' => ['nullable', 'string', 'max:70'],
            'seo_description' => ['nullable', 'string', 'max:160'],
            // ⭐ গ্যাপ ২৭ — কেবল YouTube/Vimeo-র লিংক, ফাইল নয় ([[ProductVideo]])
            'video_url' => ['nullable', 'string', 'max:300', function (string $attribute, mixed $value, \Closure $fail): void {
                if (\App\Modules\Commerce\Support\ProductVideo::embed((string) $value) === null) {
                    $fail(__('commerce::listing.video_bad'));
                }
            }],
        ]);

        if (! $page->exists) {
            $page->created_by = $request->user()->id;
        }

        $from = $page->exists ? (string) $page->getOriginal('slug') : '';
        $page->fill($data)->save();
        // ⭐ E1 — ঠিকানা বদলালে পুরনোটা নতুনটায় 301 (সার্চের ক্রম আর পুরনো লিংক বাঁচে)
        app(ProductPages::class)->moved($page, $from, (int) $request->user()->id);

        return redirect()->route('commerce.listing.page.edit', $product)->with('saved', __('commerce::listing.page_saved'));
    }

    /**
     * ⭐ fc22a — তালিকার সর্বমোট: গোটা ছাঁকা তালিকার বিক্রয়যোগ্য মজুদ (দোকানের তাক থেকে, [[ShopShelf]] — এক ইঞ্জিন)।
     * ⓘ দামের যোগ অর্থহীন, তাই কেবল মজুদের ঘরে; তাক SQL-এ নয়, তাই ৫০০ করে টুকরোয় পড়া।
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Product>  $filtered
     */
    private function sellableTotal(Storefront $shop, \Illuminate\Database\Eloquent\Builder $filtered): string
    {
        $sum = '0';

        (clone $filtered)->chunk(500, function ($chunk) use ($shop, &$sum): void {
            foreach ($this->shelf->linesFor($shop, $chunk) as $line) {
                $sum = bcadd($sum, (string) $line->sellable, 4);
            }
        });

        return $sum;
    }
}
