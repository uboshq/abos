<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use Carbon\CarbonImmutable;

/**
 * ⭐ আগাম খরচ (cost rollup) — প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬ (SAP CK11/CK40 cost estimate, D365 BOM calculation,
 *   Odoo "compute price from BOM")। এক একক তৈরি মাল বানাতে আজ কত লাগে — নিচ থেকে উপরে:
 *   - কাঁচামাল কেনা হলে তার দর: হাতে মাল থাকলে পরের এককটা যে দরে বেরোবে (FIFO স্তর), নইলে ক্রয়মূল্য।
 *   - কাঁচামাল নিজেই বানানো হলে (সেদিন চালু BOM আছে) তার নিজের আগাম খরচ, যতো স্তর নিচে যায় (সর্বোচ্চ [[MAX_DEPTH]])।
 *   - শ্রম-মেশিন: প্রতিটা ধাপের মিনিট (প্রস্তুতির মিনিট এক ফলনে ভাগ) × কাজের জায়গার হার।
 *   - সহ-পণ্য থাকলে মূল পণ্য কেবল নিজের ভাগ % বহন করে ([[Bom::mainShare()]])।
 *
 * ⭐ দাম বদলালে কী হয় (what-if): কয়েকটা কাঁচামালের নতুন দর দিলে আজ চালু প্রতিটা BOM-এর পুরনো আর নতুন একক খরচ, আর
 *   পরিকল্পিত আদেশে মোট কত বাড়ে-কমে। ⓘ ছাড়া/চলতি আদেশের আদর্শ আটকানো — তাদের খরচ বদলায় না, কেবল গোনা হয়।
 *
 * ⓘ কিছুই লেখে না — কেবল হিসাব; খাতা বা মজুদে হাত নেই। ⛔ ঘুরপাক (ক বানাতে খ, খ বানাতে ক) হলে সেই সারি কেনা দরে, চিহ্নসহ।
 */
final class CostRollup
{
    public const MAX_DEPTH = 10;

    /** @var array<string, array<string, mixed>> এক ডাকে একই BOM দুইবার না গোনা */
    private array $memo = [];

    public function __construct(private readonly CostLayerService $costs) {}

    /**
     * এক একক কেনা মালের দর — নতুন দর দেওয়া থাকলে সেটা, নইলে স্তর, নইলে ক্রয়মূল্য।
     *
     * @param  array<int, string>  $prices
     * @return array{rate: string, source: string}
     */
    public function priceOf(Product $product, array $prices = []): array
    {
        if (array_key_exists((int) $product->id, $prices)) {
            return ['rate' => bcadd((string) $prices[(int) $product->id], '0', 6), 'source' => 'what_if'];
        }

        if (bccomp($this->costs->qtyOnHand($product), '0', 4) > 0) {
            return ['rate' => bcadd($this->costs->costOf($product, '1'), '0', 6), 'source' => 'stock'];
        }

        $price = (string) ($product->purchase_price ?? '0');

        return bccomp($price, '0', 4) > 0
            ? ['rate' => bcadd($price, '0', 6), 'source' => 'purchase']
            : ['rate' => '0.000000', 'source' => 'none'];
    }

    /**
     * ⭐ এক BOM-এর এক একক মূল পণ্যের আগাম খরচ, প্রতিটা সারি আর তার নিচের স্তরসহ।
     *
     * @param  array<int, string>  $prices  পণ্য → নতুন দর (what-if); খালি = আজকের দর
     * @return array<string, mixed>
     */
    public function roll(Bom $bom, array $prices = [], ?string $on = null): array
    {
        $this->memo = [];

        return $this->rollOne($bom, $prices, $on ?? CarbonImmutable::today()->toDateString(), [(int) $bom->product_id], 0);
    }

    /**
     * ⭐ দাম বদলালে — আজ চালু প্রতিটা BOM, যেটার খরচ বদলায়: পুরনো আর নতুন একক খরচ, ফারাক, আর খোলা আদেশে তার ছাপ।
     *
     * @param  array<int, string>  $prices
     * @return list<array<string, mixed>>
     */
    public function whatIf(array $prices, ?string $on = null): array
    {
        $on ??= CarbonImmutable::today()->toDateString();
        if ($prices === []) {
            return [];
        }

        $rows = [];
        foreach (Bom::query()->effectiveOn($on)->with('product')->orderBy('code')->get() as $bom) {
            $now = $this->roll($bom, [], $on);
            $then = $this->roll($bom, $prices, $on);
            $diff = bcsub((string) $then['unit_cost'], (string) $now['unit_cost'], 6);
            if (bccomp($diff, '0', 4) === 0) {
                continue;
            }

            // ⓘ আদেশ শাখার কাগজ, দাম কোম্পানির — খরচের ছাপ গোনা হয় সব শাখার আদেশে
            $open = ProductionOrder::acrossBranches()->where('bom_id', $bom->id)
                ->whereIn('status', [ProductionOrder::PLANNED, ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS])
                ->get(['id', 'status', 'planned_qty', 'made_qty']);
            $planned = $open->where('status', ProductionOrder::PLANNED);
            $plannedQty = $planned->reduce(fn (string $s, ProductionOrder $o) => bcadd($s, (string) $o->planned_qty, 4), '0');

            $rows[] = [
                'bom' => $bom,
                'old' => bcadd((string) $now['unit_cost'], '0', 4),
                'new' => bcadd((string) $then['unit_cost'], '0', 4),
                'diff' => bcadd($diff, '0', 4),
                'percent' => bccomp((string) $now['unit_cost'], '0', 6) > 0 ? bcdiv(bcmul($diff, '100', 6), (string) $now['unit_cost'], 2) : null,
                'planned_orders' => $planned->count(),
                'planned_qty' => $plannedQty,
                'planned_impact' => bcmul($plannedQty, $diff, 2),
                'frozen_orders' => $open->count() - $planned->count(),
            ];
        }

        return $rows;
    }

