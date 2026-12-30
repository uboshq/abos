<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Core\Contracts\PurchaseProposals;
use App\Core\Contracts\StockDemand;
use App\Core\Contracts\StockSupply;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderMove;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * ⭐ MRP — কী বানাতে আর কী কিনতে হবে (প্রোডাকশন স্যুট ধাপ ৩, ২২ ডিসেম্বর ২০২৬; রেস্টুরেন্টের বাজারের তালিকার বড় রূপ)।
 *
 * ── হিসাবটা (SAP PP / Odoo MRP-এর net requirements) ────────────────────
 *   চাহিদা  = খোলা বিক্রির আদেশে যা দেওয়া বাকি ([[StockDemand]]) + নিচের স্তরে: ওপরের "বানাতে হবে"-র কাঁচামাল
 *             + খোলা উৎপাদন আদেশে যা এখনো দেওয়া বাকি
 *   যোগান  = হাতে মজুদ + খোলা উৎপাদন আদেশে যা আসা বাকি (তৈরি মালে) + খোলা ক্রয় আদেশে যা আসা বাকি ([[StockSupply]])
 *   নিট    = চাহিদা + ন্যূনতম মজুদ (reorder_level) − যোগান; শূন্যের নিচে হলে শূন্য
 *   চালু BOM থাকলে নিট "বানাতে হবে", না থাকলে "কিনতে হবে"।
 *
 * ⭐ কবে (৩০ ডিসেম্বর ২০২৬; SAP MRP-এর requirement date আর planned release date): সবচেয়ে আগের দেওয়ার দিন (বিক্রির আদেশ) বা
 *   আদেশের দিন (উৎপাদন) থেকে স্তরে স্তরে পেছনে — পণ্যের "সরবরাহে দিন" (lead_days) বাদ দিলে শুরু বা অর্ডারের শেষ দিন।
 *   দিন জানা না থাকলে (কেবল ন্যূনতম মজুদ) ফাঁকা — মানে এখনই।
 *
 * ⓘ কয়েক স্তর: আধা-তৈরি মালের নিজের BOM — প্রতিটা পণ্য তার সবচেয়ে নিচের স্তরে একবারই হিসাব হয় (low-level code),
 *   তাই ওপরের সব চাহিদা জমা হওয়ার পরেই তার নিট বের হয়। ⛔ চক্র (ক-এ খ, খ-এ ক) হলে স্তর ২০-এ থামে।
 */
final class MaterialPlan
{
    private const MAX_LEVEL = 20;

    public function __construct(
        private readonly StockService $stock,
        private readonly StockDemand $demand,
        private readonly StockSupply $supply,
        private readonly ProductionOrders $orders,
        private readonly PurchaseProposals $proposals,
    ) {}

