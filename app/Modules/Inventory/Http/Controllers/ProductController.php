<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\Panel;
use App\Core\Services\CustomFieldService;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Services\SourceParties;
use App\Core\Support\Fuzzy;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Inventory\Http\Requests\ProductRequest;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductUnit;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\ProductImageService;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Inventory\Support\InternalBarcode;
use App\Modules\Inventory\Support\ProductListFilters;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\Country;
use App\Modules\MasterData\Models\DosageForm;
use App\Modules\MasterData\Models\Generic;
use App\Modules\MasterData\Models\HsCode;
use App\Modules\MasterData\Models\Importer;
use App\Modules\MasterData\Models\Manufacturer;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\Strength;
use App\Modules\MasterData\Models\SubCategory;
use App\Modules\MasterData\Models\Tax;
use App\Modules\MasterData\Models\Unit;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * পণ্যের স্ক্রিন।
 *
 * পণ্যের পাতায় মজুদের চারটা অবস্থা দেখানো হয়, আর নিচে সেই চলাচলগুলো
 * যেগুলো যোগ হয়ে সংখ্যাগুলো হয়েছে — নিয়ম ১। "৪৭ কেন" প্রশ্নের উত্তর
 * এক ক্লিক দূরে থাকা উচিত, দুই পাতা দূরে নয়।
 */
class ProductController extends Controller implements HasMiddleware
{
    use AuthorizesResource;
    use SortsLists;

    public function __construct(
        private readonly ProductService $products,
        private readonly StockService $stock,
        private readonly MenuBuilder $menu,
        private readonly SettingsService $settings,
        private readonly ProductImageService $images,
    ) {}

    public static function middleware(): array
    {
        return [
            ...static::resourcePermissions(Product::class, 'product'),
            new Middleware('can:delete,product', only: ['activate']),
        ];
    }

    public function index(Request $request): View
    {
        // ⭐ ছাঁকনি — ব্র্যান্ড, ক্যাটাগরি, সাব-ক্যাটাগরি, দাম, রং … ([[ProductListFilters]], মালিক, ২০ ডিসেম্বর ২০২৬)
        //   ⓘ "সক্রিয়/নিষ্ক্রিয়" না বাছলে আগের মতো কেবল সক্রিয় (পুরনো `inactive=1` = সব)
        $base = fn () => Product::query()->soldInViewedBranch()
            ->search($request->query('q'))
            ->when(! $request->filled('status') && ! $request->boolean('inactive'), fn ($q) => $q->active());
        $filters = ProductListFilters::set($base, (bool) $request->user()?->can('inventory.cost.view'));

        $query = $base()
            /*
             * ব্র্যান্ড ও শ্রেণি তালিকায় দেখানো হয়, তাই এখানেই আনা।
             *
             * ⚠️ নামগুলো `brandRow`/`categoryRow`, `brand`/`category` নয় —
             * পুরনো মুক্ত-লেখা ঘর দুইটা টেবিলে রয়ে গেছে আর সম্পর্কের নাম
             * এক হলে Eloquent ওগুলো ঢেকে দিত (মডেলে কারণটা লেখা)।
             *
             * এই লাইনটা না থাকলে ৬টা পণ্যে কিছুই বোঝা যেত না, কিন্তু
             * প্রতি সারিতে দুইটা করে বাড়তি query হত — ৫০ সারির পাতায়
             * ১০১টা। পাতাটা মরত কেবল আসল গ্রাহকের ডেটায় গিয়ে।
             */
            ->with(['unit', 'brandRow', 'categoryRow']);
        $filters->apply($query, $request);

        $sort = $this->applySort($query, $request, $this->sorts());

        $products = $query->paginate(PerPage::of())->withQueryString();

        // ⭐ খোঁজায় কিছু না মিললে বানান-ভুলের কাছাকাছি পণ্য — "আপনি কি এগুলো খুঁজছিলেন?" (মালিক, ২১ ডিসেম্বর ২০২৬; [[Fuzzy]])
        $nearMiss = [];
        $q = trim(PhoneInput::text($request, 'q', ''));
        if ($q !== '' && $products->total() === 0) {
            $names = Product::query()->soldInViewedBranch()->active()->limit(5000)->get(['id', 'code', 'name_en', 'name_bn'])
                ->mapWithKeys(fn (Product $p) => [(int) $p->id => trim($p->name_en.' '.$p->name_bn.' '.$p->code)]);
            $ids = Fuzzy::nearest($q, $names);
            $nearMiss = $ids === [] ? [] : Product::query()->whereIn('id', $ids)->get()
                ->sortBy(fn (Product $p) => array_search((int) $p->id, $ids, true))->values()->all();
        }

        return view('inventory::product.index', [
            'nearMiss' => $nearMiss,
            'menu' => $this->menu->forUser($request->user()),
            'products' => $products,
            'q' => $request->query('q'),
            'showInactive' => $request->boolean('inactive'),
            'filters' => Panel::of($filters, $base, $request),
            'sortOptions' => $this->sortLabels(),
            'sort' => $sort,
            'stock' => $this->stock,
        ]);
    }

