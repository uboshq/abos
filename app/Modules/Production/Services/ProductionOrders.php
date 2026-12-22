<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Support\CompanyContext;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\BatchService;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderMove;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * উৎপাদন আদেশ — পরিকল্পনা থেকে বন্ধ পর্যন্ত (প্রোডাকশন স্যুট ধাপ ১, মালিক ২২ ডিসেম্বর ২০২৬)।
 *
 * ── খাতায় কী যায় (IAS 2) ─────────────────────────────────────────────
 *   কাঁচামাল দেওয়া:  চলতি কাজ (১১২২) ডেবিট / মজুদ (১১২০) ক্রেডিট — দর FIFO/গড় স্তর থেকে, লট ধরে
 *   ফেরত কাঁচামাল:   উল্টো, যে দরে বেরিয়েছিল সেই গড় দরে
 *   তৈরি মাল গ্রহণ:  মজুদ (১১২০) ডেবিট / চলতি কাজ (১১২২) ক্রেডিট — দর = এখন পর্যন্ত দেওয়া খরচ ÷ (মোট আশা করা পরিমাণ)
 *   বন্ধ:            চলতি কাজে যা থেকে যায় → উৎপাদন খরচের পার্থক্য (৫১৫৫)
 * ⓘ মজুদ আর খরচের স্তর রেস্টুরেন্টের রান্নার একই পথে ([[\App\Modules\Restaurant\Services\ProductionService]]) — নতুন কোনো
 *   স্টকের অঙ্ক নেই। প্রতিটা চলাচল এক লেনদেনে: মজুদ, স্তর, খাতা একসাথে, নয়তো কিছুই না।
 */
