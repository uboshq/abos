<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Imports;

use App\Core\Contracts\ImportNeedsKeys;
use App\Core\Contracts\PrefillsItsTemplate;
use App\Core\Contracts\PreviewsARow;
use App\Core\Contracts\RefusesAPartialImport;
use App\Core\Contracts\SetsItsOwnRowLimit;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\SalesPriceSetter;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\ProductCategory;

/**
 * ⭐ আগে থেকে থাকা পণ্যের দাম একসাথে, Excel দিয়ে (MRG, ২১ ডিসেম্বর ২০২৬) — দোকানে দাম প্রায়ই বদলায়, একটা একটা করে কষ্টের।
 *
 * ⓘ নমুনায় এখনকার সব পণ্য এখনকার দামসহ ভরা ([[templateRows()]]), শ্রেণি/ব্র্যান্ডে ছাঁকা যায়; দোকানদার কেবল দাম বদলে ফেরত দেন।
 * ⓘ পণ্য চেনা কোড ধরে, কোড খালি হলে বারকোড ধরে। `name` কেবল চেনার জন্য — পড়া হয় না।
 * ⓘ খালি ঘর = বদল নেই। ⛔ শূন্য বা ঋণাত্মক দাম — সারি থামে।
 * ⛔ দাম বসে [[SalesPriceSetter]] দিয়ে (অডিটে আগের → নতুন, কাগজ "দামের ফাইল"); কেনা দাম কেবল পণ্যের ঘর — পরের কেনার ডিফল্ট,
 *   মজুদের খরচ-স্তর আর খাতা যেমন ছিল (পণ্যের দামের পাতার একই নিয়ম, [[StockPriceController::update()]])।
 * ⛔ কেনা দাম দেখা/বদলানো কেবল `inventory.cost.view`-এ — নমুনায় খালি, ফাইলে বদল চাইলে সারি থামে।
 * ⓘ সব-বা-কিছুই-না; যাচাইয়ে প্রতি সারিতে "আগে → পরে" ([[preview()]])।
 */
final class PriceUpdateImporter implements ImportNeedsKeys, PrefillsItsTemplate, PreviewsARow, RefusesAPartialImport, SetsItsOwnRowLimit
{
    /** ⭐ দোকানের পুরো দামের তালিকা এক ফাইলে (MRG ~২,৭৫৮ পণ্য) — অন্য ধরনের সীমা যেমন ছিল ([[ImportRunner::MAX_ROWS]]) */
    public const MAX_ROWS = 10000;

    public static function maxRows(): int
    {
        return self::MAX_ROWS;
    }

    private const PRICES = ['sale_price', 'wholesale_price', 'purchase_price'];

    /** @var array<int, true> এই ফাইলে আগে দেখা পণ্য */
    private array $seen = [];

    public function __construct(private readonly SalesPriceSetter $prices) {}

    public static function requiredPermissions(): array
    {
        return ['inventory.product.update'];
    }

    public static function label(): string
    {
        return 'inventory::price_file.kind';
    }

    /**
     * @return array<string, array{label: string, required: bool}>
     */
    public static function columns(): array
    {
        return [
            'code' => ['label' => 'inventory::field.code', 'required' => false],
            'barcode' => ['label' => 'inventory::field.barcode', 'required' => false],
            'name' => ['label' => 'inventory::price_file.name_only', 'required' => false],
            'sale_price' => ['label' => 'inventory::field.sale_price', 'required' => false],
            'wholesale_price' => ['label' => 'inventory::field.wholesale_price', 'required' => false],
            'purchase_price' => ['label' => 'inventory::price_file.purchase_next', 'required' => false],
            // ⭐ রং — লেবেলে আসে; খালি রাখলে বদলায় না (মালিক, ২০ ডিসেম্বর ২০২৬). ⓘ শেষে — আগের ফাইলের ঘরগুলো সরে না
            'colour' => ['label' => 'inventory::field.colour', 'required' => false],
        ];
    }

