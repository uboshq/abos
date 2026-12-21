<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Dashboard;

use App\Core\Support\Money;
use App\Core\Support\OpenLink;
use App\Modules\Inventory\Models\Product;
use Illuminate\Support\Collection;

/**
 * Stock by brand, the whole book — the inventory dashboard's own bottom section (owner, 20 Dec 2026: "100–500 brands",
 * a big treemap and a sortable list; the small treemap card showed six brands and "Others").
 *
 * Money stays in bcmath strings (cost value, share); only the treemap's geometry is floating point, because it is
 * drawing, not accounting. The layout is squarified (Bruls, Huizing, van Wijk 2000): boxes stay close to squares, so a
 * small brand is still a box with a readable name, not a hairline.
 */
final class BrandBook
{
    /** Top-N choices for the treemap; the rest of the brands become one "Others" box. */
    public const TOPS = [10, 20, 50];

    /** Treemap drawing area (SVG viewBox units) — near the size it is drawn at on a laptop, so 14 units of text read as ~12px. */
    public const W = 720;

    public const H = 420;

    /** Brand colours, light → dark gradient pairs from the dashboard tokens; white text reads on the dark end. */
    public const PAINT = [
        ['6366f1', '4338ca'], ['0ea5e9', '0369a1'], ['10b981', '047857'], ['f59e0b', 'b45309'], ['ec4899', 'be185d'], ['8b5cf6', '6d28d9'],
        ['14b8a6', '0f766e'], ['ef4444', 'b91c1c'], ['3b82f6', '1d4ed8'], ['22c55e', '15803d'], ['f97316', 'c2410c'], ['a855f7', '7e22ce'],
    ];

    public const OTHERS_PAINT = ['94a3b8', '475569'];

    /**
     * One row per brand with stock on hand (no brand = one row of its own), richest first.
     *
     * @param  Collection<int, Product>  $snap
     * @return array{rows: list<array{id: int, name: string, items: int, qty: string, value: string, share: string, paint: int}>, total: string}
     */
    public static function rows(Collection $snap): array
    {
        $snap->loadMissing('brandRow');

        $rows = $snap->filter(fn (Product $p) => bccomp((string) $p->getAttribute('on_hand_qty'), '0', 4) > 0)
            ->groupBy(fn (Product $p) => (int) ($p->brand_id ?? 0))
            ->map(fn (Collection $ps, int $id) => [
                'id' => $id,
                'name' => (string) ($ps->first()->brandRow?->drillLabel() ?? __('inventory::board.w.no_brand')),
                'items' => $ps->count(),
                'qty' => $ps->reduce(fn (string $c, Product $p) => bcadd($c, (string) $p->getAttribute('on_hand_qty'), 4), '0'),
                'value' => $ps->reduce(fn (string $c, Product $p) => bcadd($c, InventoryBoard::valueOf($p, (string) $p->getAttribute('on_hand_qty')), 4), '0'),
            ])
            ->sort(fn (array $a, array $b) => bccomp($b['value'], $a['value'], 4) ?: strcmp($a['name'], $b['name']))
            ->values();

        $total = $rows->reduce(fn (string $c, array $r) => bcadd($c, $r['value'], 4), '0');

        $out = [];
        foreach ($rows as $i => $r) {
            $out[] = $r + [
                'share' => bccomp($total, '0', 4) > 0 ? bcdiv(bcmul($r['value'], '100', 8), $total, 2) : '0.00',
                'paint' => $i,
            ];
        }

        return ['rows' => $out, 'total' => $total];
    }

    /**
     * The top $n brands and one "Others" box, laid out in the W × H area.
     *
     * @param  list<array{id: int, name: string, value: string, share: string, paint: int}>  $rows
     * @return list<array{id: ?int, name: string, value: string, share: string, paint: ?int, count: int, x: float, y: float, w: float, h: float}>
     */
    public static function treemap(array $rows, int $n, string $total): array
    {
        if (bccomp($total, '0', 4) <= 0) {
            return [];
        }

        $boxes = [];
        foreach (array_slice($rows, 0, $n) as $r) {
            if (bccomp($r['value'], '0', 4) > 0) {
                $boxes[] = ['id' => $r['id'], 'name' => $r['name'], 'value' => $r['value'], 'share' => $r['share'], 'paint' => $r['paint'], 'count' => 1];
            }
        }

        $rest = array_slice($rows, $n);
        $restValue = array_reduce($rest, fn (string $c, array $r) => bcadd($c, $r['value'], 4), '0');

        if (bccomp($restValue, '0', 4) > 0) {
            $boxes[] = ['id' => null, 'name' => __('inventory::board.w.others'), 'value' => $restValue,
                'share' => bcdiv(bcmul($restValue, '100', 8), $total, 2), 'paint' => null, 'count' => count($rest)];
        }

        $area = self::W * self::H;
        $sized = array_map(fn (array $b) => $b + ['area' => (float) bcdiv(bcmul($b['value'], (string) $area, 8), $total, 8)], $boxes);
        // ⛔ squarify চায় বড় থেকে ছোট — "অন্যান্য" (বাকি সব ব্র্যান্ডের যোগ) প্রায়ই প্রথম কয়েকটার চেয়েও বড়, শেষে বসলে আগের
        //   ছোট ব্র্যান্ডগুলো চুলের মতো সরু হত (৫০০ ব্র্যান্ডে ২০ নম্বর ৬১:১; Mac run rt21re, ২১ ডিসেম্বর ২০২৬)
        usort($sized, fn (array $a, array $b) => $b['area'] <=> $a['area']);

        return self::squarify($sized, ['x' => 0.0, 'y' => 0.0, 'w' => (float) self::W, 'h' => (float) self::H]);
    }

