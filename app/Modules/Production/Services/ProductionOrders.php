<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DateFormat;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\BatchService;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\QualityInspectionService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionFloorRun;
use App\Modules\Production\Models\ProductionJobWork;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderLot;
use App\Modules\Production\Models\ProductionOrderMove;
use App\Modules\Production\Models\ProductionOrderTime;
use App\Modules\Production\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * উৎপাদন আদেশ — পরিকল্পনা থেকে বন্ধ পর্যন্ত (প্রোডাকশন স্যুট ধাপ ১, মালিক ২২ ডিসেম্বর ২০২৬)।
 *
 * ── খাতায় কী যায় (IAS 2) ─────────────────────────────────────────────
 *   কাঁচামাল দেওয়া:  চলতি কাজ (১১২২) ডেবিট / মজুদ (১১২০) ক্রেডিট — দর FIFO/গড় স্তর থেকে, লট ধরে
 *   ফেরত কাঁচামাল:   উল্টো, যে দরে বেরিয়েছিল সেই গড় দরে
 *   শ্রম ও মেশিন:    চলতি কাজ (১১২২) ডেবিট / শোষিত শ্রম ও উপরিখরচ (৫১৫৬) ক্রেডিট — কাজের জায়গার ঘণ্টার হারে (ধাপ ৪)
 *   তৈরি মাল গ্রহণ:  মজুদ (১১২০) ডেবিট / চলতি কাজ (১১২২) ক্রেডিট — দর = ছাড়ার সময় আটকানো আদর্শ একক খরচ (ধাপ ৪);
 *                    আদর্শ ছাড়া পুরনো আদেশে আগের মতো: দেওয়া খরচ ÷ পরিকল্পিত পরিমাণ, শেষ গ্রহণে বাকি সবটা
 *   বন্ধ:            চলতি কাজে যা থাকে তিন ভাগে — দাম (৫১৫৫), কাঁচামালের পরিমাণ (৫১৫৭), শ্রম-মেশিন (৫১৫৮);
 *                    আদর্শ না থাকলে পুরোটা ৫১৫৫-এ
 * ⓘ মজুদ আর খরচের স্তর রেস্টুরেন্টের রান্নার একই পথে ([[\App\Modules\Restaurant\Services\ProductionService]]) — নতুন কোনো
 *   স্টকের অঙ্ক নেই। প্রতিটা চলাচল এক লেনদেনে: মজুদ, স্তর, খাতা একসাথে, নয়তো কিছুই না।
 */
final class ProductionOrders
{
    /** গ্রহণে পরিকল্পনার ওপরে কত শতাংশ পর্যন্ত — ডিফল্ট; কোম্পানির সেটিং আর আদেশের নিজের ঘর আগে ([[overReceiptPercent()]]) */
    public const OVER_RECEIPT_PERCENT = 10;