    public function refusalNotice(): string
    {
        return (string) __('inventory::price_file.refused');
    }

    public function templateFilters(): array
    {
        return [
            'category' => ['label' => (string) __('inventory::field.category'),
                'options' => ProductCategory::query()->orderBy('name_en')->get()->mapWithKeys(fn ($c) => [(string) $c->id => $c->name()])->all()],
            'brand' => ['label' => (string) __('inventory::field.brand'),
                'options' => Brand::query()->orderBy('name_en')->get()->mapWithKeys(fn ($b) => [(string) $b->id => $b->name()])->all()],
        ];
    }

    public function templateRows(array $filters): iterable
    {
        $showCost = (bool) auth()->user()?->can('inventory.cost.view');

        $query = Product::query()->soldInViewedBranch()->active()->orderBy('name_en')->orderBy('id');
        if (isset($filters['category']) && ctype_digit($filters['category'])) {
            $query->where('category_id', (int) $filters['category']);
        }
        if (isset($filters['brand']) && ctype_digit($filters['brand'])) {
            $query->where('brand_id', (int) $filters['brand']);
        }

        foreach ($query->lazy() as $product) {
            yield [
                'code' => (string) $product->code,
                'barcode' => (string) ($product->barcode ?? ''),
                'name' => $product->name(),
                'sale_price' => self::plain($product->sale_price),
                'wholesale_price' => self::plain($product->wholesale_price),
                'purchase_price' => $showCost ? self::plain($product->purchase_price) : '',
                'colour' => (string) ($product->variant_label ?? ''),
            ];
        }
    }

    /**
     * @param  array<string, string>  $row
     * @return list<string>
     */
    public function check(array $row): array
    {
        $errors = [];
        $product = $this->product($row);

        if (is_string($product)) {
            return [$product];
        }

        foreach (self::PRICES as $column) {
            $value = trim((string) ($row[$column] ?? ''));
            if ($value === '') {
                continue;
            }
            if (preg_match('/^\d{1,12}(\.\d{1,4})?$/', $value) !== 1) {
                $errors[] = __('core.import.not_a_number', ['column' => $column]);
            } elseif (bccomp($value, '0', 4) === 0) {
                $errors[] = __('inventory::price_file.zero', ['column' => $column]);
            }
        }

        // ⛔ কেনা দাম — চাবি ছাড়া বদল নয় (নমুনায় খালি থাকে; একই অঙ্ক লিখলে বদল নয়, তাই থামানোরও কিছু নেই)
        $purchase = trim((string) ($row['purchase_price'] ?? ''));
        if ($purchase !== '' && $errors === [] && ! auth()->user()?->can('inventory.cost.view')
            && bccomp($purchase, (string) ($product->purchase_price ?? '0'), 4) !== 0) {
            $errors[] = __('inventory::price_file.cost_key');
        }

        if (isset($this->seen[$product->id])) {
            $errors[] = __('inventory::price_file.twice', ['product' => $product->name()]);
        }

        if ($errors === []) {
            $this->seen[$product->id] = true;
        }

        return $errors;
    }

    /**
     * @param  array<string, string>  $row
     */
    public function preview(array $row): string
    {
        $product = $this->product($row);
        if (is_string($product)) {
            return '';
        }

        $changes = [];
        foreach ($this->changes($product, $row) as $column => [$old, $new]) {
            $text = $column === 'colour';
            $changes[] = __('inventory::price_file.change', [
                'what' => __(self::columns()[$column]['label']),
                'old' => $old === null || $old === '' ? '-' : ($text ? $old : self::plain($old)),
                'new' => $text ? $new : self::plain($new),
            ]);
        }

        // ⓘ বদল নেই → ফাঁকা: সারিটা যাচাইয়ের পাতায় আসে না, কেবল "বদল নেই" গোনায় ([[PreviewsARow]])
        return $changes === [] ? '' : $product->name().' · '.implode(' · ', $changes);
    }

