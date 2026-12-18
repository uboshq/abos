<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Platform\Catalog\CatalogBrand;
use App\Core\Platform\Catalog\CatalogCategory;
use App\Core\Platform\Catalog\CatalogColour;
use App\Core\Platform\Catalog\CatalogModel;
use App\Core\Platform\Catalog\CatalogVersion;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\Unit;
use App\Modules\MasterData\Services\MasterListService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ক্যাটালগ থেকে দোকানে আনা — মালিক, ১৩ ডিসেম্বর ২০২৬ ("যার লাগবে সে এক ক্লিকে বাল্কে add করে নিল"; নমুনা পর্দা ১–২ ওকে)।
 *
 * ⓘ **কপি**, জোড়া নয়: প্রতিটা সংস্করণ দোকানের নিজের পণ্য হয় (নিজের কোড, নিজের দাম), রং হয় তার রঙের ভ্যারিয়েন্ট
 *   ([[ProductVariants::addColour()]]), ব্র্যান্ড আর ক্যাটাগরি দোকানের নিজের তালিকায় (নাম মিললে আগেরটাই)। পরে নাম, দাম, ছবি
 *   যা খুশি বদলানো যায় — অন্য কোনো দোকানে কিছু যায় না।
 * ⓘ পণ্য তৈরি হয় সাধারণ দরজা দিয়েই ([[ProductService::create()]]) — কোড-সিরিজ, শাখার পাহারা, অডিট সব একই।
 * ⛔ কেনা দাম, মজুদ আর IMEI ক্যাটালগ থেকে আসে না — আসে ক্রয় থেকে। ⛔ একই সংস্করণ দুইবার বসে না (আগে আনা হলে, বা একই
 *   নামের পণ্য দোকানে থাকলে বাদ — গোনা হয়ে "আগে থেকেই আছে"-তে দেখায়)।
 * ⓘ বাজারদর কেবল পরামর্শ: `mrp_as_price` দিলে বিক্রির দাম হয়, নাহলে খালি (প্রথম ক্রয়ের সময় দোকান বসায়)।
 */
final class CatalogCopy
{
    public const MAX_MODELS = 200;

    public function __construct(
        private readonly ProductService $products,
        private readonly ProductVariants $variants,
        private readonly MasterListService $masters,
    ) {}

    /**
     * বাছা মডেল — কেবল প্রকাশিত, সংস্করণ আর রং সহ।
     *
     * @param  list<int>  $modelIds
     * @return Collection<int, CatalogModel>
     */
    public function picked(array $modelIds): Collection
    {
        if (count($modelIds) > self::MAX_MODELS) {
            throw ValidationException::withMessages(['models' => __('inventory::catalog.too_many', ['max' => self::MAX_MODELS])]);
        }

        return CatalogModel::query()->published()->whereKey($modelIds)
            ->with(['brand', 'category', 'versions.colours'])
            ->orderBy('brand_id')->orderBy('name')->get();
    }

    /**
     * আনার আগে দেখা — কতগুলো নতুন ব্র্যান্ড/ক্যাটাগরি, কতগুলো বিক্রির পণ্য, কোনটা আগে থেকেই আছে।
     *
     * @param  Collection<int, CatalogModel>  $models
     * @return array{brands: int, new_brands: int, categories: int, new_categories: int, models: int, items: int, already: int}
     */
    public function preview(Collection $models): array
    {
        $brandNames = $models->map(fn (CatalogModel $m) => $m->brand->name)->unique();
        $categoryNames = $models->map(fn (CatalogModel $m) => $m->category->name_en)->unique();
        $items = 0;
        $already = 0;

        foreach ($models as $model) {
            foreach ($model->versions as $version) {
                if ($this->existing($model, $version) !== null) {
                    $already++;

                    continue;
                }
                $items += max(1, $version->colours->count());
            }
        }

        return [
            'brands' => $brandNames->count(),
            'new_brands' => $brandNames->filter(fn ($n) => $this->brandHere((string) $n) === null)->count(),
            'categories' => $categoryNames->count(),
            'new_categories' => $categoryNames->filter(fn ($n) => $this->categoryHere((string) $n) === null)->count(),
            'models' => $models->count(),
            'items' => $items,
            'already' => $already,
        ];
    }

