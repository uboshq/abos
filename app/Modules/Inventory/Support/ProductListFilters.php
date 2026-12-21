<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\DateRangeFacet;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\RangeFacet;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\Manufacturer;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\SubCategory;
use App\Modules\MasterData\Models\Tax;
use App\Modules\MasterData\Models\Unit;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * ⭐ পণ্যের তালিকার ছাঁকনি — Ryans-এর ধাঁচে (মালিক, ২০ ডিসেম্বর ২০২৬: "ব্র্যান্ড, ক্যাটাগরি, সাব-ক্যাটাগরি, প্রাইস রেঞ্জ, কালার … কিছুই নাই")।
 *
 * <p>কেন্দ্রীয় ইঞ্জিনেই ([[FilterSet]], ডান পাশের প্যানেল): ভাগ খোলা-বন্ধ, প্রতিটা নামের পাশে কয়টা, "আরও দেখুন", ভাগের ভেতরে খোঁজা।
 * ⓘ নামের তালিকায় কেবল যা এই তালিকার পণ্যে আছে (খালি ভাগ দেখায় না); গুনতি এক কোয়েরিতে (`countAll`)।
 * ⛔ ক্রয়মূল্য কেবল দাম দেখার চাবিতে।
 */
final class ProductListFilters
{
    /**
     * @param  Closure(): Builder  $base
     * @param  list<string>  $skip  যে ভাগ এই তালিকার নিজের আছে (স্টকের তালিকা: স্টক, গুদাম …) — বাদ
     */
    public static function set(Closure $base, bool $maySeeCost, array $skip = []): FilterSet
    {
        $l = fn (string $k) => __('inventory::product_filter.'.$k);

        $facets = [
            (new RangeFacet('sale', $l('sale_price'), function (Builder $q, ?string $min, ?string $max): void {
                if ($min !== null) {
                    $q->where('inv_products.sale_price', '>=', $min);
                }
                if ($max !== null) {
                    $q->where('inv_products.sale_price', '<=', $max);
                }
            }))->look('amber', '৳'),
            $maySeeCost ? (new RangeFacet('cost', $l('purchase_price'), function (Builder $q, ?string $min, ?string $max): void {
                if ($min !== null) {
                    $q->where('inv_products.purchase_price', '>=', $min);
                }
                if ($max !== null) {
                    $q->where('inv_products.purchase_price', '<=', $max);
                }
            }))->look('amber', '৳') : null,
            self::byColumn($base, 'brand', $l('brand'), 'brand_id', Brand::class)?->look('blue', '●'),
            self::byColumn($base, 'category', $l('category'), 'category_id', ProductCategory::class)?->look('violet', '▦'),
            self::byColumn($base, 'sub_category', $l('sub_category'), 'sub_category_id', SubCategory::class)?->look('violet', '▤'),
            self::colours($base, $l('colour')),
            self::byColumn($base, 'maker', $l('manufacturer'), 'manufacturer_id', Manufacturer::class)?->look('teal', '◈'),
            self::byColumn($base, 'uom', $l('uom'), 'unit_id', Unit::class)?->look('slate', '⚖'),
            (new ChoiceFacet('stock', $l('stock'), [
                'in' => ['label' => $l('stock_in'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->whereIn('inv_products.id', self::holding())],
                'out' => ['label' => $l('stock_out'), 'tone' => 'red', 'apply' => fn (Builder $q) => $q->whereNotIn('inv_products.id', self::holding())],
            ]))->look('green', '▣'),
            (new ChoiceFacet('kind', $l('kind'), [
                'imei' => ['label' => 'IMEI', 'apply' => fn (Builder $q) => $q->where('inv_products.track_serial', true)->where('inv_products.serial_kind', 'imei')],
                'serial' => ['label' => $l('kind_serial'), 'apply' => fn (Builder $q) => $q->where('inv_products.track_serial', true)->where(fn ($w) => $w->where('inv_products.serial_kind', '!=', 'imei')->orWhereNull('inv_products.serial_kind'))],
                'plain' => ['label' => $l('kind_plain'), 'apply' => fn (Builder $q) => $q->where(fn ($w) => $w->where('inv_products.track_serial', false)->orWhereNull('inv_products.track_serial'))],
            ]))->look('sky', '#'),
            (new ChoiceFacet('missing', $l('missing'), [
                'barcode' => ['label' => $l('no_barcode'), 'apply' => fn (Builder $q) => $q->where(fn ($w) => $w->whereNull('inv_products.barcode')->orWhere('inv_products.barcode', ''))],
                'price' => ['label' => $l('no_price'), 'apply' => fn (Builder $q) => $q->where(fn ($w) => $w->whereNull('inv_products.sale_price')->orWhere('inv_products.sale_price', '<=', 0))],
                'image' => ['label' => $l('no_image'), 'apply' => fn (Builder $q) => $q->whereNull('inv_products.primary_image_id')],
            ]))->look('red', '!'),
            self::byColumn($base, 'tax', $l('tax'), 'tax_id', Tax::class)?->look('slate', '%'),
            self::warehouses($l('warehouse')),
            (new DateRangeFacet('added', $l('added'), function (Builder $q, ?string $from, ?string $to): void {
                if ($from !== null) {
                    $q->whereDate('inv_products.created_at', '>=', $from);
                }
                if ($to !== null) {
                    $q->whereDate('inv_products.created_at', '<=', $to);
                }
            }, fromKey: 'added_from', toKey: 'added_to'))->look('sky', '📅'),
            (new ChoiceFacet('status', $l('status'), [
                'active' => ['label' => $l('active'), 'tone' => 'green', 'apply' => fn (Builder $q) => $q->where('inv_products.is_active', true)],
                'inactive' => ['label' => $l('inactive'), 'tone' => 'slate', 'apply' => fn (Builder $q) => $q->where('inv_products.is_active', false)],
            ]))->look('slate', '✓'),
            // ⓘ পুরোনো চাবি `inactive=1` — "নিষ্ক্রিয়সহ সব" (বুকমার্ক আর পুরোনো লিংক ভাঙে না); তালিকা নিয়ন্ত্রক নিজে পড়ে ([[ProductController]])
            //   ⛔ নতুন ছাঁকনির কাজে এটা প্যানেল থেকে হারিয়েছিল (Mac run rt21x, ২১ ডিসেম্বর ২০২৬)
            \App\Core\ListFilter\Facets::flag('inactive', $l('with_inactive')),
        ];

        return new FilterSet(array_values(array_filter($facets, fn ($f) => $f !== null && ! in_array($f->key, $skip, true))));
    }

    /**
     * এক কলামের নামের ভাগ — কেবল এই তালিকার পণ্যে যা আছে, নামে সাজানো; গুনতি এক GROUP BY-তে।
     *
     * @param  Closure(): Builder  $base
     * @param  class-string<Model>  $model
     */
    private static function byColumn(Closure $base, string $key, string $label, string $column, string $model): ?ChoiceFacet
    {
        try {
            $ids = $base()->reorder()->toBase()->whereNotNull('inv_products.'.$column)->distinct()->pluck('inv_products.'.$column)->all();
        } catch (Throwable) {
            return null;
        }

        if ($ids === []) {
            return null;
        }

        $options = [];
        foreach ($model::query()->whereIn('id', $ids)->get() as $row) {
            $id = (int) $row->getKey();
            $options[(string) $id] = [
                'label' => (string) (method_exists($row, 'name') ? $row->name() : ($row->name_en ?? $row->name ?? $id)),
                'apply' => fn (Builder $q) => $q->where('inv_products.'.$column, $id),
            ];
        }
        uasort($options, fn ($a, $b) => strcasecmp($a['label'], $b['label']));

        return new ChoiceFacet($key, $label, $options, countAll: fn (Builder $q): array => (clone $q)->reorder()->toBase()->cloneWithout(['columns'])->cloneWithoutBindings(['select'])
            ->selectRaw('inv_products.'.$column.' as k, COUNT(*) as n')->groupBy('inv_products.'.$column)
            ->pluck('n', 'k')->mapWithKeys(fn ($n, $k) => [(string) $k => (int) $n])->all());
    }

    /** রং — রঙের ভ্যারিয়েন্টের নাম (`variant_label`), যেগুলো আছে কেবল সেগুলো */
    private static function colours(Closure $base, string $label): ?ChoiceFacet
    {
        try {
            $names = $base()->reorder()->toBase()->whereNotNull('inv_products.variant_label')->where('inv_products.variant_label', '!=', '')
                ->distinct()->orderBy('inv_products.variant_label')->pluck('inv_products.variant_label')->map(fn ($v) => trim((string) $v))->unique()->values()->all();
        } catch (Throwable) {
            return null;
        }

        if ($names === []) {
            return null;
        }

        $options = [];
        foreach ($names as $name) {
            $options[mb_strtolower($name)] = ['label' => $name, 'apply' => fn (Builder $q) => $q->where('inv_products.variant_label', $name)];
        }

        return (new ChoiceFacet('colour', $label, $options, countAll: fn (Builder $q): array => (clone $q)->reorder()->toBase()->cloneWithout(['columns'])->cloneWithoutBindings(['select'])
            ->selectRaw('LOWER(TRIM(inv_products.variant_label)) as k, COUNT(*) as n')->whereNotNull('inv_products.variant_label')
            ->groupByRaw('LOWER(TRIM(inv_products.variant_label))')->pluck('n', 'k')->mapWithKeys(fn ($n, $k) => [(string) $k => (int) $n])->all()))
            ->look('pink', '◐');
    }

    /** গুদাম — যে গুদামে এই পণ্যের মাল আছে (তাকের যোগ > ০) */
    private static function warehouses(string $label): ?ChoiceFacet
    {
        $options = [];
        foreach (Warehouse::query()->orderBy('name_en')->get() as $w) {
            $id = (int) $w->id;
            $options[(string) $id] = ['label' => (string) $w->name(), 'apply' => fn (Builder $q) => $q->whereIn('inv_products.id', self::holding($id))];
        }

        return count($options) > 1 ? (new ChoiceFacet('warehouse', $label, $options, counted: false))->look('teal', '⌂') : null;
    }

    /** তাকে মাল আছে এমন পণ্যের id — সব গুদাম, বা একটা */
    private static function holding(?int $warehouse = null): \Illuminate\Database\Query\Builder
    {
        return StockMovement::query()->toBase()->select('product_id')
            ->when($warehouse !== null, fn ($q) => $q->where('warehouse_id', $warehouse))
            ->groupBy('product_id')->havingRaw('SUM(floor_change) > 0');
    }
}