    /**
     * @param  array<string, string>  $row
     */
    public function import(array $row): void
    {
        $product = $this->product($row);
        if (is_string($product)) {
            throw new \RuntimeException($product);
        }

        $product->refresh();
        $paper = (string) __('inventory::price_file.paper');
        $changes = $this->changes($product, $row);

        if (isset($changes['sale_price'])) {
            $this->prices->apply($product, $changes['sale_price'][1], [], $paper);
        }
        if (isset($changes['wholesale_price'])) {
            $this->prices->applyWholesale($product, $changes['wholesale_price'][1], $paper);
        }
        // ⓘ কেবল পণ্যের ঘর — খরচ-স্তর ছোঁয়া হয় না; ঘরের বদল নিজেই অডিটে (IsAudited: আগের → নতুন)
        if (isset($changes['purchase_price'])) {
            $product->forceFill(['purchase_price' => $changes['purchase_price'][1]])->save();
        }
        if (isset($changes['colour'])) {
            $product->forceFill(['variant_label' => $changes['colour'][1]])->save();
        }
    }

    /**
     * যে দামগুলো সত্যিই বদলায় — কলাম → [আগের, নতুন]।
     *
     * @param  array<string, string>  $row
     * @return array<string, array{0: ?string, 1: string}>
     */
    private function changes(Product $product, array $row): array
    {
        $out = [];

        foreach (self::PRICES as $column) {
            $value = trim((string) ($row[$column] ?? ''));
            if ($value === '' || preg_match('/^\d{1,12}(\.\d{1,4})?$/', $value) !== 1) {
                continue;
            }
            $old = $product->getAttribute($column) === null ? null : (string) $product->getAttribute($column);
            $new = bcadd($value, '0', 4);
            if ($old === null || bccomp($old, $new, 4) !== 0) {
                $out[$column] = [$old, $new];
            }
        }

        // ⓘ রং — লেখা থাকলে আর আগেরটা থেকে আলাদা হলে (খালি = যেমন আছে)
        $colour = mb_substr(trim((string) ($row['colour'] ?? '')), 0, 40);
        if ($colour !== '' && $colour !== trim((string) ($product->variant_label ?? ''))) {
            $out['colour'] = [(string) ($product->variant_label ?? ''), $colour];
        }

        return $out;
    }

    /**
     * পণ্য — কোড ধরে, কোড খালি হলে বারকোড ধরে; না মিললে কারণ।
     *
     * @param  array<string, string>  $row
     */
    private function product(array $row): Product|string
    {
        $code = trim((string) ($row['code'] ?? ''));
        $barcode = trim((string) ($row['barcode'] ?? ''));

        if ($code !== '') {
            return Product::query()->where('code', $code)->first()
                ?? (string) __('inventory::price_file.no_code', ['code' => $code]);
        }

        if ($barcode === '') {
            return (string) __('inventory::price_file.code_or_barcode');
        }

        // ⛔ Excel বারকোডকে সংখ্যা বানালে (8.9E+12) শেষের অঙ্ক হারায় — আন্দাজে অন্য পণ্যে নয়
        if (preg_match('/^\d+(?:[.,]\d+)?E\+\d+$/i', $barcode) === 1) {
            return (string) __('inventory::price_file.barcode_as_number');
        }

        $matches = Product::query()->where('barcode', $barcode)->limit(2)->get();

        return match ($matches->count()) {
            0 => (string) __('inventory::price_file.no_barcode', ['barcode' => $barcode]),
            1 => $matches->first(),
            default => (string) __('inventory::price_file.barcode_many', ['barcode' => $barcode]),
        };
    }

    private static function plain(mixed $n): string
    {
        if ($n === null || $n === '') {
            return '';
        }
        $n = (string) $n;

        return str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n;
    }
}