    /**
     * ⭐ আনা — এক ট্রানজ্যাকশনে: একটাও ভাঙলে কিছুই বসে না (অর্ধেক আনা তালিকা কেউ খুঁজে পেত না)।
     *
     * @param  Collection<int, CatalogModel>  $models
     * @return array{products: int, items: int, already: int, brands: int, categories: int}
     */
    public function bring(Collection $models, bool $mrpAsPrice): array
    {
        $unit = $this->pieceUnit();

        return DB::transaction(function () use ($models, $mrpAsPrice, $unit): array {
            $done = ['products' => 0, 'items' => 0, 'already' => 0, 'brands' => 0, 'categories' => 0];

            foreach ($models as $model) {
                $brand = $this->brandHere($model->brand->name);
                if ($brand === null) {
                    $brand = $this->masterCalled(Brand::class, 'brands', $model->brand->name, null);
                    $done['brands']++;
                }
                $category = $this->categoryHere($model->category->name_en);
                if ($category === null) {
                    $category = $this->masterCalled(ProductCategory::class, 'product_categories', $model->category->name_en, $model->category->name_bn);
                    $done['categories']++;
                }

                foreach ($model->versions as $version) {
                    if ($this->existing($model, $version) !== null) {
                        $done['already']++;

                        continue;
                    }

                    $product = $this->products->create([
                        'name_en' => $this->productName($model, $version),
                        'brand_id' => $brand->id,
                        'category_id' => $category->id,
                        'brand' => $brand->name_en,
                        'category' => $category->name_en,
                        'unit_id' => $unit->id,
                        'track_serial' => $model->track_serial,
                        // ⓘ "খালি" = ০ — ঘরটা NOT NULL, ডিফল্ট ০ (দাম না বসা পর্যন্ত কাউন্টার বেচে না)
                        'sale_price' => $mrpAsPrice && $version->mrp !== null ? (string) $version->mrp : '0',
                        'catalog_version_id' => $version->id,
                        // ⭐ ওষুধ — জেনেরিক/শক্তি/পাতা/প্রেসক্রিপশন/MRP পণ্যের ফার্মেসি ঘরে (জেনেরিক বোতাম, পাতা-খুচরা বিক্রি)
                        ...($model->isMedicine() ? [
                            'generic_name' => $model->generic_name, 'strength' => $model->strength, 'pack_size' => $model->pack_size,
                            'rx_required' => $model->rx_required, 'mrp' => $version->mrp !== null ? (string) $version->mrp : null,
                            ...$this->medicineRows($model),
                        ] : []),
                        // ⓘ নামের পাহারা ওপরে নিজে করা ([[existing()]]): "A15 6/128" আর "A15 8/256" কাছাকাছি নাম, কিন্তু আলাদা পণ্য
                        'allow_duplicate' => true,
                    ]);
                    // ⭐ সংস্করণের নাম "8GB/256GB" = RAM / স্টোরেজ — কাউন্টারের ছাঁকনির জন্য মানটা নিজে বসে (নমুনা-v2 s7)
                    app(ProductAttributeValues::class)->fromCatalog($product, $version);
                    $done['products']++;

                    if ($version->colours->isEmpty()) {
                        $done['items']++;

                        continue;
                    }
                    // ⓘ সদ্য তৈরি সারিতে ডাটাবেজের ডিফল্টগুলো মেমোরিতে নেই — রং সেগুলো মডেল থেকে নেয়, তাই আবার পড়া
                    $product = $product->fresh() ?? $product;
                    foreach ($version->colours as $colour) {
                        /** @var CatalogColour $colour */
                        $this->variants->addColour($product, $colour->label, $colour->swatch)
                            ->forceFill(['catalog_version_id' => $version->id])->save();
                        $done['items']++;
                    }
                }
            }

            return $done;
        });
    }