    /**
     * @return array{make: list<array<string, mixed>>, buy: list<array<string, mixed>>, total: string}
     */
    public function run(): array
    {
        $boms = $this->activeBoms();
        if ($boms->isEmpty()) {
            return ['make' => [], 'buy' => [], 'total' => '0'];
        }

        $levels = $this->levels($boms);
        $sales = $this->demand->openByProduct();
        $onOrder = $this->supply->onOrderByProduct();
        // ⭐ খোলা ক্রয়-প্রস্তাবও "আসছে" — নাহলে "কিনুন" আবার চাপলে একই ঘাটতির দ্বিতীয় প্রস্তাব হত
        foreach ($this->proposals->proposedByProduct() as $id => $qty) {
            $onOrder[$id] = ['qty' => bcadd((string) ($onOrder[$id]['qty'] ?? '0'), (string) $qty, 6), 'expected_on' => $onOrder[$id]['expected_on'] ?? null];
        }
        [$inProduction, $stillToIssue, $needBy] = $this->openOrders();
        // ⓘ বন্ধ করা BOM-এ চলা খোলা আদেশের কাঁচামাল — কাঁচামালের স্তরে (১) আনা, নাহলে বাকিটা চোখের আড়ালে থাকত
        foreach (array_keys($stillToIssue) as $id) {
            $levels[$id] ??= 1;
        }

        // শুরুর চাহিদা: বিক্রির খোলা আদেশ (কেবল BOM-এর তৈরি মালে আর তার কাঁচামালে) আর খোলা উৎপাদন আদেশের বাকি কাঁচামাল
        $gross = [];
        foreach (array_keys($levels) as $id) {
            $gross[$id] = (string) ($sales[$id]['qty'] ?? '0');
            $needBy[$id] = self::earlier($needBy[$id] ?? null, $sales[$id]['due_on'] ?? null);
        }
        foreach ($stillToIssue as $id => $qty) {
            $gross[$id] = bcadd($gross[$id] ?? '0', $qty, 6);
        }

        $products = Product::query()->whereIn('id', array_keys($levels))->with('unit')->get()->keyBy('id');
        $make = [];
        $buy = [];
        $total = '0';

        for ($level = 0; $level <= max($levels); $level++) {
            foreach (array_keys(array_filter($levels, fn (int $l) => $l === $level)) as $id) {
                $product = $products[$id] ?? null;
                if ($product === null) {
                    continue;
                }

                $bom = $boms->get($id);
                $min = (string) ($product->reorder_level ?? '0');
                $onHand = $this->stock->availableQty($product);
                $coming = bcadd((string) ($inProduction[$id] ?? '0'), (string) ($onOrder[$id]['qty'] ?? '0'), 6);
                $need = bcadd($gross[$id] ?? '0', $min, 6);
                $net = bcsub($need, bcadd($onHand, $coming, 6), 6);
                $net = bccomp($net, '0', 6) > 0 ? $net : '0';

                // কবে লাগবে, আর তার জন্য কবের মধ্যে শুরু বা অর্ডার
                $due = bccomp($net, '0', 6) > 0 ? ($needBy[$id] ?? null) : null;
                $startBy = $due === null ? null : CarbonImmutable::parse($due)->subDays((int) ($product->lead_days ?? 0))->toDateString();

                $row = ['need_by' => $due, 'start_by' => $startBy, 'late' => $startBy !== null && $startBy < now()->toDateString(), 'product' => $product, 'demand' => $gross[$id] ?? '0', 'min' => $min, 'on_hand' => $onHand, 'coming' => $coming, 'net' => $net];

                if ($bom !== null) {
                    $make[] = $row + ['bom' => $bom, 'sales' => (string) ($sales[$id]['qty'] ?? '0')];

                    if (bccomp($net, '0', 6) > 0) {
                        $factor = bcdiv($net, (string) $bom->yield_qty, 8);
                        foreach ($bom->lines as $line) {
                            if ($line->kind !== BomLine::INPUT) {
                                continue;
                            }
                            $cid = (int) $line->product_id;
                            $gross[$cid] = bcadd($gross[$cid] ?? '0', bcmul($line->grossQty(), $factor, 6), 6);
                            $needBy[$cid] = self::earlier($needBy[$cid] ?? null, $startBy);
                        }
                    }

                    continue;
                }

                $rate = (string) ($product->purchase_price ?? '0');
                $cost = bcmul($net, $rate, 4);
                $total = bcadd($total, $cost, 4);
                $buy[] = $row + ['rate' => $rate, 'cost' => $cost];
            }
        }

        // যা করতেই হবে আগে
        $first = fn (array $a, array $b): int => (bccomp($b['net'], '0', 6) > 0) <=> (bccomp($a['net'], '0', 6) > 0);
        usort($make, $first);
        usort($buy, fn (array $a, array $b): int => $first($a, $b) ?: bccomp($b['cost'], $a['cost'], 4));

        return ['make' => $make, 'buy' => $buy, 'total' => $total];
    }