    /** ⭐ বারকোড না থাকা পণ্যের জন্য দোকানের নিজের একটা বৈধ EAN-13 — ফর্মের "বারকোড বানান" বোতাম ([[InternalBarcode]]) */
    public function nextBarcode(InternalBarcode $barcodes): JsonResponse
    {
        return response()->json(['barcode' => $barcodes->next()]);
    }

    public function create(Request $request): View
    {
        return view('inventory::product.form', [
            'menu' => $this->menu->forUser($request->user()),
            // ⓘ দাম ফাঁকা, শূন্য লেখা নয় (মালিক, ১৯ ডিসেম্বর ২০২৬) — না লিখলে আগের মতোই শূন্য ধরা হয়
            'product' => new Product,
            ...$this->options(),
            ...$this->packOptions(new Product),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = $this->products->create($request->validated());

        // কোম্পানির নিজের যোগ করা ঘরগুলো — সেবার বাইরে, কারণ সেবা
        // ওগুলোর অস্তিত্বই জানে না
        app(CustomFieldService::class)->save($product, $request->input('custom', []));

        $this->saveImage($request, $product);

        return redirect()
            ->route('inventory.product.show', $product)
            ->with('saved', __('inventory::message.created'));
    }

    public function show(Request $request, Product $product): View
    {
        $movements = StockMovement::query()
            ->forProduct($product->id)
            ->with(['warehouse', 'reasonCode'])
            ->orderByDesc('trx_date')
            ->orderByDesc('id')
            ->paginate(PerPage::of())
            ->withQueryString();

        return view('inventory::product.show', [
            'menu' => $this->menu->forUser($request->user()),
            'product' => $product->load(['unit', 'tax']),
            // চারটা অবস্থা একসাথে — একটা কোয়েরিতে
            'states' => $this->stock->statesFor($product),
            'movements' => $movements,
            /*
             * ⭐ কাগজের নম্বরের পাশে পক্ষ — কার কাছে গেল / কার কাছ থেকে এল (মালিক, ১৯ অক্টোবর ২০২৬)। ⓘ চলাচল কেবল কাগজের ধরন আর
             * আইডি জানে; পক্ষ আসে খাতা বা কাগজ থেকে, পাতার একবারে ([[SourceParties]]) — সারি ধরে নয়।
             */
            'movementParties' => app(SourceParties::class)->of(
                $movements->getCollection()->map(fn (StockMovement $m) => [(string) $m->source_type, (int) $m->source_id]),
            ),
        ]);
    }

    public function edit(Request $request, Product $product): View
    {
        return view('inventory::product.form', [
            'menu' => $this->menu->forUser($request->user()),
            'product' => $product,
            ...$this->options(),
            ...$this->packOptions($product),
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();

        /*
         * ⛔ সক্রিয়-নিষ্ক্রিয় বদলানো মোছার চাবিতে — সম্পাদনার পথেও (পুরো-ERP অডিট, মজুদ ছ৪; [[ProductStatusNeedsTheDeleteKeyTest]])।
         * ⓘ নিষ্ক্রিয় করা ([[destroy()]]) আর আবার চালু ([[activate()]]) মোছার চাবি চায়, অথচ সম্পাদনার ফর্ম `is_active` নিত যেকোনো
         * সম্পাদকের কাছ থেকে — দরজাটা পাশ দিয়ে খোলা। ফর্ম প্রতিবার ঘরটা পাঠায়, তাই কেবল সত্যিই বদলালে চাবি দেখা হয়।
         */
        if (array_key_exists('is_active', $data) && $data['is_active'] !== null && (bool) $data['is_active'] !== (bool) $product->is_active) {
            $this->authorize('delete', $product);
        }

        $this->products->update($product, $data);

        app(CustomFieldService::class)->save($product, $request->input('custom', []));

        $this->saveImage($request, $product);

        return redirect()
            ->route('inventory.product.show', $product)
            ->with('saved', __('inventory::message.updated'));
    }

    /**
     * ছবি এলে রাখা — না এলে কিছুই না।
     *
     * ── কেন যাচাইটা এখানে, `ProductRequest`-এ নয় ─────────────────────
     * ⚠️ **এটা আদর্শ জায়গা নয়, আর সেটা স্বীকার করাই ভালো।** পণ্যের বাকি
     * সব নিয়ম Request-এ; এটাও ওখানেই থাকা উচিত। ৩ সেপ্টেম্বর ২০২৬-এ
     * ওই ফাইলটা অন্য একটা কাজে অকমিটেড অবস্থায় ছিল, আর একই ফাইলে
     * দুইজন লেখার চেয়ে সাময়িকভাবে এখানে রাখা কম ঝুঁকির।
     *
     * **ওই কাজটা কমিট হলে এটা `ProductRequest`-এ সরানোর কথা।**
     *
     * ── কেন ছবি না এলে কিছুই হয় না ──────────────────────────────────
     * সম্পাদনার ফর্মে ছবির ঘরটা প্রতিবার ভরা থাকে না — মানুষ দাম বদলাতে
     * এসে ছবিতে হাত দেন না। ঘরটা খালি মানে "বদলাব না", **"সরিয়ে দাও"
     * নয়**। উল্টোটা ধরলে প্রতিবার দাম বদলালেই ছবি হারিয়ে যেত।
     */
    private function saveImage(Request $request, Product $product): void
    {
        if (! $request->hasFile('product_image')) {
            return;
        }

        /*
         * তিনটা যাচাই, আর তিনটাই আলাদা প্রশ্নের উত্তর:
         *
         *   file    সত্যিই একটা ফাইল এসেছে, ভাঙা আপলোড নয়
         *   mimes   নামের এক্সটেনশন কী বলে
         *   max     আকার — কিলোবাইটে, তাই ভাগ করতে হয়
         *
         * ⚠️ কিন্তু `mimes` **ব্রাউজারের পাঠানো তথ্য দেখে**, আর ওটা
         * ক্লায়েন্ট লেখে — যে কেউ `evil.php`-কে `image/png` বলে পাঠাতে
         * পারেন। তাই নিচে আরেকটা যাচাই, যেটা **ফাইলের ভিতরটা পড়ে**।
         */
        $request->validate([
            'product_image' => [
                'file',
                'mimes:jpeg,jpg,png,webp',
                'max:'.(int) (ProductImageService::MAX_BYTES / 1024),
            ],
        ]);

        $file = $request->file('product_image');

        if (! $this->images->looksLikeAnImage($file)) {
            throw ValidationException::withMessages([
                'product_image' => __('inventory::validation.image_only'),
            ]);
        }

        $this->images->replace($product, $file, $request->user()?->id);
    }

    /** মোছা নয়, নিষ্ক্রিয় করা — নিয়ম ৫। */
    public function destroy(Product $product): RedirectResponse
    {
        $this->products->deactivate($product);

        return redirect()
            ->route('inventory.product.index')
            ->with('saved', __('inventory::message.deactivated'));
    }

    public function activate(Product $product): RedirectResponse
    {
        $this->products->activate($product);

        return redirect()
            ->route('inventory.product.show', $product)
            ->with('saved', __('inventory::message.activated'));
    }

    /**
     * @return array<string, callable(Builder): mixed>
     */
    private function sorts(): array
    {
        return [
            'name' => fn ($q) => $q->orderBy('name_en'),
            'code' => fn ($q) => $q->orderBy('code'),
            'recent' => fn ($q) => $q->orderByDesc('created_at'),
        ];
    }

    /** @return array<string, string> */
    private function sortLabels(): array
    {
        return [
            'name' => __('inventory::sort.name'),
            'code' => __('inventory::sort.code'),
            'recent' => __('inventory::sort.recent'),
        ];
    }

    /** @return array<string, mixed> */
    /**
     * প্যাকের টেবিলের জন্য যা লাগে — ধাপ ৪খ, ২০ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ base-এর সারিটা যায় না: ওটা পর্দায় বাঁধা, আর সার্ভারেও নিজে থেকে
     * বসে ([[ProductPackService::sync()]])। এখানে কেবল বাকি প্যাকগুলো,
     * মানুষ যেভাবে লিখেছিলেন সেভাবেই (`per_qty`, `per_unit_id`)।
     *
     * @return array<string, mixed>
     */
    private function packOptions(Product $product): array
    {
        $units = Unit::query()->orderBy('code')->get();
        $base = (int) $product->unit_id;

        $packs = $product->exists
            ? ProductUnit::query()->where('product_id', $product->id)->where('is_active', true)->get()
            : collect();

        $trim = fn ($n) => rtrim(rtrim((string) $n, '0'), '.');

        return [
            'baseName' => $units->firstWhere('id', $base)?->name() ?? '',
            'unitNames' => $units->mapWithKeys(fn (Unit $u) => [(string) $u->id => $u->name()])->all(),

            'packRows' => $packs
                ->where('unit_id', '!=', $base)
                ->sortByDesc('factor')
                ->map(fn (ProductUnit $p) => [
                    'unit_id' => (string) $p->unit_id,
                    // ⓘ লেখা না থাকলে (ব্যাকফিলের সারি) base-এ কত, সেটাই দেখাই
                    'per_qty' => $trim($p->per_qty ?? $p->factor),
                    'per_unit_id' => (string) ($p->per_unit_id ?? $base),
                    'barcode' => (string) ($p->barcode ?? ''),
                ])
                ->values()
                ->all(),

            'packDefaults' => [
                'purchase' => (string) ($packs->firstWhere('is_purchase_default', true)?->unit_id ?? $base),
                'sales' => (string) ($packs->firstWhere('is_sales_default', true)?->unit_id ?? $base),
                'pos' => (string) ($packs->firstWhere('is_pos_default', true)?->unit_id ?? $base),
                'counter' => (string) ($packs->firstWhere('is_counter_default', true)?->unit_id ?? $base),
            ],
        ];
    }

    private function options(): array
    {
        return [
            'units' => Unit::query()->active()->orderBy('code')->get(),
            'taxes' => Tax::query()->active()->orderBy('code')->get(),
            'brands' => Brand::query()->active()->orderBy('name_en')->get(),
            'categories' => ProductCategory::query()->active()->orderBy('name_en')->get(),
            'subCategories' => SubCategory::query()->active()->orderBy('name_en')->get(),
            'manufacturers' => Manufacturer::query()->active()->orderBy('name_en')->get(),
            // ⭐ ফার্মেসির তালিকা — মাস্টার ডাটা থেকে (মালিক, ১৮ ডিসেম্বর ২০২৬)
            'importers' => Importer::query()->active()->orderBy('name_en')->get(),
            'dosageForms' => DosageForm::query()->active()->orderBy('name_en')->get(),
            'genericList' => Generic::query()->active()->orderBy('name_en')->pluck('name_en'),
            'strengthList' => Strength::query()->active()->orderBy('name_en')->pluck('name_en'),
            'hsCodes' => HsCode::query()->active()->orderBy('code')->get(),
            'countries' => Country::query()->active()->orderBy('name_en')->get(),
            // ⭐ কোন শাখায় বিক্রি হয় (৩০ সেপ্টেম্বর ২০২৬) — এক শাখার কোম্পানিতে ঘরটাই দেখায় না
            'branches' => Branch::query()->orderBy('name_en')->get(),
            // ব্র্যান্ডের ঘরটা প্রতি-কোম্পানি সুইচে (নিয়ম ৭)
            'brandOn' => $this->settings->enabled('inventory.brand_enabled'),
        ];
    }
}