final class ProductionOrders
{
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
            'note' => $data['note'] ?? null,
            'created_by' => auth()->id(),
        ]);
    }

    public function release(ProductionOrder $order): ProductionOrder
    {
        return DB::transaction(function () use ($order): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::PLANNED]);
            $order->forceFill(['status' => ProductionOrder::RELEASED])->save();

            return $order;
        });
    }

    /**
     * BOM ধরে কত কাঁচামাল লাগে — অপচয় সহ, পরিকল্পিত পরিমাণের জন্য।
     *
     * @return list<array{line: BomLine, qty: string}>
     */
    public function needs(ProductionOrder $order, ?string $forQty = null): array
    {
        $bom = $order->bom()->with('inputs.product')->firstOrFail();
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
            $warehouse = $this->warehouse($order);
            $total = '0';

            foreach ($lines as $productId => $qty) {
                if (bccomp((string) $qty, '0', 4) <= 0) {
                    continue;
                }

                $product = \App\Modules\Inventory\Models\Product::query()->findOrFail($productId);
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
     * তৈরি মাল গ্রহণ — চলতি কাজ থেকে মজুদে। দর: দেওয়া খরচ ÷ পরিকল্পিত পরিমাণ (শেষ গ্রহণে বাকি সবটা, যাতে পয়সা না হারায়)।
     */
    public function receive(ProductionOrder $order, string $qty, ?string $on = null, ?string $expiry = null): ProductionOrder
    {
        $this->assertStatus($order, [ProductionOrder::IN_PROGRESS]);

        if (bccomp($qty, '0', 4) <= 0) {
            throw ValidationException::withMessages(['qty' => __('production::message.qty_positive')]);
        }

        $date = Carbon::parse($on ?? now());

        return DB::transaction(function () use ($order, $qty, $date, $expiry): ProductionOrder {
            $order = $this->locked($order);
            $warehouse = $this->warehouse($order);
            $madeAfter = bcadd((string) $order->made_qty, $qty, 4);
            $last = bccomp($madeAfter, (string) $order->planned_qty, 4) >= 0;
            $cost = $last
                ? $order->wip()
                : bcmul(bcdiv((string) $order->material_cost, (string) $order->planned_qty, 8), $qty, 4);

            if (bccomp($cost, '0', 4) <= 0) {
                throw ValidationException::withMessages(['qty' => __('production::message.no_cost_in_wip')]);
            }

            $product = $order->product()->firstOrFail();
            $lot = $product->track_batch
                ? app(BatchService::class)->receive(product: $product, batchNo: (string) $order->document_no, expiry: $expiry)
                : null;

            $this->stock->move(product: $product, warehouse: $warehouse, sourceType: ProductionOrder::STOCK_SOURCE, sourceId: $order->id,
                floor: $qty, date: $date, documentNo: $order->document_no, batch: $lot);
            $this->costs->receive(product: $product, qty: $qty, unitCost: bcdiv($cost, $qty, 4), sourceType: ProductionOrder::STOCK_SOURCE,
                sourceId: $order->id, documentNo: $order->document_no, date: $date, batch: $lot);

            $move = ProductionOrderMove::query()->create(['order_id' => $order->id, 'product_id' => $product->id,
                'kind' => ProductionOrderMove::OUTPUT, 'qty' => $qty, 'cost' => $cost, 'moved_on' => $date->toDateString(), 'created_by' => auth()->id()]);

            $this->post($order, (int) $move->id, $date, StandardChart::INVENTORY, StandardChart::WORK_IN_PROGRESS, $cost, 'output');
            $order->forceFill([
                'made_qty' => $madeAfter,
                'received_cost' => bcadd((string) $order->received_cost, $cost, 4),
                'status' => $last ? ProductionOrder::DONE : ProductionOrder::IN_PROGRESS,
            ])->save();

            return $order->fresh();
        });
    }

    /** বন্ধ — চলতি কাজে যা থাকে তা উৎপাদন খরচের পার্থক্যে; এর পর আর কিছু নড়ে না। */
    public function close(ProductionOrder $order): ProductionOrder
    {
        $this->assertStatus($order, [ProductionOrder::IN_PROGRESS, ProductionOrder::DONE]);

        return DB::transaction(function () use ($order): ProductionOrder {
            $order = $this->locked($order);
            $left = $order->wip();
            $date = now();

            if (bccomp($left, '0', 4) > 0) {
                $this->post($order, null, $date, StandardChart::PRODUCTION_VARIANCE, StandardChart::WORK_IN_PROGRESS, $left, 'close');
            } elseif (bccomp($left, '0', 4) < 0) {
                $this->post($order, null, $date, StandardChart::WORK_IN_PROGRESS, StandardChart::PRODUCTION_VARIANCE, bcmul($left, '-1', 4), 'close');
            }

            $order->forceFill(['variance' => $left, 'status' => ProductionOrder::CLOSED, 'closed_at' => $date])->save();

            return $order->fresh();
        });
    }

    public function cancel(ProductionOrder $order): ProductionOrder
    {
        // ⛔ কাঁচামাল বেরিয়ে গেলে বাতিল নয় — আগে ফেরত, নয়তো বন্ধ (খাতায় একটা আধখানা আদেশ ঝুলে থাকত)
        return DB::transaction(function () use ($order): ProductionOrder {
            $order = $this->locked($order);
            $this->assertStatus($order, [ProductionOrder::PLANNED, ProductionOrder::RELEASED]);
            $order->forceFill(['status' => ProductionOrder::CANCELLED])->save();

            return $order;
        });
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

    private function locked(ProductionOrder $order): ProductionOrder
    {
        // ⛔ দুইবার চাপ দিলে দুই অনুরোধ একই অবস্থা দেখত — সারি আটকে আবার পড়া ([[StockTransferService]]-এর একই নিয়ম)
        return ProductionOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function warehouse(ProductionOrder $order): Warehouse
    {
        return Warehouse::query()->findOrFail($order->warehouse_id);
    }

    /** $moveId: চলাচলের নিজের উৎস (দেওয়া/গ্রহণ); null মানে আদেশের নিজের (বন্ধ) */
    private function post(ProductionOrder $order, ?int $moveId, Carbon $date, string $debit, string $credit, string $amount, string $step): void
    {
        $narration = __('production::message.posting_'.$step, ['no' => $order->document_no]);

        $this->posting->post(
            sourceType: $moveId === null ? ProductionOrder::STOCK_SOURCE.':'.$step : 'production_move',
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