    /**
     * ⓘ পাতার জন্য গাছটা এক সারিতে — প্রতিটা সারির স্তর (০ = উপরের BOM-এর সরাসরি কাঁচামাল) আর এক একক উপরের মালে কতটা লাগে।
     *
     * @param  array<string, mixed>  $roll
     * @return list<array<string, mixed>>
     */
    public function flatten(array $roll, int $level = 0, string $per = '1'): array
    {
        $out = [];
        foreach ($roll['rows'] as $row) {
            $qty = bcmul((string) $row['qty'], $per, 8);
            $out[] = [...$row, 'level' => $level, 'qty' => $qty, 'value' => bcmul($qty, (string) $row['rate'], 6)];
            if ($row['child'] !== null) {
                $out = [...$out, ...$this->flatten($row['child'], $level + 1, $qty)];
            }
        }

        return $out;
    }

    /**
     * @param  array<int, string>  $prices
     * @param  list<int>  $path  উপরের তৈরি মালগুলো — ঘুরপাক ধরতে
     * @return array<string, mixed>
     */
    private function rollOne(Bom $bom, array $prices, string $on, array $path, int $depth): array
    {
        $key = $bom->id.'|'.$depth.'|'.implode(',', $path);
        if (isset($this->memo[$key])) {
            return $this->memo[$key];
        }

        $bom->loadMissing(['lines.product', 'steps.workCenter', 'product']);
        $yield = bccomp((string) $bom->yield_qty, '0', 4) > 0 ? (string) $bom->yield_qty : '1';
        $rows = [];
        $material = '0';

        foreach ($bom->lines->where('kind', BomLine::INPUT) as $line) {
            $product = $line->product;
            if ($product === null) {
                continue;
            }
            $qty = bcdiv($line->grossQty(), $yield, 8);
            $loop = in_array((int) $product->id, $path, true);
            $sub = $loop || $depth >= self::MAX_DEPTH ? null
                : Bom::query()->where('product_id', $product->id)->effectiveOn($on)->orderByDesc('version')->first();

            if ($sub !== null) {
                $child = $this->rollOne($sub, $prices, $on, [...$path, (int) $product->id], $depth + 1);
                $rate = (string) $child['unit_cost'];
                $source = 'made';
            } else {
                $child = null;
                ['rate' => $rate, 'source' => $source] = $this->priceOf($product, $prices);
            }

            $value = bcmul($qty, $rate, 6);
            $material = bcadd($material, $value, 6);
            $rows[] = ['product' => $product, 'qty' => $qty, 'rate' => $rate, 'value' => $value, 'source' => $source,
                'loop' => $loop, 'child' => $child];
        }

        $steps = [];
        $conversion = '0';
        foreach ($bom->steps as $step) {
            $center = $step->workCenter;
            $minutes = bcdiv(bcadd((string) $step->minutes, (string) $step->setup_minutes, 4), $yield, 6);
            $hourly = bcadd((string) ($center?->labour_rate ?? '0'), (string) ($center?->machine_rate ?? '0'), 6);
            $cost = bcmul(bcdiv($minutes, '60', 8), $hourly, 6);
            $conversion = bcadd($conversion, $cost, 6);
            $steps[] = ['name' => (string) $step->name, 'center' => (string) $center?->code, 'minutes' => $minutes, 'hourly' => $hourly, 'cost' => $cost];
        }

        $total = bcadd($material, $conversion, 6);
        $share = $bom->mainShare();

        return $this->memo[$key] = [
            'bom' => $bom,
            'rows' => $rows,
            'steps' => $steps,
            'material' => $material,
            'conversion' => $conversion,
            'total' => $total,
            'main_share' => $share,
            'unit_cost' => bcdiv(bcmul($total, $share, 8), '100', 6),
        ];
    }
}
