<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Platform\Catalog\CatalogBrand;
use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogModel;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PerPage;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\CatalogCopy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ "ক্যাটালগ থেকে আনুন" — মালিক, ১৩ ডিসেম্বর ২০২৬ (নমুনা পর্দা ১ ও ২ ওকে)।
 *
 * ⓘ তিন ধাপ: বাছা (ব্র্যান্ড/ক্যাটাগরি ধরে ছাঁকা, টিক) → আনার আগে দেখা (কত ব্র্যান্ড, কত বিক্রির পণ্য, দামের পছন্দ) → আনা।
 * ⓘ চাবি পণ্য তৈরির নিজের চাবি (`create` — [[ProductPolicy]]); দোকান কেবল প্রকাশিত মডেল দেখে ([[CatalogModel::scopePublished()]])।
 */
final class CatalogController extends Controller
{
    public function __construct(
        private readonly CatalogCopy $copy,
        private readonly MenuBuilder $menu,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('create', Product::class);

        $data = $request->validate([
            'brand' => ['nullable', 'array', 'max:60'],
            'brand.*' => ['integer'],
            'group' => ['nullable', 'array', 'max:20'],
            'group.*' => ['integer'],
            'category' => ['nullable', 'array', 'max:60'],
            'category.*' => ['integer'],
            'q' => ['nullable', 'string', 'max:80'],
            'new' => ['nullable', 'boolean'],
            'price' => ['nullable', 'array', 'max:10'],
            'price.*' => ['string', 'in:'.implode(',', array_keys(self::PRICE_BANDS))],
            'form' => ['nullable', 'array', 'max:30'],
            'form.*' => ['string', 'max:30'],
            'origin' => ['nullable', 'string', 'in:bd,import'],
            'class' => ['nullable', 'array', 'max:40'],
            'class.*' => ['string', 'max:60'],
            // ⭐ Ryans-এর মতো ছাঁকনি (মালিক, ১৮ ডিসেম্বর ২০২৬) — দামের সর্বনিম্ন/সর্বোচ্চ, ভ্যারিয়েন্ট, রং, ওষুধের শক্তি
            'min' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'max' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'variant' => ['nullable', 'array', 'max:40'], 'variant.*' => ['string', 'max:40'],
            'colour' => ['nullable', 'array', 'max:40'], 'colour.*' => ['string', 'max:40'],
            'strength' => ['nullable', 'array', 'max:40'], 'strength.*' => ['string', 'max:60'],
        ]);
        $more = self::more($data);
        $classes = array_values(array_unique($data['class'] ?? []));
        $prices = array_values(array_unique($data['price'] ?? []));
        // ⭐ ওষুধের ছাঁকনি — ফর্ম আর দেশি/আমদানি (মালিক, ১৮ ডিসেম্বর ২০২৬)
        $forms = array_values(array_unique($data['form'] ?? []));
        $origin = (string) ($data['origin'] ?? '');
        $brands = array_map('intval', $data['brand'] ?? []);
        $categories = array_map('intval', $data['category'] ?? []);
        // ⭐ দোকানের দল — মোবাইলের দোকান মোবাইলের ক্যাটালগ, গ্যাজেটের দোকান গ্যাজেটের (মালিক, ১৬ ডিসেম্বর ২০২৬)
        $groups = array_map('intval', $data['group'] ?? []);
        // ⭐ সব দোকানের ধরন দেখায় — যে দলে এখনো মাল বসেনি সেটাও (মালিক, ১৮ ডিসেম্বর ২০২৬: "দোকান টাইপ লিখে … গ্রুপ করবা")
        $groupList = \App\Core\Platform\Catalog\CatalogGroup::query()->orderBy('sort')->get();
        /*
         * ⭐ কিছু বাছা না থাকলে দোকানের নিজের ধরন (business_type-এ mobile/gadget) — মালিক, ১৬ ডিসেম্বর ২০২৬:
         *   "মোবাইলের দোকান দিলে মোবাইলের জিনিসগুলো আসবে, গ্যাজেটের দোকান দিলে গ্যাজেটেরগুলো"। ⓘ `group[]=0` মানে "সব"।
         */
        if (! $request->has('group')) {
            $type = strtolower((string) (\App\Models\Company::query()->whereKey(\App\Core\Support\CompanyContext::id())->value('business_type') ?? ''));
            $own = $groupList->first(fn ($g) => $type !== '' && str_contains($type, (string) $g->key));
            $groups = $own !== null ? [(int) $own->id] : [];
        }
        $groups = array_values(array_filter($groups));
        // ⛔ দোকানের ধরন বদলালে অন্য দলের ক্যাটাগরির টিক থেকে গেলে ফল খালি আসত — দলের বাইরেরটা বাদ
        if ($groups !== [] && $categories !== []) {
            $categories = CatalogCategory::query()->whereIn('id', $categories)->whereIn('group_id', $groups)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        $q = trim((string) ($data['q'] ?? ''));
        $onlyNew = (bool) ($data['new'] ?? false);

        $models = $this->filtered($brands, $groups, $categories, $q, $onlyNew, $prices, $forms, $origin, $classes, $more)
            ->with(['brand', 'category', 'versions.colours'])
                ->tap(Standard::on(dates: 'created_at'))
            ->paginate(PerPage::of())->withQueryString();

        /*
         * ⭐ প্রতিটা ছাঁকনির সংখ্যা — দোকানের ধরন আর ক্যাটাগরির ভেতরে (Ryans-এর মতো: যে ক্যাটাগরিতে আছেন তার ভ্যারিয়েন্ট/রং/শক্তি)।
         */
        $catScope = $categories === [] ? [] : array_values(array_unique([...$categories,
            ...CatalogCategory::query()->whereIn('parent_id', $categories)->pluck('id')->map(fn ($id) => (int) $id)->all()]));
        $inScope = fn ($m) => $m->published()
            ->when($groups !== [], fn ($x) => $x->whereHas('category', fn ($c) => $c->whereIn('group_id', $groups)))
            ->when($catScope !== [], fn ($x) => $x->whereIn('category_id', $catScope));
        $variantList = \App\Core\Platform\Catalog\CatalogVersion::query()->where('label', '<>', '')->whereHas('model', $inScope)
            ->selectRaw('label, COUNT(DISTINCT model_id) as n')->groupBy('label')->orderByDesc('n')->limit(60)->pluck('n', 'label');
        $colourList = \App\Core\Platform\Catalog\CatalogColour::query()->whereHas('version.model', $inScope)
            ->selectRaw('label, COUNT(*) as n')->groupBy('label')->orderByDesc('n')->limit(60)->pluck('n', 'label');
        $strengthList = $inScope(CatalogModel::query())->whereNotNull('strength')
            ->selectRaw('strength, COUNT(*) as n')->groupBy('strength')->orderByDesc('n')->limit(60)->pluck('n', 'strength');

        $here = [];
        foreach ($models as $model) {
            $here[$model->id] = $model->versions->contains(fn ($v) => $this->copy->existing($model, $v) !== null);
        }

        return view('inventory::catalog.index', [
            'menu' => $this->menu->forUser($request->user()),
            'models' => $models,
            'here' => $here,
            'brandList' => CatalogBrand::query()->withCount(['models' => fn ($w) => $w->published()])->whereHas('models', fn ($w) => $w->published()
                ->when($groups !== [], fn ($m) => $m->whereHas('category', fn ($c) => $c->whereIn('group_id', $groups))))->orderBy('sort')->orderBy('name')->get(),
            'categoryList' => CatalogCategory::query()->withCount(['models' => fn ($w) => $w->published()])->whereHas('models', fn ($w) => $w->published())
                ->when($groups !== [], fn ($w) => $w->whereIn('group_id', $groups))->orderBy('sort')->get(),
            'groupList' => $groupList,
            // ⭐ মাথার ক্যাটাগরি (পণ্যের ধরনের গ্রুপ) — নিচেরগুলো তার তলায় ([[StartingProductTypes]])
            'parentList' => CatalogCategory::query()->whereIn('id', CatalogCategory::query()->whereHas('models', fn ($w) => $w->published())
                ->when($groups !== [], fn ($w) => $w->whereIn('group_id', $groups))->whereNotNull('parent_id')->select('parent_id'))->orderBy('sort')->get(),
            // ⭐ ওষুধের গ্রুপ — সেফালোস্পোরিন, ফ্লুরোকুইনোলন, NSAID … (মালিক, ১৮ ডিসেম্বর ২০২৬)
            'classList' => CatalogModel::query()->published()->whereNotNull('drug_class')
                ->when($groups !== [], fn ($m) => $m->whereHas('category', fn ($c) => $c->whereIn('group_id', $groups)))
                ->selectRaw('drug_class, COUNT(*) as n')->groupBy('drug_class')->orderBy('drug_class')->pluck('n', 'drug_class'),
            'classes' => $classes,
            'isPharmacy' => $groups !== [] && $groupList->whereIn('id', $groups)->every(fn ($g) => $g->key === 'pharmacy'),
            'formList' => CatalogModel::query()->published()->whereNotNull('dosage_form')
                ->when($groups !== [], fn ($m) => $m->whereHas('category', fn ($c) => $c->whereIn('group_id', $groups)))
                ->selectRaw('dosage_form, COUNT(*) as n')->groupBy('dosage_form')->orderBy('dosage_form')->pluck('n', 'dosage_form'),
            'forms' => $forms,
            'variantList' => $variantList,
            'colourList' => $colourList,
            'strengthList' => $strengthList,
            'more' => $more,
            'origin' => $origin,
            'groups' => $groups,
            'brands' => $brands,
            'categories' => $categories,
            'q' => $q,
            'onlyNew' => $onlyNew,
            'prices' => $prices,
            'priceBands' => array_keys(self::PRICE_BANDS),
            'newSince' => now()->subDays(CatalogCopy::NEW_DAYS),
        ]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $this->authorize('create', Product::class);

        $picked = $this->copy->picked($this->ids($request));
        if ($picked->isEmpty()) {
            return redirect()->route('inventory.product.catalog.index')->withErrors(['models' => __('inventory::catalog.pick_some')]);
        }

        return view('inventory::catalog.preview', [
            'menu' => $this->menu->forUser($request->user()),
            'models' => $picked,
            'sum' => $this->copy->preview($picked),
            'copy' => $this->copy,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Product::class);

        $data = $request->validate(['price' => ['required', 'in:mrp,blank']]);
        $picked = $this->copy->picked($this->ids($request));
        if ($picked->isEmpty()) {
            return redirect()->route('inventory.product.catalog.index')->withErrors(['models' => __('inventory::catalog.pick_some')]);
        }

        $done = $this->copy->bring($picked, $data['price'] === 'mrp');

        return redirect()->route('inventory.product.index')->with('saved', __('inventory::catalog.brought', [
            'items' => $done['items'], 'products' => $done['products'], 'already' => $done['already'],
        ]));
    }

    /** ⭐ নতুন দোকানের শুরুর প্যাক — কেবল ব্র্যান্ড আর ক্যাটাগরি (নমুনা পর্দা ৩) */
    public function starter(Request $request): RedirectResponse
    {
        $this->authorize('create', Product::class);

        $done = $this->copy->bringLists();

        return redirect()->route('inventory.product.index')->with('saved', __('inventory::catalog.starter_done', $done));
    }

    /** @return list<int> */
    private function ids(Request $request): array
    {
        /*
         * ⭐ "সব বাছুন" — এই ছাঁকনির সব মডেল, যেগুলোর টিক তোলা হয়েছে সেগুলো বাদ (মালিক, ১৬ ডিসেম্বর ২০২৬:
         *   "ওয়াল সিলেক্ট করার পরে 2-1টা জিনিস বাদ দিতে হবে")। ছাঁকনি আসে বাছাইয়ের ফর্মের লুকানো ঘর থেকে।
         */
        if ($request->boolean('all')) {
            $f = $request->validate([
                'brand' => ['nullable', 'array', 'max:60'], 'brand.*' => ['integer'],
                'group' => ['nullable', 'array', 'max:20'], 'group.*' => ['integer'],
                'category' => ['nullable', 'array', 'max:60'], 'category.*' => ['integer'],
                'q' => ['nullable', 'string', 'max:80'], 'new' => ['nullable', 'boolean'],
                'price' => ['nullable', 'array', 'max:10'], 'price.*' => ['string', 'in:'.implode(',', array_keys(self::PRICE_BANDS))],
                'except' => ['nullable', 'array', 'max:'.CatalogCopy::MAX_MODELS], 'except.*' => ['integer'],
                'form' => ['nullable', 'array', 'max:30'], 'form.*' => ['string', 'max:30'], 'origin' => ['nullable', 'string', 'in:bd,import'],
                'class' => ['nullable', 'array', 'max:40'], 'class.*' => ['string', 'max:60'],
            // ⭐ Ryans-এর মতো ছাঁকনি (মালিক, ১৮ ডিসেম্বর ২০২৬) — দামের সর্বনিম্ন/সর্বোচ্চ, ভ্যারিয়েন্ট, রং, ওষুধের শক্তি
            'min' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'max' => ['nullable', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'variant' => ['nullable', 'array', 'max:40'], 'variant.*' => ['string', 'max:40'],
            'colour' => ['nullable', 'array', 'max:40'], 'colour.*' => ['string', 'max:40'],
            'strength' => ['nullable', 'array', 'max:40'], 'strength.*' => ['string', 'max:60'],
            ]);
            $ints = fn (string $k) => array_values(array_filter(array_map('intval', $f[$k] ?? [])));

            return $this->filtered($ints('brand'), $ints('group'), $ints('category'), trim((string) ($f['q'] ?? '')), (bool) ($f['new'] ?? false), array_values(array_unique($f['price'] ?? [])),
                array_values(array_unique($f['form'] ?? [])), (string) ($f['origin'] ?? ''), array_values(array_unique($f['class'] ?? [])), self::more($f))
                ->whereKeyNot($ints('except'))->limit(CatalogCopy::MAX_MODELS + 1)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        $data = $request->validate(['models' => ['required', 'array', 'max:'.CatalogCopy::MAX_MODELS], 'models.*' => ['integer']]);

        return array_values(array_unique(array_map('intval', $data['models'])));
    }

    /**
     * @param  list<int>  $brands
     * @param  list<int>  $groups
     * @param  list<int>  $categories
     * @return \Illuminate\Database\Eloquent\Builder<CatalogModel>
     */
    /**
     * ⭐ দামের সীমা (MRP, টাকা) — বাঁয়ের ছাঁকনির "দামের সীমা" দল (মালিক, ১৮ ডিসেম্বর ২০২৬); মডেলের যেকোনো সংস্করণের MRP সীমায় পড়লেই আসে।
     * ⓘ সীমা লেখা টাকায় (string), তুলনা ডাটাবেসের decimal-এ — float নয়।
     *
     * @var array<string, array{0: string, 1: ?string}>
     */
    public const PRICE_BANDS = [
        'u1k' => ['0', '1000'],
        '1k-5k' => ['1000', '5000'],
        '5k-15k' => ['5000', '15000'],
        '15k-30k' => ['15000', '30000'],
        '30k-60k' => ['30000', '60000'],
        '60k+' => ['60000', null],
    ];

    /**
     * ছাঁকনির বাড়তি ঘর — দাম (সর্বনিম্ন/সর্বোচ্চ, টাকা string), ভ্যারিয়েন্ট, রং, শক্তি
     *
     * @param  array<string, mixed>  $data
     * @return array{min: ?string, max: ?string, variant: list<string>, colour: list<string>, strength: list<string>}
     */
    private static function more(array $data): array
    {
        $list = fn (string $k) => array_values(array_unique(array_map('strval', (array) ($data[$k] ?? []))));

        return [
            'min' => filled($data['min'] ?? null) ? (string) $data['min'] : null,
            'max' => filled($data['max'] ?? null) ? (string) $data['max'] : null,
            'variant' => $list('variant'),
            'colour' => $list('colour'),
            'strength' => $list('strength'),
        ];
    }

    /**
     * @param  list<string>  $prices
     * @param  array{min?: ?string, max?: ?string, variant?: list<string>, colour?: list<string>, strength?: list<string>}  $more
     */
    private function filtered(array $brands, array $groups, array $categories, string $q, bool $onlyNew, array $prices = [], array $forms = [], string $origin = '', array $classes = [], array $more = []): \Illuminate\Database\Eloquent\Builder
    {
        $min = $more['min'] ?? null;
        $max = $more['max'] ?? null;
        $variants = $more['variant'] ?? [];
        $colours = $more['colour'] ?? [];
        $strengths = $more['strength'] ?? [];
        // ⓘ মাথার ক্যাটাগরি বাছলে তার নিচের সবগুলো ("অডিও" = ইয়ারবাড, হেডফোন, মাইক্রোফোন …)
        if ($categories !== []) {
            $categories = array_values(array_unique([...$categories,
                ...CatalogCategory::query()->whereIn('parent_id', $categories)->pluck('id')->map(fn ($id) => (int) $id)->all()]));
        }

        return CatalogModel::query()->published()
            // ⓘ দাম: মডেলের যেকোনো সংস্করণের MRP সীমার ভেতরে (decimal-এ তুলনা, float নয়)
            ->when($min !== null || $max !== null, fn ($w) => $w->whereHas('versions', fn ($v) => $v->whereNotNull('mrp')
                ->when($min !== null, fn ($x) => $x->where('mrp', '>=', $min))->when($max !== null, fn ($x) => $x->where('mrp', '<=', $max))))
            ->when($variants !== [], fn ($w) => $w->whereHas('versions', fn ($v) => $v->whereIn('label', $variants)))
            ->when($colours !== [], fn ($w) => $w->whereHas('versions.colours', fn ($c) => $c->whereIn('label', $colours)))
            ->when($strengths !== [], fn ($w) => $w->whereIn('strength', $strengths))
            ->when($classes !== [], fn ($w) => $w->whereIn('drug_class', $classes))
            ->when($forms !== [], fn ($w) => $w->whereIn('dosage_form', $forms))
            ->when($origin !== '', fn ($w) => $w->whereHas('brand', fn ($b) => $b->where('origin', $origin)))
            ->when($prices !== [], fn ($w) => $w->whereHas('versions', fn ($v) => $v->where(function ($or) use ($prices): void {
                foreach ($prices as $band) {
                    [$from, $to] = self::PRICE_BANDS[$band];
                    $or->orWhere(fn ($b) => $b->where('mrp', '>=', $from)->when($to !== null, fn ($x) => $x->where('mrp', '<', $to)));
                }
            })))
            ->when($brands !== [], fn ($w) => $w->whereIn('brand_id', $brands))
            ->when($groups !== [], fn ($w) => $w->whereHas('category', fn ($c) => $c->whereIn('group_id', $groups)))
            ->when($categories !== [], fn ($w) => $w->whereIn('category_id', $categories))
            // ⓘ ওষুধে জেনেরিক নামেও খোঁজা যায় — "Paracetamol" লিখলে Napa, Ace সব
            ->when($q !== '', fn ($w) => $w->where(fn ($or) => $or->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('generic_name', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->when($onlyNew, fn ($w) => $w->whereKey($this->copy->newForThisShop()))
            // ⭐ ডানের তালিকা ক্যাটাগরি ধরে সাজানো — ক্যাটাগরির মাথার নিচে তার মডেল (মালিক, ১৮ ডিসেম্বর ২০২৬: "গ্রুপ ওয়াইজ শর্ট লিস্ট")
            ->orderBy('category_id')->orderBy('brand_id')->orderBy('name');
    }
}