    /** @return Collection<int, Bom> তৈরি পণ্য ধরে চালু BOM — একাধিক চালু থাকলে সবচেয়ে নতুনটা */
    public function activeBoms(): Collection
    {
        // ⓘ আজ কার্যকর সংস্করণ (ECO-র কার্যকর তারিখ) — সামনে চালু হবে এমনটা আজকের হিসাবে নয়
        return Bom::query()->effectiveOn(now()->toDateString())->where('purpose', Bom::MAKE)->whereHas('inputs')->with('lines')->orderBy('id')->get()->keyBy('product_id');
    }

    /**
     * প্রতিটা পণ্যের সবচেয়ে নিচের স্তর — তৈরি মাল ০, তার কাঁচামাল ১, ...
     *
     * @param  Collection<int, Bom>  $boms
     * @return array<int, int>
     */
    private function levels(Collection $boms): array
    {
        $levels = [];
        foreach ($boms->keys() as $id) {
            $levels[(int) $id] = 0;
        }

        for ($pass = 0; $pass < self::MAX_LEVEL; $pass++) {
            $moved = false;
            foreach ($boms as $productId => $bom) {
                if (! isset($levels[(int) $productId])) {
                    continue;
                }
                foreach ($bom->lines as $line) {
                    if ($line->kind !== BomLine::INPUT) {
                        continue;
                    }
                    $cid = (int) $line->product_id;
                    $want = min(self::MAX_LEVEL, $levels[(int) $productId] + 1);
                    if (($levels[$cid] ?? -1) < $want) {
                        $levels[$cid] = $want;
                        $moved = true;
                    }
                }
            }
            if (! $moved) {
                break;
            }
        }

        return $levels;
    }

    /**
     * খোলা উৎপাদন আদেশ — তৈরি মালে কত আসা বাকি, আর কাঁচামালে কত দেওয়া বাকি।
     *
     * @return array{0: array<int, string>, 1: array<int, string>, 2: array<int, ?string>} তৃতীয়টা: কাঁচামাল সবচেয়ে আগে কবে লাগবে
     */
    private function openOrders(): array
    {
        $coming = [];
        $toIssue = [];
        $needBy = [];

        $open = ProductionOrder::query()
            ->whereIn('status', [ProductionOrder::PLANNED, ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS])
            ->with(['moves' => fn ($q) => $q->whereIn('kind', [ProductionOrderMove::ISSUE, ProductionOrderMove::RETURN])])
            ->get();

        foreach ($open as $order) {
            $left = bcsub((string) $order->planned_qty, (string) $order->made_qty, 6);
            if (bccomp($left, '0', 6) > 0) {
                $coming[(int) $order->product_id] = bcadd($coming[(int) $order->product_id] ?? '0', $left, 6);
            }

            $issued = [];
            foreach ($order->moves as $move) {
                $sign = $move->kind === ProductionOrderMove::RETURN ? '-1' : '1';
                $issued[(int) $move->product_id] = bcadd($issued[(int) $move->product_id] ?? '0', bcmul((string) $move->qty, $sign, 6), 6);
            }

            foreach ($this->orders->needs($order) as $need) {
                $id = (int) $need['line']->product_id;
                $rest = bcsub($need['qty'], $issued[$id] ?? '0', 6);
                // ⓘ বিকল্প যা গেছে তা মূলটার এককে — নাহলে দেওয়া হয়ে যাওয়া মাল আবার কেনার তালিকায় উঠত
                $subId = (int) $need['line']->substitute_product_id;
                if ($subId !== 0) {
                    $rest = bcsub($rest, $need['line']->inMainUnits($issued[$subId] ?? '0'), 6);
                }
                if (bccomp($rest, '0', 4) > 0) {
                    $toIssue[$id] = bcadd($toIssue[$id] ?? '0', $rest, 6);
                    $needBy[$id] = self::earlier($needBy[$id] ?? null, $order->planned_on?->toDateString());
                }
            }
        }

        return [$coming, $toIssue, $needBy];
    }

    private static function earlier(?string $a, ?string $b): ?string
    {
        return $a === null || ($b !== null && $b < $a) ? $b : $a;
    }
}