    /**
     * ⭐ নতুন দোকানের শুরুর প্যাক — কেবল ব্র্যান্ড আর ক্যাটাগরি (নমুনা পর্দা ৩, "কেবল ব্র্যান্ড আর ক্যাটাগরি"): প্রকাশিত মডেল আছে
     *   এমন প্রতিটা ব্র্যান্ড আর ক্যাটাগরি দোকানের তালিকায়, পণ্য একটাও নয় — মডেল দোকান পরে নিজে বাছে।
     * ⓘ যা আগে থেকেই আছে (নাম মিলে) তা ছোঁয় না; এক ট্রানজ্যাকশনে।
     *
     * @return array{brands: int, categories: int}
     */
    public function bringLists(): array
    {
        $brands = CatalogBrand::query()->whereHas('models', fn ($q) => $q->published())->orderBy('sort')->orderBy('name')->get();
        $categories = CatalogCategory::query()->whereHas('models', fn ($q) => $q->published())->orderBy('sort')->get();

        return DB::transaction(function () use ($brands, $categories): array {
            $done = ['brands' => 0, 'categories' => 0];

            foreach ($brands as $brand) {
                if ($this->brandHere($brand->name) === null) {
                    $this->masterCalled(Brand::class, 'brands', $brand->name, null);
                    $done['brands']++;
                }
            }
            foreach ($categories as $category) {
                if ($this->categoryHere($category->name_en) === null) {
                    $this->masterCalled(ProductCategory::class, 'product_categories', $category->name_en, $category->name_bn);
                    $done['categories']++;
                }
            }

            return $done;
        });
    }

    public const NEW_DAYS = 30;

    /**
     * ⭐ নতুন মডেলের খবর (নমুনা পর্দা ৪) — গত ৩০ দিনে প্রকাশিত, দোকানের নিজের ব্র্যান্ডের, এখনো না-আনা মডেলের id।
     * ⓘ কিছু মনে রাখা হয় না: ৩০ দিন পেরোলে বা এনে ফেললে নিজেই সরে যায়।
     *
     * @return list<int>
     */
    public function newForThisShop(): array
    {
        $mine = Brand::query()->pluck('name_en')->map(fn ($n) => mb_strtolower((string) $n))->all();
        if ($mine === []) {
            return [];
        }

        /*
         * ⛔ আগে প্রতিটা সংস্করণে একটা করে কোয়েরি ([[existing()]]) — MRG-তে ১,৮৪৭টা, পণ্য তালিকা ১২ সেকেন্ড
         *   (মালিক, ১৮ ডিসেম্বর ২০২৬: "Product list aste onek deri kore keno")। এখন দোকানের পণ্য দুই তালিকায় একবারে।
         */
        $brandIds = CatalogBrand::query()->pluck('name', 'id')
            ->filter(fn ($n) => in_array(mb_strtolower((string) $n), $mine, true))->keys()->all();
        if ($brandIds === []) {
            return [];
        }
        $haveVersion = array_flip(Product::query()->whereNull('variant_of_id')->whereNotNull('catalog_version_id')->pluck('catalog_version_id')->map(fn ($v) => (int) $v)->all());
        $haveName = array_flip(Product::query()->whereNull('variant_of_id')->pluck('name_en')->map(fn ($n) => mb_strtolower((string) $n))->all());

        return CatalogModel::query()->published()->where('published_at', '>=', now()->subDays(self::NEW_DAYS))
            ->whereIn('brand_id', $brandIds)
            ->with(['brand', 'versions'])->get()
            ->filter(fn (CatalogModel $m) => $m->versions->every(fn (CatalogVersion $v) => ! isset($haveVersion[(int) $v->id])
                && ! isset($haveName[mb_strtolower($this->productName($m, $v))])))
            ->map(fn (CatalogModel $m) => (int) $m->id)->values()->all();
    }

    /** "Samsung Galaxy A15 6/128" — সংস্করণ না থাকলে কেবল মডেল */
    public function productName(CatalogModel $model, CatalogVersion $version): string
    {
        return trim($model->fullName().' '.$version->label);
    }