    public const OVER_RECEIPT_MAX = 50;

    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly StockService $stock,
        private readonly CostLayerService $costs,
        private readonly PostingEngine $posting,
    ) {}

    /** @param array{bom_id: int, warehouse_id: int, planned_qty: string, planned_on?: string, note?: string|null} $data */
    public function plan(array $data): ProductionOrder
    {
        $bom = Bom::query()->with('inputs')->findOrFail($data['bom_id']);

        if (! $bom->is_active || $bom->inputs->isEmpty()) {
            throw ValidationException::withMessages(['bom_id' => __('production::message.bom_not_usable')]);
        }

        if (bccomp((string) $data['planned_qty'], '0', 4) <= 0) {
            throw ValidationException::withMessages(['planned_qty' => __('production::message.qty_positive')]);
        }

        // ⭐ কার্যকর তারিখ (ECO, ২৩ ডিসেম্বর ২০২৬) — আদেশের দিনে এই সংস্করণ চালু থাকতে হবে; নইলে সেদিনের সংস্করণটা বলে দেওয়া
        $day = (string) ($data['planned_on'] ?? now()->toDateString());
        if (! $bom->effectiveOn($day)) {
            $right = Bom::query()->where('code', $bom->code)->effectiveOn(CarbonImmutable::parse($day)->toDateString())->orderByDesc('version')->first();
            throw ValidationException::withMessages(['bom_id' => __('production::message.bom_not_effective', [
                'day' => DateFormat::format($day), 'version' => $right !== null ? 'v'.$right->version : '—'])]);
        }

        return ProductionOrder::query()->create([
            'company_id' => CompanyContext::id(),
            'branch_id' => CompanyContext::branchId(),
            'document_no' => $this->numbers->next(ProductionOrder::NUMBER_SERIES),
            'bom_id' => $bom->id,
            'product_id' => $bom->product_id,
            'warehouse_id' => $data['warehouse_id'],
            'planned_on' => $data['planned_on'] ?? now()->toDateString(),
            'planned_qty' => $data['planned_qty'],
            'status' => ProductionOrder::PLANNED,
            'kind' => $bom->purpose === Bom::REWORK ? ProductionOrder::KIND_REWORK : ProductionOrder::KIND_MAKE,
            'note' => $data['note'] ?? null,
            // ⓘ ফাঁকা = কোম্পানির সেটিং ([[overReceiptPercent()]])
            'over_receipt_percent' => isset($data['over_receipt_percent']) && $data['over_receipt_percent'] !== '' ? max(0, min(self::OVER_RECEIPT_MAX, (int) $data['over_receipt_percent'])) : null,
            'created_by' => auth()->id(),
        ]);
    }

    /** ⭐ আদেশ ছাড়ার সই — Production module.php-এর `approvals`-এ ([[release()]]) */
    public const RELEASE_ACTION = 'order_release';

    /**
     * ⭐ ছাড়া — আদর্শ খরচ আটকে কারখানায় পাঠানো। অনুমোদনের ছক চালু থাকলে (আদর্শ খরচের অঙ্ক ধরে, SAP-এর release with status
     *   check / D365-এর production order approval) সই না পড়া পর্যন্ত পরিকল্পিতই থাকে; ছক নেই বা বন্ধ = সাথে সাথে ছাড়া।
     *   ⓘ অপেক্ষার সময় আবার "ছাড়ুন" চাপলে দ্বিতীয় অনুরোধ নয়। "না" হলে পরিকল্পিত থাকে, আবার চাওয়া চলে।
     */
    public function release(ProductionOrder $order): ProductionOrder
    {
        return DB::transaction(function () use ($order): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::PLANNED]);
            $engine = app(ApprovalEngine::class);

            if ($engine->latestFor($order, self::RELEASE_ACTION)?->status === Approval::PENDING) {
                throw ValidationException::withMessages(['status' => __('production::message.release_waiting', ['no' => $order->document_no])]);
            }

            $standard = $this->standard($order);
            $approval = $engine->request(
                document: $order,
                module: 'production',
                action: self::RELEASE_ACTION,
                amount: bcadd(bcadd((string) $standard['material'], (string) $standard['conversion'], 4), '0', 2),
                reason: $order->document_no.' · '.$order->product?->name().' · '.Money::quantity((string) $order->planned_qty, 3),
            );
            if ($approval !== null) {
                return $order;
            }

            return $this->doRelease($order);
        });
    }

    /** ⭐ শেষ সই পড়লে ছাড়া — তখনকার আদর্শে; পরিকল্পিত ছাড়া অন্য অবস্থার আদেশে কিছু নয় ([[ApplyTheSignedRelease]]) */
    public function applySignedRelease(Approval $approval): void
    {
        if ($approval->status !== Approval::APPROVED) {
            return;
        }

        DB::transaction(function () use ($approval): void {
            $order = ProductionOrder::acrossBranches()->whereKey($approval->approvable_id)->lockForUpdate()->first();
            if ($order !== null && $order->status === ProductionOrder::PLANNED) {
                $this->doRelease($order);
            }
        });
    }

    /** ⓘ ছাড়ার সই চাওয়া হয়েছে, এখনো পড়েনি — পাতায় বোতামের বদলে "সইয়ের অপেক্ষায়" */
    public function releaseWaiting(ProductionOrder $order): bool
    {
        return $order->status === ProductionOrder::PLANNED
            && app(ApprovalEngine::class)->latestFor($order, self::RELEASE_ACTION)?->status === Approval::PENDING;
    }

    private function doRelease(ProductionOrder $order): ProductionOrder
    {
        $order->forceFill(['status' => ProductionOrder::RELEASED, 'standard' => $this->standard($order), 'released_at' => now()])->save();

        return $order;
    }

    /**
     * BOM ধরে কত কাঁচামাল লাগে — অপচয় সহ, পরিকল্পিত পরিমাণের জন্য।
     *
     * @return list<array{line: BomLine, qty: string}>
     */
    public function needs(ProductionOrder $order, ?string $forQty = null): array
    {
        $bom = $order->bom()->with(['inputs.product', 'inputs.substitute'])->firstOrFail();
        $factor = bcdiv($forQty ?? (string) $order->planned_qty, (string) $bom->yield_qty, 8);

        return $bom->inputs
            ->map(fn (BomLine $line): array => ['line' => $line, 'qty' => bcmul($line->grossQty(), $factor, 4)])
            ->filter(fn (array $need): bool => bccomp($need['qty'], '0', 4) > 0)
            ->values()
            ->all();
    }

    /**
     * কাঁচামাল দেওয়া — মজুদ থেকে চলতি কাজে। ফাঁকা $lines মানে BOM-এর পুরো দরকার।
     *
     * @param  array<int, string>|null  $lines  product_id => qty
     */
    public function issue(ProductionOrder $order, ?array $lines = null, ?string $on = null): ProductionOrder
    {
        $this->assertStatus($order, [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS]);
        $lines ??= collect($this->needs($order))->mapWithKeys(fn (array $n): array => [(int) $n['line']->product_id => $n['qty']])->all();
        $date = Carbon::parse($on ?? now());

        return DB::transaction(function () use ($order, $lines, $date): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS]);
            $warehouse = $this->warehouse($order);
            $total = '0';

            foreach ($lines as $productId => $qty) {
                if (bccomp((string) $qty, '0', 4) <= 0) {
                    continue;
                }

                $product = Product::query()->findOrFail($productId);
                $available = $this->stock->availableQty($product, $warehouse);

                if (bccomp($available, (string) $qty, 4) < 0) {
                    throw ValidationException::withMessages(['lines' => __('production::message.not_enough', [
                        'product' => $product->name(), 'available' => rtrim(rtrim($available, '0'), '.'),
                    ])]);
                }

                $out = $this->stock->issue(product: $product, warehouse: $warehouse, sourceType: ProductionOrder::STOCK_SOURCE,
                    sourceId: $order->id, qty: (string) $qty, date: $date, documentNo: $order->document_no);

                $cost = '0';
                foreach ($out as $movement) {
                    $part = $this->costs->issue(product: $product, qty: bcmul((string) $movement->floor_change, '-1', 4),
                        sourceType: ProductionOrder::STOCK_SOURCE, sourceId: $order->id, documentNo: $order->document_no, date: $date,
                        batch: $movement->batch_id === null ? null : Batch::query()->find($movement->batch_id));
                    $cost = bcadd($cost, $part['cost'], 4);
                }

                $move = ProductionOrderMove::query()->create(['order_id' => $order->id, 'product_id' => $product->id,
                    'kind' => ProductionOrderMove::ISSUE, 'qty' => $qty, 'cost' => $cost, 'moved_on' => $date->toDateString(), 'created_by' => auth()->id()]);
                // ⭐ লটের বংশলতিকা — মজুদ FEFO-তে যে লট দিল, ঠিক সেগুলোই (এক লাইন কয়েক লটে ভাঙতে পারে)
                foreach ($out as $movement) {
                    if ($movement->batch_id !== null) {
                        ProductionOrderLot::query()->create(['order_id' => $order->id, 'move_id' => $move->id, 'direction' => ProductionOrderLot::IN,
                            'product_id' => $product->id, 'batch_id' => $movement->batch_id, 'qty' => bcmul((string) $movement->floor_change, '-1', 4)]);
                    }
                }
                // ⓘ প্রতিটা চলাচল খাতায় নিজের উৎসে — এক উৎসে খাতা একবারই খোলে ([[PostingEngine]])
                $this->post($order, (int) $move->id, $date, StandardChart::WORK_IN_PROGRESS, StandardChart::INVENTORY, $cost, 'issue');
                $total = bcadd($total, $cost, 4);
            }

            if (bccomp($total, '0', 4) <= 0) {
                throw ValidationException::withMessages(['lines' => __('production::message.nothing_issued')]);
            }

            $order->forceFill(['material_cost' => bcadd((string) $order->material_cost, $total, 4), 'status' => ProductionOrder::IN_PROGRESS])->save();

            return $order->fresh();
        });
    }

    /**
     * মেঝেতে কোন কাঁচামাল কত আছে — দেওয়া − ফেরত, লট ধরে (লট না-ধরা পণ্যে `batch` null)। ফেরতের ঘরগুলো এখান থেকেই।
     *
     * @return list<array{product: Product, batch: ?Batch, qty: string}>
     */
    public function onTheFloor(ProductionOrder $order): array
    {
        $net = [];
        foreach ($order->moves()->with('product')->whereIn('kind', [ProductionOrderMove::ISSUE, ProductionOrderMove::RETURN])->orderBy('id')->get() as $move) {
            $id = (int) $move->product_id;
            $net[$id] ??= ['product' => $move->product, 'qty' => '0', 'lots' => []];
            $net[$id]['qty'] = bcadd($net[$id]['qty'], $move->kind === ProductionOrderMove::RETURN ? bcmul((string) $move->qty, '-1', 4) : (string) $move->qty, 4);
        }

        foreach ($order->lots()->with('batch')->whereIn('direction', [ProductionOrderLot::IN, ProductionOrderLot::BACK])->orderBy('id')->get() as $lot) {
            $id = (int) $lot->product_id;
            if (! isset($net[$id]) || $lot->batch === null) {
                continue;
            }
            $net[$id]['lots'][$lot->batch_id] ??= ['batch' => $lot->batch, 'qty' => '0'];
            $net[$id]['lots'][$lot->batch_id]['qty'] = bcadd($net[$id]['lots'][$lot->batch_id]['qty'],
                $lot->direction === ProductionOrderLot::BACK ? bcmul((string) $lot->qty, '-1', 4) : (string) $lot->qty, 4);
        }

        $rows = [];
        foreach ($net as $row) {
            $plain = $row['qty'];
            foreach ($row['lots'] as $lot) {
                $plain = bcsub($plain, $lot['qty'], 4);
                if (bccomp($lot['qty'], '0', 4) > 0) {
                    $rows[] = ['product' => $row['product'], 'batch' => $lot['batch'], 'qty' => $lot['qty']];
                }
            }
            if (bccomp($plain, '0', 4) > 0) {
                $rows[] = ['product' => $row['product'], 'batch' => null, 'qty' => $plain];
            }
        }

        return $rows;
    }

    /**
     * ⭐ কাঁচামাল ফেরত — মেঝেতে যা বেঁচে গেল তা গুদামে, চলতি কাজ থেকে (Dr ১১২০ / Cr ১১২২), যে দরে বেরিয়েছিল তার গড়ে
     *   (৩০ ডিসেম্বর ২০২৬; SAP-এর movement 262, D365-এর negative picking list)। ⓘ মাথার নথি আর রিপোর্ট শুরু থেকেই ফেরত ধরত,
     *   কিন্তু ফেরত লেখার পথ ছিল না — বাড়তি মাল গুদামে ফিরলেও খাতায় ফিরত না, বন্ধে ক্ষতি হয়ে যেত।
     * ⛔ মেঝেতে ওই লটের যতটা আছে তার বেশি নয়, আর দেওয়ার দিনের আগে নয়। সবটা ফিরলে (কিছু বানানো হয়নি) আদেশ আবার "ছাড়া" —
     *   তখন বাতিলও করা যায়।
     *
     * @param  list<array{product_id: int, batch_id: ?int, qty: string}>  $lines
     */
    public function returnMaterials(ProductionOrder $order, array $lines, ?string $note = null, ?string $on = null): ProductionOrder
    {
        $lines = array_values(array_filter($lines, fn (array $l): bool => bccomp($l['qty'], '0', 4) > 0));
        if ($lines === []) {
            throw ValidationException::withMessages(['back' => __('production::message.nothing_returned')]);
        }

        $date = Carbon::parse($on ?? now());

        return DB::transaction(function () use ($order, $lines, $note, $date): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::IN_PROGRESS, ProductionOrder::DONE]);
            $warehouse = $this->warehouse($order);
            $total = '0';

            foreach ($lines as $line) {
                $row = collect($this->onTheFloor($order))->first(fn (array $r): bool => (int) $r['product']->id === $line['product_id']
                    && ($r['batch'] === null ? null : (int) $r['batch']->id) === $line['batch_id']);

                if ($row === null || bccomp($line['qty'], $row['qty'], 4) > 0) {
                    throw ValidationException::withMessages(['back' => __('production::message.return_too_much', [
                        'product' => $row['product'] ?? null ? $row['product']->name() : '#'.$line['product_id'],
                        'left' => rtrim(rtrim($row['qty'] ?? '0', '0'), '.') ?: '0',
                    ])]);
                }

                $moves = $order->moves()->where('product_id', $line['product_id'])->whereIn('kind', [ProductionOrderMove::ISSUE, ProductionOrderMove::RETURN])->get();
                if ($date->toDateString() < $moves->where('kind', ProductionOrderMove::ISSUE)->min(fn (ProductionOrderMove $m) => Carbon::parse($m->moved_on)->toDateString())) {
                    throw ValidationException::withMessages(['on' => __('production::message.return_before_issue', ['product' => $row['product']->name()])]);
                }

                // যে দরে বেরিয়েছিল তার গড় — সবটা ফিরলে বাকি সবটা, যাতে পয়সা চলতি কাজে না থেকে যায়
                $net = fn (string $field): string => $moves->reduce(fn (string $s, ProductionOrderMove $m) => $m->kind === ProductionOrderMove::RETURN
                    ? bcsub($s, (string) $m->{$field}, 4) : bcadd($s, (string) $m->{$field}, 4), '0');
                $left = $net('qty');
                $cost = bccomp($line['qty'], $left, 4) === 0 ? $net('cost') : bcdiv(bcmul($net('cost'), $line['qty'], 8), $left, 4);

                $this->stock->move(product: $row['product'], warehouse: $warehouse, sourceType: ProductionOrder::STOCK_SOURCE, sourceId: $order->id,
                    floor: $line['qty'], date: $date, documentNo: $order->document_no, batch: $row['batch']);
                foreach (self::layers($cost, $line['qty']) as [$layerQty, $layerCost]) {
                    $this->costs->receive(product: $row['product'], qty: $layerQty, unitCost: $layerCost, sourceType: ProductionOrder::STOCK_SOURCE,
                        sourceId: $order->id, documentNo: $order->document_no, date: $date, batch: $row['batch']);
                }

                $move = ProductionOrderMove::query()->create(['order_id' => $order->id, 'product_id' => $line['product_id'], 'kind' => ProductionOrderMove::RETURN,
                    'qty' => $line['qty'], 'cost' => $cost, 'moved_on' => $date->toDateString(),
                    'note' => $note === null ? null : mb_substr(trim($note), 0, 200), 'created_by' => auth()->id()]);
                if ($row['batch'] !== null) {
                    ProductionOrderLot::query()->create(['order_id' => $order->id, 'move_id' => $move->id, 'direction' => ProductionOrderLot::BACK,
                        'product_id' => $line['product_id'], 'batch_id' => $row['batch']->id, 'qty' => $line['qty']]);
                }
                if (bccomp($cost, '0', 4) > 0) {
                    $this->post($order, (int) $move->id, $date, StandardChart::INVENTORY, StandardChart::WORK_IN_PROGRESS, $cost, 'return');
                }
                $total = bcadd($total, $cost, 4);
            }

            $order->forceFill(['material_cost' => bcsub((string) $order->material_cost, $total, 4)])->save();

            if ($this->onTheFloor($order) === [] && $this->nothingElseHappened($order)) {
                $order->forceFill(['status' => ProductionOrder::RELEASED])->save();
            }

            return $order->fresh();
        });
    }

    /** কাঁচামাল দেওয়া-ফেরত ছাড়া আদেশে আর কিছু হয়নি — গ্রহণ, নষ্ট, সময়, বাইরের কাজ, কিছুই না */
    private function nothingElseHappened(ProductionOrder $order): bool
    {
        return bccomp((string) $order->made_qty, '0', 4) === 0
            && bccomp((string) $order->material_cost, '0', 4) === 0
            && bccomp((string) $order->conversion_cost, '0', 4) === 0
            && ! $order->moves()->whereNotIn('kind', [ProductionOrderMove::ISSUE, ProductionOrderMove::RETURN])->exists()
            && ! $order->jobWorks()->exists();
    }

    /**
     * ⭐ গুদামে আছে কি না — এখনো দেওয়া বাকি যা, আদেশের গুদামে তা না থাকলে কত কম (SAP-এর material availability check)।
     *   ⓘ আটকায় না, বলে: মাল পথে থাকতে পারে, আর বিকল্পও থাকতে পারে।
     *
     * @param  list<array{product: mixed, left: string}>  $rows
     * @return array<int, array{on_hand: string, short: string}>
     */
    public function availability(ProductionOrder $order, array $rows): array
    {
        $warehouse = $this->warehouse($order);
        $out = [];
        foreach ($rows as $row) {
            $onHand = $this->stock->availableQty($row['product'], $warehouse);
            $short = bcsub($row['left'], $onHand, 4);
            $out[(int) $row['product']->id] = ['on_hand' => $onHand, 'short' => bccomp($short, '0', 4) > 0 ? $short : '0'];
        }

        return $out;
    }

    /**
     * তৈরি মাল গ্রহণ — চলতি কাজ থেকে মজুদে। দর: দেওয়া খরচ ÷ পরিকল্পিত পরিমাণ (শেষ গ্রহণে বাকি সবটা, যাতে পয়সা না হারায়)।
     */
    public function receive(ProductionOrder $order, string $qty, ?string $on = null, ?string $expiry = null): ProductionOrder
    {
        // ⓘ অবস্থার পাহারা receiveMade()-এ (backflush-এ ছাড়া আদেশও চলে); পরিদর্শনের আটক দুই পথেই আগে
        // ⛔ পরিদর্শন-বিন্দুর শেষ পরিদর্শন নেই বা ফেল — নষ্ট হতে পারে এমন মাল মজুদে নয় ([[InProcessChecks::holds()]])
        $held = app(InProcessChecks::class)->holds($order);
        if ($held !== []) {
            throw ValidationException::withMessages(['qty' => __('production::message.qc_held', ['steps' => implode(', ', $held)])]);
        }

        if (bccomp($qty, '0', 4) <= 0) {
            throw ValidationException::withMessages(['qty' => __('production::message.qty_positive')]);
        }

        /*
         * ⭐ Backflush (দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬; SAP-এর backflush / Odoo-র "consume on produce") — BOM-এ চালু থাকলে
         *   আগে কাঁচামাল কাটে, তারপর গ্রহণ, একটাই লেনদেনে: মজুদ কম থাকলে কিছুই নড়ে না। ⓘ কতটা: এই গ্রহণের পরিমাণের জন্য
         *   BOM যা বলে, কিন্তু যা দেওয়া বাকি তার বেশি নয় — হাতে আগে দেওয়া কাঁচামাল দুবার কাটে না। লট মজুদের FEFO-তে।
         */
        if ((bool) $order->bom()->value('backflush')) {
            return DB::transaction(function () use ($order, $qty, $on, $expiry): ProductionOrder {
                $this->assertStatus($this->locked($order), [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS]);
                $lines = $this->backflushLines($order, $qty);

                if ($lines !== []) {
                    $order = $this->issue($order, $lines, $on);
                }

                return $this->receiveMade($order->fresh(), $qty, $on, $expiry);
            });
        }

        return $this->receiveMade($order, $qty, $on, $expiry);
    }

    /**
     * Backflush-এ কতটা কাটবে — এই গ্রহণের জন্য BOM-এর দরকার, যা এখনো দেওয়া বাকি তার মধ্যে।
     *
     * @return array<int, string> product_id => qty
     */
    public function backflushLines(ProductionOrder $order, string $qty): array
    {
        $left = collect($this->materialRows($order))->mapWithKeys(fn (array $r) => [(int) $r['product']->id => $r['left']]);
        $lines = [];

        foreach ($this->needs($order, $qty) as $need) {
            $productId = (int) $need['line']->product_id;
            $take = bccomp($need['qty'], (string) ($left[$productId] ?? '0'), 4) > 0 ? (string) ($left[$productId] ?? '0') : $need['qty'];

            if (bccomp($take, '0', 4) > 0) {
                $lines[$productId] = $take;
            }
        }

        return $lines;
    }

    private function receiveMade(ProductionOrder $order, string $qty, ?string $on, ?string $expiry): ProductionOrder
    {
        $this->assertStatus($order, [ProductionOrder::IN_PROGRESS]);
        $date = Carbon::parse($on ?? now());

        return DB::transaction(function () use ($order, $qty, $date, $expiry): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::IN_PROGRESS]);
            $warehouse = $this->warehouse($order);
            $madeAfter = bcadd((string) $order->made_qty, $qty, 4);
            /*
             * ⛔ পরিকল্পনার ছাদ — আগে ছিল না (ব্যবসার নিয়ম ভাঙার খোঁজ, ২৩ ডিসেম্বর ২০২৬): আদর্শ খরচে প্রতিটা গ্রহণ "আদর্শ × পরিমাণ"
             *   দরে মজুদে তোলে, তাই ১০-এর আদেশে এক গ্রহণেই ১০,০০০ একক উঠত — ভূতের মাল, চলতি কাজ ঋণাত্মক। ⓘ ফলন একটু বেশি হয়
             *   (SAP-এর over-delivery tolerance), তাই পরিকল্পনার ওপরে OVER_RECEIPT_PERCENT% পর্যন্ত; বেশি হলে আগে আদেশের পরিমাণ বাড়ান।
             */
            $ceiling = $this->receiptCeiling($order, (string) $order->planned_qty);
            if (bccomp($madeAfter, $ceiling, 4) > 0) {
                throw ValidationException::withMessages(['qty' => __('production::message.over_planned', [
                    'left' => rtrim(rtrim(bcsub($ceiling, (string) $order->made_qty, 4), '0'), '.') ?: '0',
                    'planned' => rtrim(rtrim((string) $order->planned_qty, '0'), '.'), 'percent' => $this->overReceiptPercent($order),
                ])]);
            }
            $last = bccomp($madeAfter, (string) $order->planned_qty, 4) >= 0;
            $unit = $order->standardUnitCost();
            /*
             * ⛔ আদর্শ শূন্য হলে আদর্শ নেই ধরা — ছাড়ার সময় কাঁচামালের দর জানা না থাকলে (মজুদে স্তর নেই, ক্রয়মূল্য বসানো নেই;
             *   MRP-তে আগে আদেশ ছাড়া, পরে কেনা) আদর্শ একক খরচ ০ হয়। তখন গ্রহণের দর ০, আর "চলতি কাজে খরচ নেই" বলে তৈরি মাল
             *   কখনো তোলা যেত না, অথচ আসল কাঁচামাল দামে চলতি কাজে বসে আছে (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬)।
             *   আগের পথ: দেওয়া খরচ ÷ পরিকল্পিত পরিমাণ, শেষ গ্রহণে বাকি সবটা।
             */
            if ($unit !== null && bccomp($unit, '0', 6) <= 0) {
                $unit = null;
            }
            // ⓘ আদর্শ ছাড়া পথ: মূল পণ্যের ভাগ % (সহ-পণ্য থাকলে ১০০-র কম) — শেষ গ্রহণে সেই ভাগের বাকি সবটা, যাতে পয়সা না হারায়;
            //   সহ-পণ্যের ভাগ চলতি কাজে থাকে তার নিজের গ্রহণের জন্য ([[receiveCoProduct()]])
            $mainPart = bcdiv(bcmul(bcadd((string) $order->material_cost, (string) $order->conversion_cost, 4), $this->mainShareOf($order), 8), '100', 8);
            $cost = match (true) {
                // ⭐ আদর্শ খরচে — পার্থক্য চলতি কাজে থাকে, বন্ধে নিজের তিন ঘরে যায়
                $unit !== null => bcmul($unit, $qty, 4),
                $last => bcsub(bcadd($mainPart, '0', 4), $this->receivedOf($order, ProductionOrderMove::OUTPUT), 4),
                default => bcmul(bcdiv($mainPart, (string) $order->planned_qty, 8), $qty, 4),
            };

            if (bccomp($cost, '0', 4) <= 0) {
                throw ValidationException::withMessages(['qty' => __('production::message.no_cost_in_wip')]);
            }

            $product = $order->product()->firstOrFail();
            $lot = $product->track_batch
                ? app(BatchService::class)->receive(product: $product, batchNo: (string) $order->document_no, expiry: $expiry)
                : null;

            $this->stock->move(product: $product, warehouse: $warehouse, sourceType: ProductionOrder::STOCK_SOURCE, sourceId: $order->id,
                floor: $qty, date: $date, documentNo: $order->document_no, batch: $lot);
            /*
             * ⭐ ভাঙা পয়সা হারায় না — রেস্টুরেন্টের রান্নার একই নিয়ম ([[\App\Modules\Restaurant\Services\ProductionService]],
             *   [[NoPaisaIsLostWhenFoodIsCookedTest]]): একটাই স্তর চার ঘরের দরে হলে ১০০ টাকা ÷ ৩ একক = ৩৩.৩৩৩৩ × ৩ = ৯৯.৯৯৯৯
             *   স্তরে, অথচ খাতায় Dr ১১২০ ১০০ — মজুদের মূল্য প্রতিটা গ্রহণে খাতা থেকে সরে যেত (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬)।
             *   ⓘ এখন বাকিটা শেষ এককের দরে: ২ একক ৩৩.৩৩৩৩-এ, ১টা ৩৩.৩৩৩৪-এ — মোট ঠিক ১০০। পরিমাণ পূর্ণ সংখ্যা না হলে
             *   (কেজি) আগের মতো একটা স্তর।
             */
            foreach (self::layers($cost, $qty) as [$layerQty, $layerCost]) {
                $this->costs->receive(product: $product, qty: $layerQty, unitCost: $layerCost, sourceType: ProductionOrder::STOCK_SOURCE,
                    sourceId: $order->id, documentNo: $order->document_no, date: $date, batch: $lot);
            }

            /*
             * ⭐ QC (ধাপ ৫) — যে পণ্যে "পরিদর্শন লাগে" (qc_required) চিহ্ন আছে, তার তৈরি মাল তাকে উঠেই আটকায়, রায়
             *   না হওয়া পর্যন্ত বিক্রি বা ব্যবহার নয়। কেনা মালের পথটাই ([[OpenInspectionsForGoodsThatNeedThem]]):
             *   উৎস = এই আদেশ, তাই পরিদর্শনের কাগজ থেকে আদেশে আর আদেশ থেকে কাগজে যাওয়া যায়। একই লেনদেনে — কাগজ
             *   ছাড়া আটকানো বা আটকানো ছাড়া কাগজ নয়।
             */
            if ($product->qc_required) {
                app(QualityInspectionService::class)->open([
                    'product_id' => $product->id,
                    'batch_id' => $lot?->id,
                    'warehouse_id' => $warehouse->id,
                    'inspected_qty' => $qty,
                    'inspected_on' => $date->toDateString(),
                    'source_type' => ProductionOrder::STOCK_SOURCE,
                    'source_id' => $order->id,
                    'remarks' => $order->document_no,
                ]);
            }

            $move = ProductionOrderMove::query()->create(['order_id' => $order->id, 'product_id' => $product->id,
                'kind' => ProductionOrderMove::OUTPUT, 'qty' => $qty, 'cost' => $cost, 'moved_on' => $date->toDateString(), 'created_by' => auth()->id()]);
            if ($lot !== null) {
                ProductionOrderLot::query()->create(['order_id' => $order->id, 'move_id' => $move->id, 'direction' => ProductionOrderLot::OUT,
                    'product_id' => $product->id, 'batch_id' => $lot->id, 'qty' => $qty]);
            }

            $this->post($order, (int) $move->id, $date, StandardChart::INVENTORY, StandardChart::WORK_IN_PROGRESS, $cost, 'output');
            $order->forceFill([
                'made_qty' => $madeAfter,
                'received_cost' => bcadd((string) $order->received_cost, $cost, 4),
                'status' => $last ? ProductionOrder::DONE : ProductionOrder::IN_PROGRESS,
            ])->save();

            return $order->fresh();
        });
    }

    /**
     * ⭐ সহ-পণ্য/উপজাত গ্রহণ — চলতি কাজ থেকে মজুদে, BOM-এর ভাগ % ধরে (সহ-পণ্যের খরচের ভাগ, ২৩ ডিসেম্বর ২০২৬; SAP PP-র
     *   co-product goods receipt, D365-এর report as finished for co-products, Odoo-র by-product move)।
     *   দর: আটকানো আদর্শের সহ-পণ্যের একক দর; আদর্শ না থাকলে দেওয়া খরচ × ভাগ % ÷ পরিকল্পিত সহ-পণ্যের পরিমাণ, আর ভাগের
     *   পরিমাণ পুরো এলে সেই ভাগের বাকি সবটা। ০% = উপজাত — শূন্য দরে মজুদে, খাতায় কিছু নয়।
     * ⓘ চলমান বা হয়ে-যাওয়া আদেশে (মূল পণ্যের শেষ গ্রহণের পরেও ঘোল আসে); বন্ধে আর নয়।
     */
    public function receiveCoProduct(ProductionOrder $order, int $productId, string $qty, ?string $on = null): ProductionOrder
    {
        $this->assertStatus($order, [ProductionOrder::IN_PROGRESS, ProductionOrder::DONE]);

        if (bccomp($qty, '0', 4) <= 0) {
            throw ValidationException::withMessages(['qty' => __('production::message.qty_positive')]);
        }

        $date = Carbon::parse($on ?? now());

        return DB::transaction(function () use ($order, $productId, $qty, $date): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::IN_PROGRESS, ProductionOrder::DONE]);

            $line = $order->bom()->firstOrFail()->byProducts()->where('product_id', $productId)->first();
            if ($line === null) {
                throw ValidationException::withMessages(['product_id' => __('production::message.not_a_co_product')]);
            }

            $warehouse = $this->warehouse($order);
            $frozen = is_array($order->standard) ? ($order->standard['co_products'][$productId] ?? null) : null;
            $planned = is_array($frozen) ? (string) $frozen['qty']
                : bcmul((string) $line->qty, bcdiv((string) $order->planned_qty, (string) $order->bom()->value('yield_qty'), 8), 4);
            $doneBefore = $this->receivedQtyOf($order, $productId);
            // ⛔ মূল পণ্যের একই ছাদ ([[receiveMade()]]) — আগে সহ-পণ্য "শেষ" আদেশেও বারবার উঠত, কেবল চলতি কাজের টাকায় থামত
            $ceiling = $this->receiptCeiling($order, $planned);
            if (bccomp(bcadd($doneBefore, $qty, 4), $ceiling, 4) > 0) {
                throw ValidationException::withMessages(['qty' => __('production::message.over_planned', [
                    'left' => rtrim(rtrim(bcsub($ceiling, $doneBefore, 4), '0'), '.') ?: '0',
                    'planned' => rtrim(rtrim($planned, '0'), '.'), 'percent' => $this->overReceiptPercent($order),
                ])]);
            }
            $last = bccomp(bcadd($doneBefore, $qty, 4), $planned, 4) >= 0;

            if (is_array($frozen) && bccomp((string) ($order->standard['unit_cost'] ?? '0'), '0', 6) > 0) {
                $cost = bcmul((string) $frozen['unit_cost'], $qty, 4);
            } else {
                $part = bcdiv(bcmul(bcadd((string) $order->material_cost, (string) $order->conversion_cost, 4), (string) $line->cost_share, 8), '100', 8);
                $sofar = $this->receivedOf($order, ProductionOrderMove::BY_PRODUCT, $productId);
                $cost = $last ? bcsub(bcadd($part, '0', 4), $sofar, 4)
                    : (bccomp($planned, '0', 4) > 0 ? bcmul(bcdiv($part, $planned, 8), $qty, 4) : '0');
            }
            if (bccomp($cost, '0', 4) < 0) {
                $cost = '0';
            }
            // ⛔ চলতি কাজে যা নেই তা মজুদে তোলা যায় না
            if (bccomp($cost, $order->wip(), 4) > 0) {
                throw ValidationException::withMessages(['qty' => __('production::message.no_cost_in_wip')]);
            }

            $product = $line->product()->firstOrFail();
            $lot = $product->track_batch
                ? app(BatchService::class)->receive(product: $product, batchNo: (string) $order->document_no, expiry: null)
                : null;

            $this->stock->move(product: $product, warehouse: $warehouse, sourceType: ProductionOrder::STOCK_SOURCE, sourceId: $order->id,
                floor: $qty, date: $date, documentNo: $order->document_no, batch: $lot);
            foreach (self::layers($cost, $qty) as [$layerQty, $layerCost]) {
                $this->costs->receive(product: $product, qty: $layerQty, unitCost: $layerCost, sourceType: ProductionOrder::STOCK_SOURCE,
                    sourceId: $order->id, documentNo: $order->document_no, date: $date, batch: $lot);
            }

            $move = ProductionOrderMove::query()->create(['order_id' => $order->id, 'product_id' => $product->id,
                'kind' => ProductionOrderMove::BY_PRODUCT, 'qty' => $qty, 'cost' => $cost, 'moved_on' => $date->toDateString(), 'created_by' => auth()->id()]);

            if (bccomp($cost, '0', 4) > 0) {
                $this->post($order, (int) $move->id, $date, StandardChart::INVENTORY, StandardChart::WORK_IN_PROGRESS, $cost, 'by_product');
                $order->forceFill(['received_cost' => bcadd((string) $order->received_cost, $cost, 4)])->save();
            }

            return $order->fresh();
        });
    }

    /** ⓘ মূল পণ্যের ভাগ % — আটকানো আদর্শে থাকলে সেটা (পরে BOM বদলালেও আদেশ বদলায় না), নইলে এখনকার BOM */
    private function mainShareOf(ProductionOrder $order): string
    {
        $frozen = is_array($order->standard) ? ($order->standard['main_share'] ?? null) : null;

        return $frozen !== null ? (string) $frozen : ($order->bom()->with('lines')->first()?->mainShare() ?? '100');
    }

    private function receivedOf(ProductionOrder $order, string $kind, ?int $productId = null): string
    {
        return bcadd((string) $order->moves()->where('kind', $kind)->when($productId !== null, fn ($q) => $q->where('product_id', $productId))->sum('cost'), '0', 4);
    }

    private function receivedQtyOf(ProductionOrder $order, int $productId): string
    {
        return bcadd((string) $order->moves()->where('kind', ProductionOrderMove::BY_PRODUCT)->where('product_id', $productId)->sum('qty'), '0', 4);
    }

    /**
     * ⭐ ভাঙা পয়সা হারায় না — পূর্ণ সংখ্যার পরিমাণে বাকিটা শেষ এককের দরে ([[receive()]]-এর নিয়ম, দুই গ্রহণে এক)।
     *
     * @return list<array{0: string, 1: string}>
     */
    private static function layers(string $cost, string $qty): array
    {
        $unitCost = bcdiv($cost, $qty, 4);
        $rest = bcsub($cost, bcmul($unitCost, $qty, 4), 4);
        $whole = bccomp($qty, bcadd($qty, '0', 0), 4) === 0;

        return bccomp($rest, '0', 4) > 0 && $whole && bccomp($qty, '1', 4) > 0
            ? [[bcsub($qty, '1', 4), $unitCost], ['1', bcadd($unitCost, $rest, 4)]]
            : [[$qty, $unitCost]];
    }

    /** বন্ধ — চলতি কাজে যা থাকে তা উৎপাদন খরচের পার্থক্যে; এর পর আর কিছু নড়ে না। */
    public function close(ProductionOrder $order): ProductionOrder
    {
        $this->assertStatus($order, [ProductionOrder::IN_PROGRESS, ProductionOrder::DONE]);

        return DB::transaction(function () use ($order): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::IN_PROGRESS, ProductionOrder::DONE]);
            $this->assertNothingOut($order);
            $left = $order->wip();
            $date = now();
            $parts = $this->varianceParts($order, $left);

            // ⓘ জোড়ার তালিকা, চাবি নয় — '5155' চাবি হলে PHP সংখ্যা বানাত (PHPStan: post() string চায়, int পেল)
            foreach ([[StandardChart::PRODUCTION_VARIANCE, 'price'], [StandardChart::MATERIAL_USAGE_VARIANCE, 'qty'], [StandardChart::CONVERSION_VARIANCE, 'conversion']] as [$code, $part]) {
                $amount = $parts[$part];
                if (bccomp($amount, '0', 4) > 0) {
                    $this->post($order, null, $date, $code, StandardChart::WORK_IN_PROGRESS, $amount, 'close_'.$part);
                } elseif (bccomp($amount, '0', 4) < 0) {
                    $this->post($order, null, $date, StandardChart::WORK_IN_PROGRESS, $code, bcmul($amount, '-1', 4), 'close_'.$part);
                }
            }

            $order->forceFill(['variance' => $left, 'variance_price' => $parts['price'], 'variance_qty' => $parts['qty'],
                'variance_conversion' => $parts['conversion'], 'status' => ProductionOrder::CLOSED, 'closed_at' => $date])->save();

            return $order->fresh();
        });
    }

    /**
     * ⭐ শ্রম আর মেশিনের সময় — কাজের জায়গার আজকের হারে চলতি কাজে (Dr ১১২২ / Cr ৫১৫৬)। ছাড়া বা চলমান আদেশেই।
     */
    public function logTime(ProductionOrder $order, int $workCenterId, string $minutes, ?string $step = null, ?string $on = null): ProductionOrder
    {
        /*
         * ⓘ তৈরি শেষ (DONE) আদেশেও সময় লেখা যায় — শেষ মাল নেওয়ার পরও লাইনে গোছানোর সময় আর মেঝের চলমান ঘড়ি থাকে
         *   (মেঝের পর্দা, ২৩ ডিসেম্বর ২০২৬); SAP-এর মতো বন্ধ (CLOSED) হওয়া পর্যন্ত। অবস্থা DONE-ই থাকে।
         */
        $this->assertStatus($order, [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS, ProductionOrder::DONE]);

        if (bccomp($minutes, '0', 2) <= 0) {
            throw ValidationException::withMessages(['minutes' => __('production::message.qty_positive')]);
        }

        $date = Carbon::parse($on ?? now());

        return DB::transaction(function () use ($order, $workCenterId, $minutes, $step, $date): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS, ProductionOrder::DONE]);
            $center = WorkCenter::query()->findOrFail($workCenterId);

            // ⛔ বাইরের কারিগরের সময় আমাদের হারে নয় — তাঁর মজুরি আসে বিলে ([[bringBack()]])
            if ($center->isOutside()) {
                throw ValidationException::withMessages(['work_center_id' => __('production::message.outside_not_timed')]);
            }

            $hours = bcdiv($minutes, '60', 8);
            $labour = bcmul($hours, (string) $center->labour_rate, 4);
            $machine = bcmul($hours, (string) $center->machine_rate, 4);
            $cost = bcadd($labour, $machine, 4);

            $time = ProductionOrderTime::query()->create(['order_id' => $order->id, 'work_center_id' => $center->id, 'step' => $step,
                'minutes' => $minutes, 'labour_cost' => $labour, 'machine_cost' => $machine, 'logged_on' => $date->toDateString(), 'created_by' => auth()->id()]);

            if (bccomp($cost, '0', 4) > 0) {
                $this->post($order, (int) $time->id, $date, StandardChart::WORK_IN_PROGRESS, StandardChart::ABSORBED_CONVERSION, $cost, 'time', 'production_time');
            }

            $order->forceFill(['conversion_cost' => bcadd((string) $order->conversion_cost, $cost, 4),
                'status' => $order->status === ProductionOrder::DONE ? ProductionOrder::DONE : ProductionOrder::IN_PROGRESS])->save();

            return $order->fresh();
        });
    }

    /**
     * ⭐ আদর্শ খরচ — ছাড়ার মুহূর্তে আটকানো: প্রতিটা কাঁচামালের পরিমাণ আর দর (মজুদের স্তর আজ যে দরে দিত; স্তর না থাকলে
     *   ক্রয়মূল্য), আর প্রতিটা ধাপের মিনিট ও কাজের জায়গার হার। পরে দাম বা হার বদলালেও এই আদেশের আদর্শ বদলায় না।
     *
     * @return array<string, mixed>
     */
    public function standard(ProductionOrder $order): array
    {
        $bom = $order->bom()->with(['steps.workCenter'])->firstOrFail();
        $factor = bcdiv((string) $order->planned_qty, (string) $bom->yield_qty, 8);
        $materials = [];
        $material = '0';

        foreach ($this->needs($order) as $need) {
            $product = $need['line']->product;
            $value = $this->costOfNeed($product, $need['qty']);
            $rate = bccomp($value, '0', 4) > 0 ? bcdiv($value, $need['qty'], 6) : bcadd((string) ($product->purchase_price ?? '0'), '0', 6);
            $id = (int) $product->id;
            $materials[$id] = ['qty' => bcadd(($materials[$id]['qty'] ?? '0'), $need['qty'], 4), 'rate' => $rate];
            $material = bcadd($material, bcmul($need['qty'], $rate, 6), 6);
        }

        $steps = [];
        $conversion = '0';
        foreach ($bom->steps as $step) {
            $center = $step->workCenter;
            $minutes = bcadd(bcmul((string) $step->minutes, $factor, 4), (string) $step->setup_minutes, 4);
            $hours = bcdiv($minutes, '60', 8);
            $cost = bcadd(bcmul($hours, (string) $center?->labour_rate, 6), bcmul($hours, (string) $center?->machine_rate, 6), 6);
            $steps[] = ['work_center_id' => (int) $step->work_center_id, 'name' => (string) $step->name, 'minutes' => $minutes,
                'labour_rate' => (string) $center?->labour_rate, 'machine_rate' => (string) $center?->machine_rate, 'cost' => bcadd($cost, '0', 4)];
            $conversion = bcadd($conversion, $cost, 6);
        }

        /*
         * ⭐ সহ-পণ্যের ভাগ (২৩ ডিসেম্বর ২০২৬) — আদেশের মোট আদর্শ খরচের ভাগ % প্রতিটা সহ-পণ্যের, বাকিটা মূল পণ্যের।
         *   সহ-পণ্যের পরিকল্পিত পরিমাণ = সারির পরিমাণ × (পরিকল্পিত ÷ ফলন); একক দর = মোট × ভাগ ÷ সেই পরিমাণ। ০% = উপজাত, শূন্য দরে।
         */
        $total = bcadd($material, $conversion, 6);
        $bom->loadMissing('lines');
        $co = [];
        foreach ($bom->lines->where('kind', BomLine::BY_PRODUCT) as $line) {
            $coQty = bcmul((string) $line->qty, $factor, 4);
            $coCost = bcdiv(bcmul($total, (string) $line->cost_share, 8), '100', 8);
            $co[(int) $line->product_id] = ['qty' => $coQty, 'share' => bcadd((string) $line->cost_share, '0', 2),
                'unit_cost' => bccomp($coQty, '0', 4) > 0 ? bcdiv($coCost, $coQty, 6) : '0'];
        }
        $mainShare = $bom->mainShare();

        return [
            'planned_qty' => (string) $order->planned_qty,
            'materials' => $materials,
            'steps' => $steps,
            'material' => bcadd($material, '0', 4),
            'conversion' => bcadd($conversion, '0', 4),
            'main_share' => $mainShare,
            'co_products' => $co,
            'unit_cost' => bcdiv(bcdiv(bcmul($total, $mainShare, 8), '100', 8), (string) $order->planned_qty, 6),
        ];
    }

    /**
     * ⭐ ভেঙে আলাদা করা (unbuild, দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬; Odoo-র Unbuild Order, SAP-এর disassembly) — তৈরি মাল মজুদ থেকে
     *   বেরিয়ে চলতি কাজে, BOM-এর প্রতিটা কাঁচামাল চলতি কাজ থেকে মজুদে ফেরত; এক চাপে, এক লেনদেনে, আদেশ সোজা বন্ধ।
     *
     * ⓘ দাম: তৈরি মাল যে দামে বেরোল (মজুদের স্তর), সেটাই কাঁচামালে ভাগ — প্রতিটার আজকের আদর্শ দামের অনুপাতে (সব শূন্য হলে
     *   পরিমাণের অনুপাতে); শেষ কাঁচামাল বাকি পয়সাটা নেয়, তাই চলতি কাজে এক পয়সাও থাকে না, খাতায় কোনো পার্থক্য নেই।
     * ⓘ পরিমাণ: BOM-এর নিট পরিমাণ (অপচয় বাদ — ভাঙলে যা সত্যিই ফেরে); উপজাত ফেরত নয়। লট-ধরা কাঁচামাল নতুন লটে
     *   (আদেশের নম্বর), বংশলতিকায় ভাঙা লট থেকে নতুন লট — অভিযোগ এলে পেছনে খোঁজা যায়।
     * ⛔ কেবল সাধারণ BOM — পুনর্কাজের BOM ভাঙা মানে নিজের পণ্য নিজেকে ফেরত দেওয়া।
     */
    public function unbuild(int $bomId, string $qty, int $warehouseId, ?int $batchId = null, ?string $note = null, ?string $on = null): ProductionOrder
    {
        if (bccomp($qty, '0', 4) <= 0) {
            throw ValidationException::withMessages(['qty' => __('production::message.qty_positive')]);
        }

        $bom = Bom::query()->with(['inputs.product', 'product'])->findOrFail($bomId);

        if ($bom->purpose !== Bom::MAKE || $bom->inputs->isEmpty()) {
            throw ValidationException::withMessages(['bom_id' => __('production::message.unbuild_needs_make_bom')]);
        }

        $warehouse = Warehouse::query()->findOrFail($warehouseId);
        $product = $bom->product()->firstOrFail();
        $lot = $batchId === null ? null : Batch::query()->where('product_id', $product->id)->findOrFail($batchId);
        $date = Carbon::parse($on ?? now());

        return DB::transaction(function () use ($bom, $qty, $warehouse, $product, $lot, $note, $date): ProductionOrder {
            $order = ProductionOrder::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => CompanyContext::branchId(),
                'document_no' => $this->numbers->next(ProductionOrder::NUMBER_SERIES),
                'bom_id' => $bom->id,
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'planned_on' => $date->toDateString(),
                'planned_qty' => $qty,
                'status' => ProductionOrder::IN_PROGRESS,
                'kind' => ProductionOrder::KIND_UNBUILD,
                'note' => $note,
                'created_by' => auth()->id(),
            ]);

            // ১. তৈরি মাল মজুদ থেকে চলতি কাজে — বলা লট, নইলে FEFO
            $available = $this->stock->availableQty($product, $warehouse);
            if (bccomp($available, $qty, 4) < 0) {
                throw ValidationException::withMessages(['qty' => __('production::message.not_enough', [
                    'product' => $product->name(), 'available' => rtrim(rtrim($available, '0'), '.'),
                ])]);
            }

            $out = $this->stock->issue(product: $product, warehouse: $warehouse, sourceType: ProductionOrder::STOCK_SOURCE,
                sourceId: $order->id, qty: $qty, date: $date, documentNo: $order->document_no, batch: $lot);
            $value = '0';
            foreach ($out as $movement) {
                $part = $this->costs->issue(product: $product, qty: bcmul((string) $movement->floor_change, '-1', 4),
                    sourceType: ProductionOrder::STOCK_SOURCE, sourceId: $order->id, documentNo: $order->document_no, date: $date,
                    batch: $movement->batch_id === null ? null : Batch::query()->find($movement->batch_id));
                $value = bcadd($value, $part['cost'], 4);
            }

            $in = ProductionOrderMove::query()->create(['order_id' => $order->id, 'product_id' => $product->id, 'kind' => ProductionOrderMove::ISSUE,
                'qty' => $qty, 'cost' => $value, 'moved_on' => $date->toDateString(), 'created_by' => auth()->id()]);
            foreach ($out as $movement) {
                if ($movement->batch_id !== null) {
                    ProductionOrderLot::query()->create(['order_id' => $order->id, 'move_id' => $in->id, 'direction' => ProductionOrderLot::IN,
                        'product_id' => $product->id, 'batch_id' => $movement->batch_id, 'qty' => bcmul((string) $movement->floor_change, '-1', 4)]);
                }
            }
            if (bccomp($value, '0', 4) > 0) {
                $this->post($order, (int) $in->id, $date, StandardChart::WORK_IN_PROGRESS, StandardChart::INVENTORY, $value, 'unbuild_in');
            }

            // ২. কাঁচামাল ফেরত — আজকের আদর্শ দামের অনুপাতে ভাগ, শেষটা বাকি পয়সা নেয়
            $factor = bcdiv($qty, (string) $bom->yield_qty, 8);
            $parts = $bom->inputs->map(function (BomLine $line) use ($factor): array {
                $back = bcmul((string) $line->qty, $factor, 4);
                $weight = bcmul($back, $this->unitWorth($line->product, $back), 6);

                return ['line' => $line, 'qty' => $back, 'weight' => $weight];
            })->filter(fn (array $p): bool => bccomp($p['qty'], '0', 4) > 0)->values();

            $weights = $parts->reduce(fn (string $s, array $p) => bcadd($s, $p['weight'], 6), '0');
            $byQty = bccomp($weights, '0', 6) <= 0;
            $total = $byQty ? $parts->reduce(fn (string $s, array $p) => bcadd($s, $p['qty'], 4), '0') : $weights;
            $given = '0';

            foreach ($parts as $i => $part) {
                $last = $i === $parts->count() - 1;
                $share = $last ? bcsub($value, $given, 4) : bcdiv(bcmul($value, $byQty ? $part['qty'] : $part['weight'], 8), $total, 4);
                $given = bcadd($given, $share, 4);
                $material = $part['line']->product;
                $newLot = $material->track_batch
                    ? app(BatchService::class)->receive(product: $material, batchNo: (string) $order->document_no)
                    : null;

                $this->stock->move(product: $material, warehouse: $warehouse, sourceType: ProductionOrder::STOCK_SOURCE, sourceId: $order->id,
                    floor: $part['qty'], date: $date, documentNo: $order->document_no, batch: $newLot);
                $this->costs->receive(product: $material, qty: $part['qty'], unitCost: bcdiv($share, $part['qty'], 4), sourceType: ProductionOrder::STOCK_SOURCE,
                    sourceId: $order->id, documentNo: $order->document_no, date: $date, batch: $newLot);

                $move = ProductionOrderMove::query()->create(['order_id' => $order->id, 'product_id' => $material->id, 'kind' => ProductionOrderMove::OUTPUT,
                    'qty' => $part['qty'], 'cost' => $share, 'moved_on' => $date->toDateString(), 'created_by' => auth()->id()]);
                if ($newLot !== null) {
                    ProductionOrderLot::query()->create(['order_id' => $order->id, 'move_id' => $move->id, 'direction' => ProductionOrderLot::OUT,
                        'product_id' => $material->id, 'batch_id' => $newLot->id, 'qty' => $part['qty']]);
                }
                if (bccomp($share, '0', 4) > 0) {
                    $this->post($order, (int) $move->id, $date, StandardChart::INVENTORY, StandardChart::WORK_IN_PROGRESS, $share, 'unbuild_out');
                }
            }

            $order->forceFill(['made_qty' => $qty, 'material_cost' => $value, 'received_cost' => $value, 'variance' => '0',
                'status' => ProductionOrder::CLOSED, 'closed_at' => now()])->save();

            return $order->fresh();
        });
    }

    /** এক এককের আজকের আদর্শ দাম — মজুদের স্তরে (FIFO), নইলে ক্রয়মূল্যে ([[costOfNeed()]]-এর একই নিয়ম) */
    private function unitWorth(Product $product, string $qty): string
    {
        $value = $this->costOfNeed($product, $qty);

        return bccomp($value, '0', 4) > 0 ? bcdiv($value, $qty, 6) : bcadd((string) ($product->purchase_price ?? '0'), '0', 6);
    }

    /**
     * ⭐ আদর্শের কাঁচামালের দাম — স্তরে যতটা আছে ততটা স্তরের দরে (FIFO), বাকিটা ক্রয়মূল্যে: ঘাটতিটা পরে কিনেই আসবে, তাই
     *   পরের কেনার দামই তার ঠিক অনুমান (CO, ২২ ডিসেম্বর ২০২৬)। ক্রয়মূল্য বসানো না থাকলে [[CostLayerService::costOf()]]-এর
     *   নিজের নিয়ম — ঘাটতি স্তরগুলোর গড়ে।
     */
    private function costOfNeed(Product $product, string $qty): string
    {
        $price = (string) ($product->purchase_price ?? '0');
        $onHand = $this->costs->qtyOnHand($product);

        if (bccomp($price, '0', 4) <= 0 || bccomp($onHand, $qty, 4) >= 0) {
            return $this->costs->costOf($product, $qty);
        }

        $covered = bccomp($onHand, '0', 4) > 0 ? $onHand : '0';
        $fromLayers = bccomp($covered, '0', 4) > 0 ? $this->costs->costOf($product, $covered) : '0';

        return bcadd($fromLayers, bcmul(bcsub($qty, $covered, 4), $price, 6), 4);
    }

    /**
     * চলতি কাজের বাকিটা তিন ভাগে (আদর্শ ধরা হয় যা সত্যিই বানানো হলো তার জন্য):
     *   পরিমাণ = Σ (আসল পরিমাণ − আদর্শ পরিমাণ) × আদর্শ দর;  দাম = আসল কাঁচামালের খরচ − Σ আসল পরিমাণ × আদর্শ দর;
     *   শ্রম-মেশিন = আসল শ্রম-মেশিন − আদর্শ শ্রম-মেশিন; গোলের পয়সা দামের ভাগে, যাতে তিনটা মিলে ঠিক বাকিটা হয়।
     *
     * @return array{price: string, qty: string, conversion: string}
     */
    public function varianceParts(ProductionOrder $order, string $left): array
    {
        $standard = $order->standard;
        // ⓘ শূন্য আদর্শ = আদর্শ নেই (গ্রহণও আসল দরে, [[receive()]]) — ভাগ করলে শ্রম-মেশিনে +X আর দামে −X, দুই উল্টো দাখিলা
        if (! is_array($standard) || ! isset($standard['materials']) || bccomp((string) ($standard['unit_cost'] ?? '0'), '0', 6) <= 0) {
            return ['price' => $left, 'qty' => '0', 'conversion' => '0'];
        }

        $share = bccomp((string) $standard['planned_qty'], '0', 4) > 0 ? bcdiv((string) $order->made_qty, (string) $standard['planned_qty'], 8) : '0';
        $used = [];
        foreach ($order->moves()->whereIn('kind', [ProductionOrderMove::ISSUE, ProductionOrderMove::RETURN])->get() as $move) {
            $sign = $move->kind === ProductionOrderMove::RETURN ? '-1' : '1';
            $used[(int) $move->product_id] = bcadd($used[(int) $move->product_id] ?? '0', bcmul((string) $move->qty, $sign, 4), 4);
        }

        // ⭐ বিকল্প কাঁচামাল মূলটার এককে আর মূলটার আদর্শ দরে — দরের ফারাক দামের পার্থক্যে যায়, পরিমাণের পার্থক্যে নয়
        foreach ($order->bom()->with('inputs')->first()->inputs ?? [] as $line) {
            $subId = (int) $line->substitute_product_id;
            if ($subId !== 0 && isset($used[$subId])) {
                $used[(int) $line->product_id] = bcadd($used[(int) $line->product_id] ?? '0', $line->inMainUnits($used[$subId]), 6);
                unset($used[$subId]);
            }
        }

        $qty = '0';
        $atStandardRate = '0';
        foreach ($used + array_fill_keys(array_keys($standard['materials']), '0') as $id => $_) {
            $actual = $used[$id] ?? '0';
            $rate = (string) ($standard['materials'][$id]['rate'] ?? '0');
            $allowed = bcmul((string) ($standard['materials'][$id]['qty'] ?? '0'), $share, 6);
            $qty = bcadd($qty, bcmul(bcsub($actual, $allowed, 6), $rate, 6), 6);
            $atStandardRate = bcadd($atStandardRate, bcmul($actual, $rate, 6), 6);
        }

        $conversion = bcsub((string) $order->conversion_cost, bcmul((string) $standard['conversion'], $share, 6), 6);
        $qty = bcadd($qty, '0', 4);
        $conversion = bcadd($conversion, '0', 4);

        return ['price' => bcsub(bcsub($left, $qty, 4), $conversion, 4), 'qty' => $qty, 'conversion' => $conversion];
    }

    public function cancel(ProductionOrder $order): ProductionOrder
    {
        // ⛔ কাঁচামাল বেরিয়ে গেলে বাতিল নয় — আগে ফেরত, নয়তো বন্ধ (খাতায় একটা আধখানা আদেশ ঝুলে থাকত)
        return DB::transaction(function () use ($order): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::PLANNED, ProductionOrder::RELEASED]);
            $this->assertNothingOut($order);
            // ⓘ ছাড়ার সই অপেক্ষায় থাকলে তুলে নেওয়া — বাতিল আদেশে সইয়ের ডাক ঝুলে থাকত
            $engine = app(ApprovalEngine::class);
            $pending = $engine->latestFor($order, self::RELEASE_ACTION);
            if ($pending?->status === Approval::PENDING) {
                $engine->withdrawStale($pending);
            }
            $order->forceFill(['status' => ProductionOrder::CANCELLED])->save();

            return $order;
        });
    }

    /**
     * ⭐ বাইরে পাঠানো (ধাপ ৫) — আদেশের মাল বাইরের কারিগরের কাছে গেল। ⓘ কাঁচামাল আগেই চলতি কাজে (দেওয়া হয়েছে),
     *   তাই খাতায় কিছু নড়ে না; কাগজটা বলে মাল এখন কার ঘরে। ফেরা না পর্যন্ত আদেশ বন্ধ বা বাতিল হয় না।
     */
    public function sendOut(ProductionOrder $order, int $workCenterId, ?string $note = null, ?string $on = null): ProductionJobWork
    {
        $this->assertStatus($order, [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS]);

        return DB::transaction(function () use ($order, $workCenterId, $note, $on): ProductionJobWork {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS]);
            $center = WorkCenter::query()->findOrFail($workCenterId);

            if (! $center->isOutside()) {
                throw ValidationException::withMessages(['work_center_id' => __('production::message.not_outside')]);
            }

            $job = ProductionJobWork::query()->create(['order_id' => $order->id, 'work_center_id' => $center->id,
                'status' => ProductionJobWork::SENT, 'sent_on' => Carbon::parse($on ?? now())->toDateString(),
                'sent_note' => $note, 'created_by' => auth()->id()]);

            $order->forceFill(['status' => ProductionOrder::IN_PROGRESS])->save();

            return $job;
        });
    }

    /**
     * ⭐ কারিগরের কাছ থেকে ফিরল (ধাপ ৫) — তাঁর মজুরির বিল চলতি কাজে: Dr ১১২২ / Cr ২১১৮ (প্রদেয় ভেন্ডর ও সেবা),
     *   পরে পরিশোধের ভাউচারে ২১১৮ শোধ। মজুরি আদেশের শ্রম-মেশিনের আসল খরচে যোগ হয়, তাই বন্ধে পার্থক্যও ঠিক ঘরে।
     */
    public function bringBack(ProductionJobWork $job, string $charge, ?string $billNo = null, ?string $on = null): ProductionJobWork
    {
        if (! is_numeric($charge) || bccomp($charge, '0', 4) < 0) {
            throw ValidationException::withMessages(['charge' => __('production::message.charge_not_negative')]);
        }

        $date = Carbon::parse($on ?? now());

        return DB::transaction(function () use ($job, $charge, $billNo, $date): ProductionJobWork {
            $job = ProductionJobWork::query()->lockForUpdate()->findOrFail($job->id);

            if (! $job->isOut()) {
                throw ValidationException::withMessages(['job' => __('production::message.job_already_back')]);
            }

            $order = $this->locked($job->order()->firstOrFail());

            if (bccomp($charge, '0', 4) > 0) {
                $this->post($order, (int) $job->id, $date, StandardChart::WORK_IN_PROGRESS, StandardChart::VENDOR_PAYABLE, $charge, 'job_work', 'production_job_work');
                $order->forceFill(['conversion_cost' => bcadd((string) $order->conversion_cost, $charge, 4)])->save();
            }

            $job->forceFill(['status' => ProductionJobWork::RETURNED, 'returned_on' => $date->toDateString(),
                'charge' => $charge, 'bill_no' => $billNo])->save();

            return $job;
        });
    }

    /** ⛔ মাল কারিগরের ঘরে থাকতে আদেশ বন্ধ বা বাতিল নয় — আগে ফেরত */
    private function assertNothingOut(ProductionOrder $order): void
    {
        if ($order->jobWorks()->where('status', ProductionJobWork::SENT)->exists()) {
            throw ValidationException::withMessages(['status' => __('production::message.goods_still_out')]);
        }

        // ⛔ মেঝেতে ঘড়ি চলছে — বন্ধ বা বাতিল করলে সেই সময় আর কোথাও বসত না (মেঝের পর্দা, ২৩ ডিসেম্বর ২০২৬)
        if (ProductionFloorRun::query()->where('order_id', $order->id)->running()->exists()) {
            throw ValidationException::withMessages(['status' => __('production::message.floor_clock_running')]);
        }
    }

    /**
     * ⭐ নষ্ট লেখা (OEE-র মান, ২৩ ডিসেম্বর ২০২৬) — চলতি বা তৈরি-শেষ আদেশে কতগুলো একক নষ্ট হলো, কারণসহ (মেঝের পর্দা আর আদেশের পাতা — একটাই পথ)। মজুদে কিছু ঢোকে না, খাতায় কিছু নড়ে না:
     *   নষ্টের খরচ চলতি কাজেই থাকে, আর বন্ধের সময় পার্থক্যে যায় (স্বাভাবিকের বেশি নষ্ট = দেখা যায় এমন ক্ষতি)।
     */
    public function scrap(ProductionOrder $order, string $qty, string $reason, ?string $on = null): ProductionOrder
    {
        if (! is_numeric($qty) || bccomp($qty, '0', 4) <= 0) {
            throw ValidationException::withMessages(['qty' => __('production::message.qty_positive')]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('production::message.scrap_needs_reason')]);
        }

        $date = Carbon::parse($on ?? now());

        return DB::transaction(function () use ($order, $qty, $reason, $date): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::IN_PROGRESS, ProductionOrder::DONE]);

            ProductionOrderMove::query()->create(['order_id' => $order->id, 'product_id' => $order->product_id,
                'kind' => ProductionOrderMove::SCRAP, 'qty' => $qty, 'cost' => '0', 'moved_on' => $date->toDateString(),
                'note' => mb_substr(trim($reason), 0, 200), 'created_by' => auth()->id()]);
            $order->forceFill(['scrap_qty' => bcadd((string) $order->scrap_qty, $qty, 4)])->save();

            return $order->fresh();
        });
    }

    /**
     * BOM যা বলে বনাম যা দেওয়া হয়েছে — প্রতিটা কাঁচামালে (আদেশের পাতা আর মেঝের পর্দা একই হিসাব পড়ে)।
     *
     * @return list<array{product: mixed, need: string, issued: string, left: string, substitute: ?Product, ratio: string, sub_issued: string}>
     */
    public function materialRows(ProductionOrder $order): array
    {
        $issued = $order->moves()->whereIn('kind', [ProductionOrderMove::ISSUE, ProductionOrderMove::RETURN])->get()
            ->groupBy('product_id')
            ->map(fn ($moves) => $moves->reduce(fn (string $sum, ProductionOrderMove $m) => $m->kind === ProductionOrderMove::RETURN
                ? bcsub($sum, (string) $m->qty, 4) : bcadd($sum, (string) $m->qty, 4), '0'));

        return collect($this->needs($order))->map(function (array $n) use ($issued): array {
            $line = $n['line'];
            $got = (string) ($issued[$line->product_id] ?? '0');
            // ⭐ বিকল্প যা গেছে তা মূল কাঁচামালের এককে ধরে বাকি — নাহলে বিকল্প দেওয়ার পরেও পুরোটা "বাকি" দেখাত, আর দুবার যেত
            $sub = $line->substitute_product_id === null ? '0' : (string) ($issued[$line->substitute_product_id] ?? '0');
            $left = bcadd(bcsub(bcsub($n['qty'], $got, 6), $line->inMainUnits($sub), 6), '0.00004', 4);

            return ['product' => $line->product, 'need' => $n['qty'], 'issued' => $got, 'left' => bccomp($left, '0', 4) > 0 ? $left : '0',
                'substitute' => $line->substitute_product_id === null ? null : $line->substitute, 'ratio' => (string) ($line->substitute_ratio ?? '1'), 'sub_issued' => $sub];
        })->values()->all();
    }

    /** @param list<string> $allowed */
    private function assertStatus(ProductionOrder $order, array $allowed): void
    {
        if (! in_array($order->status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => __('production::message.wrong_status', [
                'status' => __('production::field.status_'.$order->status),
            ])]);
        }
    }

    /**
     * ⛔ ডাকার পরে অবস্থা আবার দেখা — বাইরের দেখা হাতে থাকা পুরনো কপির; দুই পর্দায় একই সময়ে "বন্ধ" আর "গ্রহণ" হলে গ্রহণ
     *   তালার পেছনে দাঁড়িয়ে থেকে বন্ধ আদেশে মাল তুলত, অবস্থা DONE/IN_PROGRESS লিখে বন্ধ আদেশ আবার খুলত, আর চলতি কাজে
     *   টাকা ঝুলত (পর্যালোচনা, ২২ ডিসেম্বর ২০২৬)। তাই প্রতিটা চলাচল তালার পরে [[assertStatus()]] আবার ডাকে।
     */
    /**
     * ⭐ গ্রহণের ছাদের শতাংশ — আদেশের নিজের ঘর থাকলে সেটা, নইলে কোম্পানির সেটিং `production.over_receipt_percent`, নইলে ১০
     *   (SAP-এ over-delivery tolerance উপাদান/আদেশ ধরে; CO, ২৩ ডিসেম্বর ২০২৬)। ⛔ ০–৫০-এর বাইরে কিছু এলে সীমায় টেনে আনা।
     */
    public function overReceiptPercent(ProductionOrder $order): int
    {
        $own = $order->over_receipt_percent;

        return $own !== null ? max(0, min(self::OVER_RECEIPT_MAX, (int) $own)) : $this->companyOverReceiptPercent();
    }

    /** কোম্পানির সেটিং (আদেশে নিজের ঘর না থাকলে) — ০–৫০-এর বাইরে কিছু পড়ে না */
    public function companyOverReceiptPercent(): int
    {
        $value = (int) app(SettingsService::class)->get('production.over_receipt_percent', self::OVER_RECEIPT_PERCENT);

        return max(0, min(self::OVER_RECEIPT_MAX, $value));
    }

    /** পরিকল্পনা × (১ + শতাংশ) — চার ঘরে */
    private function receiptCeiling(ProductionOrder $order, string $planned): string
    {
        return bcdiv(bcmul($planned, bcadd('100', (string) $this->overReceiptPercent($order), 4), 8), '100', 4);
    }

    private function locked(ProductionOrder $order): ProductionOrder
    {
        // ⛔ দুইবার চাপ দিলে দুই অনুরোধ একই অবস্থা দেখত — সারি আটকে আবার পড়া ([[StockTransferService]]-এর একই নিয়ম)
        // ⓘ হাতে থাকা কাগজ — দেয়াল পেরিয়ে আবার পড়া (দরজা আগেই শাখা দেখেছে; [[ARowInHandIsLockedAcrossBranchesTest]])
        return ProductionOrder::acrossBranches()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function warehouse(ProductionOrder $order): Warehouse
    {
        return Warehouse::query()->findOrFail($order->warehouse_id);
    }

    /** $moveId: চলাচলের নিজের উৎস (দেওয়া/গ্রহণ); null মানে আদেশের নিজের (বন্ধ) */
    private function post(ProductionOrder $order, ?int $moveId, Carbon $date, string $debit, string $credit, string $amount, string $step, string $source = 'production_move'): void
    {
        $narration = __('production::message.posting_'.$step, ['no' => $order->document_no]);

        $this->posting->post(
            sourceType: $moveId === null ? ProductionOrder::STOCK_SOURCE.':'.$step : $source,
            sourceId: $moveId ?? (int) $order->id,
            trxDate: $date,
            lines: [
                ['account_id' => StandardChart::accountFor($debit)->id, 'debit' => $amount, 'narration' => $narration],
                ['account_id' => StandardChart::accountFor($credit)->id, 'credit' => $amount, 'narration' => $narration],
            ],
            documentNo: $order->document_no,
            branchId: $order->branch_id === null ? null : (int) $order->branch_id,
            userId: auth()->id() === null ? null : (int) auth()->id(),
        );
    }
}