    /**
     * @param  list<array<string, mixed>>  $items  each with 'area', largest first
     * @param  array{x: float, y: float, w: float, h: float}  $rect
     * @return list<array<string, mixed>>
     */
    private static function squarify(array $items, array $rect): array
    {
        $out = [];
        $row = [];

        while ($items !== []) {
            $side = min($rect['w'], $rect['h']);
            $next = $items[0];

            if ($row === [] || self::worst([...$row, $next], $side) <= self::worst($row, $side)) {
                $row[] = array_shift($items);

                continue;
            }

            [$placed, $rect] = self::place($row, $rect);
            $out = [...$out, ...$placed];
            $row = [];
        }

        if ($row !== []) {
            [$placed] = self::place($row, $rect);
            $out = [...$out, ...$placed];
        }

        return array_map(function (array $b): array {
            unset($b['area']);

            return $b;
        }, $out);
    }

    /** @param  list<array<string, mixed>>  $row */
    private static function worst(array $row, float $side): float
    {
        $areas = array_map(fn (array $b) => max((float) $b['area'], 1e-9), $row);
        $sum = array_sum($areas);

        return max(($side * $side * max($areas)) / ($sum * $sum), ($sum * $sum) / ($side * $side * min($areas)));
    }

    /**
     * @param  list<array<string, mixed>>  $row
     * @param  array{x: float, y: float, w: float, h: float}  $rect
     * @return array{0: list<array<string, mixed>>, 1: array{x: float, y: float, w: float, h: float}}
     */
    private static function place(array $row, array $rect): array
    {
        $sum = array_sum(array_map(fn (array $b) => (float) $b['area'], $row));
        $out = [];

        if ($rect['w'] >= $rect['h']) {
            // a column on the left, as tall as the area
            $colW = $rect['h'] > 0 ? $sum / $rect['h'] : 0.0;
            $y = $rect['y'];
            foreach ($row as $b) {
                $h = $colW > 0 ? (float) $b['area'] / $colW : 0.0;
                $out[] = $b + ['x' => $rect['x'], 'y' => $y, 'w' => $colW, 'h' => $h];
                $y += $h;
            }

            return [$out, ['x' => $rect['x'] + $colW, 'y' => $rect['y'], 'w' => max(0.0, $rect['w'] - $colW), 'h' => $rect['h']]];
        }

        // a row on top, as wide as the area
        $rowH = $rect['w'] > 0 ? $sum / $rect['w'] : 0.0;
        $x = $rect['x'];
        foreach ($row as $b) {
            $w = $rowH > 0 ? (float) $b['area'] / $rowH : 0.0;
            $out[] = $b + ['x' => $x, 'y' => $rect['y'], 'w' => $w, 'h' => $rowH];
            $x += $w;
        }

        return [$out, ['x' => $rect['x'], 'y' => $rect['y'] + $rowH, 'w' => $rect['w'], 'h' => max(0.0, $rect['h'] - $rowH)]];
    }

    /**
     * Where a brand opens: its stock, product by product (the stock position report) when that screen is open for this
     * company; otherwise this dashboard narrowed to the brand. "No brand" has no page of its own.
     */
    public static function href(int $brandId): string
    {
        if ($brandId <= 0) {
            return '';
        }

        $report = OpenLink::of(route('inventory.report.show', ['slug' => 'stock-position', 'brand_id' => $brandId, 'group_by' => 'product']));

        return $report !== '' ? $report : OpenLink::of(route('module.dashboard', ['module' => 'inventory', 'brand' => $brandId]));
    }

    /**
     * Stock value by category — the top six and "Others", for the donut in the freed card slot.
     *
     * @param  Collection<int, Product>  $snap
     * @return list<array{name: string, value: string}>
     */
    public static function byCategory(Collection $snap): array
    {
        $snap->loadMissing('categoryRow');

        $groups = $snap->groupBy(fn (Product $p) => (int) ($p->category_id ?? 0))
            ->map(fn (Collection $ps) => ['name' => (string) ($ps->first()->categoryRow?->drillLabel() ?? __('inventory::board.cat.none')),
                'value' => $ps->reduce(fn (string $c, Product $p) => bcadd($c, InventoryBoard::valueOf($p, (string) $p->getAttribute('on_hand_qty')), 4), '0')])
            ->filter(fn (array $g) => bccomp($g['value'], '0', 4) > 0)
            ->sort(fn (array $a, array $b) => bccomp($b['value'], $a['value'], 4))
            ->values();

        $out = $groups->take(6)->all();
        $rest = $groups->slice(6)->reduce(fn (string $c, array $g) => bcadd($c, $g['value'], 4), '0');

        if (bccomp($rest, '0', 4) > 0) {
            $out[] = ['name' => __('inventory::board.w.others'), 'value' => $rest];
        }

        return $out;
    }

    /** Quantity for the list: whole units without decimals, otherwise up to three places. */
    public static function qty(string $qty): string
    {
        return Money::quantity($qty);
    }
}