    /** দোকানে এই সংস্করণ আগে থেকেই আছে কি না — আগে আনা, বা একই নামের পণ্য (রং নয়, মূল পণ্য) */
    public function existing(CatalogModel $model, CatalogVersion $version): ?Product
    {
        return Product::query()->whereNull('variant_of_id')
            ->where(fn ($q) => $q->where('catalog_version_id', $version->id)
                ->orWhereRaw('LOWER(name_en) = ?', [mb_strtolower($this->productName($model, $version))]))
            ->first();
    }

    private function brandHere(string $name): ?Brand
    {
        return Brand::query()->whereRaw('LOWER(name_en) = ?', [mb_strtolower($name)])->first();
    }

    private function categoryHere(string $name): ?ProductCategory
    {
        return ProductCategory::query()->whereRaw('LOWER(name_en) = ?', [mb_strtolower($name)])->first();
    }

    /**
     * ⓘ দোকানের তালিকার সাধারণ দরজা ([[MasterListService::create()]]) — কোড নাম থেকে, অডিট সহ।
     * ⓘ নামটা হুবহু নেই বলেই এখানে আসা ([[brandHere()]]); কাছাকাছি নামের সতর্কতা ("Xiaomi" আর "Xiaomi Mi") তাই ফিরে যায় না —
     *   আলাদা সারি হয়, আর জোর-করে-বসানোর চিহ্ন অডিটে থাকে।
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<T>  $class
     * @return T
     */
    private function masterCalled(string $class, string $kind, string $nameEn, ?string $nameBn): \Illuminate\Database\Eloquent\Model
    {
        $data = ['name_en' => $nameEn, 'name_bn' => $nameBn];

        try {
            $row = $this->masters->create($class, $data, $kind);
        } catch (ValidationException) {
            $row = $this->masters->create($class, $data + ['allow_duplicate' => true], $kind);
        }

        /** @var T $row */
        return $row;
    }

    /**
     * ⭐ ওষুধের মাস্টার সারি — প্রস্তুতকারক, ফর্ম, জেনেরিক, শক্তি দোকানের মাস্টার ডাটায় (মালিক, ১৮ ডিসেম্বর ২০২৬: "সবগুলো মাস্টার ডাটাতে");
     *   নামে মিললে সেটাই, নাহলে সাধারণ দরজায় নতুন।
     *
     * @return array<string, mixed>
     */
    private function medicineRows(CatalogModel $model): array
    {
        $find = function (string $class, string $kind, ?string $nameEn, ?string $nameBn = null): ?int {
            if ($nameEn === null || trim($nameEn) === '') {
                return null;
            }
            $row = $class::query()->whereRaw('LOWER(name_en) = ?', [mb_strtolower($nameEn)])->first()
                ?? $this->masterCalled($class, $kind, $nameEn, $nameBn);

            return (int) $row->getKey();
        };

        $find(\App\Modules\MasterData\Models\Generic::class, 'generics', $model->generic_name);
        $find(\App\Modules\MasterData\Models\Strength::class, 'strengths', $model->strength);

        return [
            'manufacturer_id' => $find(\App\Modules\MasterData\Models\Manufacturer::class, 'manufacturers', $model->brand->name),
            'dosage_form_id' => $find(\App\Modules\MasterData\Models\DosageForm::class, 'dosage-forms', $model->dosage_form,
                $model->dosage_form !== null ? \App\Core\Platform\Catalog\StartingPharmacyList::formBn($model->dosage_form) : null),
        ];
    }

    /** ⓘ গ্যাজেট গোনা হয় পিসে — কোম্পানির "PCS" একক; না থাকলে থামে (একক ছাড়া পণ্য নয় — [[ProductRequest]]) */
    private function pieceUnit(): Unit
    {
        $unit = Unit::query()->where('code', 'PCS')->first();

        if ($unit === null) {
            throw ValidationException::withMessages(['models' => __('inventory::catalog.no_piece_unit')]);
        }

        return $unit;
    }
}
