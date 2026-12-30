<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\ViewedBranch;
use App\Http\Middleware\RefuseSwitchedOffScreens;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\ProductService;
use App\Modules\Inventory\Support\ProductListFilters;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\Unit;
use App\Modules\SalesIntel\Http\Requests\NewProductRequest;
use App\Modules\SalesIntel\Models\ProductPrice;
use App\Modules\SalesIntel\Services\ProductPrices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * পণ্য ও SKU — নমুনা v4-এর পর্দা ১৪ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * ট্যাব: চালু · দর বাকি · বন্ধ। "দর বাকি" = চালু পণ্য, যার আজকের ডিস্ট্রিবিউটর দর বা দোকানের দর নেই
 * (এন্ট্রিতে এই দুটোই বসে: প্রাইমারিতে ডিস্ট্রিবিউটর দর, সেকেন্ডারি/ডেলিভারি/ফেরতে দোকানের দর — [[ProductRates]])।
 * ⓘ পণ্যে চাপলে দরের পাতা — বসানো আর আগের সব দর; সারির ⋯-এ ইনভেন্টরির পণ্যের পাতাও।
 */
final class ProductController implements HasMiddleware
{
    public const TABS = ['active', 'missing', 'closed'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ProductPrices $prices,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales_intel.master.view', only: ['index', 'edit']),
            new Middleware('can:sales_intel.master.manage', only: ['update', 'import', 'store']),
        ];
    }

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? PhoneInput::text($request, 'tab') : 'active';
        $term = trim(PhoneInput::text($request, 'q')) ?: null;

        $base = Product::query()->with('unit')
            ->when($term, fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', "%{$term}%")
                ->orWhere('name_bn', 'like', "%{$term}%")->orWhere('name_en', 'like', "%{$term}%")));

        $counts = [];
        foreach (self::TABS as $t) {
            $counts[$t] = $this->tab(clone $base, $t)->count();
        }

        // ⭐ ছাঁকনি — পণ্যের তালিকার একই ভাগ; মজুদ, দাম আর কর এই পাতার নয় (দর নিজের ছকে, ট্যাব "দর নেই" আলাদা)
        $whole = fn (): Builder => $this->tab(clone $base, $tab);
        $filters = ProductListFilters::set($whole, false, ['sale', 'stock', 'kind', 'missing', 'tax', 'warehouse', 'status', 'inactive']);
        $list = $whole();
        $filters->apply($list, $request);
        $list
            ->tap(fn ($q) => ListSort::apply($q, $request, ['name_az' => ['name_bn', 'asc'], 'code' => ['code', 'asc'], 'newest' => ['id', 'desc']], 'inv_products.id'));
        $rows = $list->paginate(PerPage::of())->withQueryString();
        $ids = $rows->getCollection()->pluck('id')->map(fn ($id) => (int) $id)->all();

        return view('sales_intel::product.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tab' => $tab,
            'counts' => $counts,
            'rows' => $rows,
            'prices' => $this->prices->current($ids),
            'cartons' => $this->prices->cartons($ids),
            'filters' => Panel::of($filters, $whole, $request),
            'q' => $term,
            'newProduct' => $this->newProductForm($request),
        ]);
    }

    /**
     * ⭐ নতুন পণ্য — নমুনা v7 (মালিক, ৮ ডিসেম্বর ২০২৬; সমন্বয়কের শেষ যাচাইয়ের পর ok)।
     *
     * ⛔ পণ্যের টেবিল একটাই: মজুদের [[ProductService::create()]] — নামের জোড়া, কোড/বারকোড ফাঁকা কি না, নম্বর-ধারা (PRD),
     *   প্যাক, শাখা, লটের সুইচ সব সেখানকার নিয়মেই। তিন দর একই লেনদেনে — দর ভুল হলে পণ্যটাও বসে না।
     * ⓘ শাখা: হেডারে শাখা বাছা থাকলে পণ্যটা সেই শাখার (মজুদের আমদানির একই নিয়ম)।
     */
    public function store(NewProductRequest $request): RedirectResponse
    {
        abort_unless($request->user()->can('inventory.product.create'), 403);

        $data = $request->validated();
        $rates = Arr::only($data, [...NewProductRequest::RATES, 'effective_from']);
        $another = (bool) ($data['another'] ?? false);
        $data = Arr::except($data, [...NewProductRequest::RATES, 'effective_from', 'another']);

        // ⓘ বড় প্যাক কেবল "তাতে কত" লিখলে — একক আগে থেকে বাছা থাকে (কার্টন), ফাঁকা সংখ্যায় প্যাক হয় না
        if (trim((string) ($data['packs'][0]['per_qty'] ?? '')) === '') {
            unset($data['packs']);
        } else {
            $data['pack_table'] = '1';
        }

        $branch = ViewedBranch::one();
        if ($branch !== null) {
            $data['branch_table'] = '1';
            $data['branch_ids'] = [$branch];
        }

        $product = DB::transaction(function () use ($data, $rates, $request) {
            $product = app(ProductService::class)->create($data);
            if (array_filter(Arr::only($rates, NewProductRequest::RATES), fn ($v) => trim((string) $v) !== '') !== []) {
                $this->prices->set($product, $rates, $request->user());
            }

            return $product;
        });

        return redirect()->route('sales_intel.products.index', $another ? ['new' => 1] : [])
            ->with('saved', __('sales_intel::product.new.saved', ['name' => $product->name_bn ?: $product->name_en, 'code' => $product->code]));
    }

    /**
     * নতুন পণ্যের ফর্মের তালিকা; মজুদের দরজা খোলা থাকলে কেবল সেখানকার "নতুন পণ্য"-এর ঠিকানা (পুরো ABOS-এ দুই রকম ফর্ম নয়);
     * চাবি না থাকলে null।
     *
     * @return array<string, mixed>|null
     */
    private function newProductForm(Request $request): ?array
    {
        $user = $request->user();
        if (! $user->can('sales_intel.master.manage') || ! $user->can('inventory.product.create')) {
            return null;
        }
        if (! app(RefuseSwitchedOffScreens::class)->refuses('inventory.product.create')) {
            return ['link' => route('inventory.product.create')];
        }

        $name = fn ($m): string => (string) (($m->name_bn ?? null) ?: $m->name_en);
        $units = Unit::query()->orderBy('code')->get();

        return [
            'units' => $units->mapWithKeys(fn ($u) => [$u->id => $name($u)])->all(),
            'brands' => Brand::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [$b->id => $name($b)])->all(),
            'categories' => ProductCategory::query()->orderBy('name_en')->get()->mapWithKeys(fn ($c) => [$c->id => $name($c)])->all(),
            'unit' => $units->firstWhere('code', 'PCS')?->id,
            'carton' => $units->firstWhere('code', 'CTN')?->id,
        ];
    }

    /** দরের পাতা — এখনকার দর, নতুন দর বসানো, আগের সব দর */
    public function edit(Request $request, Product $product): View
    {
        return view('sales_intel::product.form', [
            'menu' => $this->menu->forUser($request->user()),
            'product' => $product->load('unit'),
            'current' => $this->prices->current([(int) $product->id])[$product->id] ?? null,
            'carton' => $this->prices->cartons([(int) $product->id])[$product->id] ?? null,
            'history' => ProductPrice::query()->with('creator')->where('product_id', $product->id)->latest('effective_from')->paginate(PerPage::of())->withQueryString(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'company_rate' => ['nullable', 'string', 'max:24'],
            'distributor_rate' => ['nullable', 'string', 'max:24'],
            'outlet_rate' => ['nullable', 'string', 'max:24'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
        ]);

        $this->prices->set($product, $data, $request->user());

        return redirect()->route('sales_intel.products.edit', $product)->with('saved', __('sales_intel::product.saved'));
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $rows = array_map('str_getcsv', file((string) $request->file('file')?->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);

        $count = $this->prices->import($rows, $request->user());

        return redirect()->route('sales_intel.products.index')->with('saved', __('sales_intel::product.imported', ['count' => $count]));
    }

    /**
     * @param  Builder<Product>  $q
     * @return Builder<Product>
     */
    private function tab(Builder $q, string $tab): Builder
    {
        if ($tab === 'closed') {
            return $q->where('is_active', false);
        }

        $q->where('is_active', true);
        if ($tab === 'missing') {
            $today = now()->toDateString();
            $q->whereNotExists(fn ($s) => $s->select(DB::raw(1))->from('si_product_prices as sp')
                ->whereColumn('sp.product_id', 'inv_products.id')
                ->whereColumn('sp.company_id', 'inv_products.company_id')
                ->whereNotNull('sp.distributor_rate')->whereNotNull('sp.outlet_rate')
                ->where('sp.effective_from', '=', fn ($m) => $m->selectRaw('MAX(mx.effective_from)')->from('si_product_prices as mx')
                    ->whereColumn('mx.product_id', 'inv_products.id')->whereColumn('mx.company_id', 'inv_products.company_id')
                    ->whereDate('mx.effective_from', '<=', $today)));
        }

        return $q;
    }
}
