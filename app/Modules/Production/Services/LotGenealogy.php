<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderLot;
use App\Modules\Production\Models\ProductionOrderMove;
use Illuminate\Support\Collection;

/**
 * ⭐ লটের বংশলতিকা — একটা লট দিলে পেছনে (কোন কাঁচামালের কোন লট থেকে বানানো) আর সামনে (কোন আদেশে ঢুকল, কোন বিল/চালানে
 *   বেরোল) গাছ (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ২, ২৩ ডিসেম্বর ২০২৬; SAP Batch Where-Used / D365 Batch tracing-এর মতো)।
 *
 * ⓘ পেছনের গাছ: লটটা কোন আদেশ থেকে বেরোল (`out`) → সেই আদেশে কোন কোন লট ঢুকল (`in`) → সেই লটগুলো আবার কোনো আদেশে
 *   বানানো হলে তার পেছনে — আধা-তৈরি মালের স্তর পেরিয়ে কেনা কাঁচামাল পর্যন্ত।
 * ⓘ সামনের গাছ: লটটা কোন আদেশে ঢুকল → সেই আদেশ থেকে কোন লট বেরোল → তার সামনে; আর প্রতিটা স্তরে লটটার মজুদ থেকে
 *   বাকি বেরোনো (বিক্রি, চালান, স্থানান্তর, সমন্বয়) — মজুদের চলাচলের সারি থেকে, তাই কোনো মডিউলের উপর ভর নেই।
 * ⛔ চক্র আর অসীম গভীরতা — একই লট দুবার এলে আর ঢোকা নয়, আর সবচেয়ে বেশি MAX_DEPTH স্তর।
 * ⛔ শাখার দেয়াল নয় (২৪ ডিসেম্বর ২০২৬, কোম্পানি-জোড়া কাজের নিয়ম): খারাপ লট ফেরাতে গাছ পুরোটা চাই — হেডারে এক শাখা বাছা থাকলে
 *   অন্য শাখার আদেশ আর চলাচল বাদ পড়ত, আর ফেরানো অসম্পূর্ণ থাকত। পাতাটা নিজে লটের চাবিতে খোলে।
 */
final class LotGenealogy
{
    public const MAX_DEPTH = 8;

    /**
     * made_by: যে আদেশ লটটা বানাল, প্রতিটায় তার কাঁচামালের লট আর সেগুলোর গাছ।
     *
     * @return array{batch: Batch, made_by: list<array<string, mixed>>}
     */
    public function backward(Batch $batch): array
    {
        $seen = [];

        return $this->back($batch, 0, $seen);
    }

    /**
     * @return array{batch: Batch, used_in: list<array<string, mixed>>, went_out: list<array<string, mixed>>}
     */
    public function forward(Batch $batch): array
    {
        $seen = [];

        return $this->ahead($batch, 0, $seen);
    }

    /**
     * @param  array<int, true>  $seen
     * @return array{batch: Batch, made_by: list<array<string, mixed>>}
     */
    private function back(Batch $batch, int $depth, array &$seen): array
    {
        $seen[$batch->id] = true;
        $node = ['batch' => $batch, 'made_by' => []];

        if ($depth >= self::MAX_DEPTH) {
            return $node;
        }

        foreach ($this->lots($batch, ProductionOrderLot::OUT) as $made) {
            $order = $made->order;
            $inputs = [];

            foreach ($this->inputs($order) as $in) {
                $inputs[] = [
                    'lot' => $in,
                    'tree' => $in->batch === null || isset($seen[$in->batch_id]) ? null : $this->back($in->batch, $depth + 1, $seen),
                ];
            }

            $node['made_by'][] = ['order' => $order, 'qty' => (string) $made->qty, 'inputs' => $inputs,
                'unlotted' => $this->unlottedInputs($order)];
        }

        return $node;
    }

    /**
     * @param  array<int, true>  $seen
     * @return array{batch: Batch, used_in: list<array<string, mixed>>, went_out: list<array<string, mixed>>}
     */
    private function ahead(Batch $batch, int $depth, array &$seen): array
    {
        $seen[$batch->id] = true;
        $node = ['batch' => $batch, 'used_in' => [], 'went_out' => $this->wentOut($batch)];

        if ($depth >= self::MAX_DEPTH) {
            return $node;
        }

        foreach ($this->lots($batch, ProductionOrderLot::IN)->groupBy('order_id') as $ins) {
            $order = $ins->first()->order;
            $outputs = [];
            // ⭐ পুরোটা গুদামে ফিরে গেলে এই আদেশে লটটা খরচই হয়নি — ফেরত ডাকার তালিকায় আদেশটা ভুল হত
            $used = $this->inputs($order)->where('batch_id', $batch->id)->reduce(fn (string $s, ProductionOrderLot $l) => bcadd($s, (string) $l->qty, 4), '0');
            if (bccomp($used, '0', 4) <= 0) {
                continue;
            }

            foreach ($order->lots()->where('direction', ProductionOrderLot::OUT)->with(['batch.product', 'product'])->orderBy('id')->get() as $out) {
                $outputs[] = [
                    'lot' => $out,
                    'tree' => $out->batch === null || isset($seen[$out->batch_id]) ? null : $this->ahead($out->batch, $depth + 1, $seen),
                ];
            }

            $node['used_in'][] = ['order' => $order, 'qty' => $used,
                'outputs' => $outputs];
        }

        return $node;
    }

    /**
     * এই লটের আদেশের সারি — সব শাখার আদেশে (গাছ কোম্পানি-জোড়া; উপরের ⛔)।
     *
     * @return Collection<int, ProductionOrderLot>
     */
    private function lots(Batch $batch, string $direction): Collection
    {
        return ProductionOrderLot::query()
            ->where('batch_id', $batch->id)->where('direction', $direction)
            ->whereHas('order', fn ($q) => $q->withoutGlobalScope('user-branch'))
            ->with(['order' => fn ($q) => $q->withoutGlobalScope('user-branch'), 'order.product'])
            ->orderBy('id')
            ->get();
    }

    /**
     * আদেশে সত্যিই খরচ হওয়া কাঁচামালের লট — দেওয়া − গুদামে ফেরা ([[ProductionOrders::returnMaterials()]]); শেষে দেওয়া সারি থেকে আগে বাদ।
     *
     * @return Collection<int, ProductionOrderLot>
     */
    private function inputs(ProductionOrder $order): Collection
    {
        $rows = $order->lots()->whereIn('direction', [ProductionOrderLot::IN, ProductionOrderLot::BACK])->with(['batch.product', 'product'])->orderBy('id')->get();
        $back = $rows->where('direction', ProductionOrderLot::BACK)->groupBy('batch_id')
            ->map(fn ($lots) => $lots->reduce(fn (string $s, ProductionOrderLot $l) => bcadd($s, (string) $l->qty, 4), '0'))->all();

        return $rows->where('direction', ProductionOrderLot::IN)->reverse()->map(function (ProductionOrderLot $lot) use (&$back): ProductionOrderLot {
            $off = $back[$lot->batch_id] ?? '0';
            if (bccomp($off, '0', 4) > 0) {
                $take = bccomp($off, (string) $lot->qty, 4) > 0 ? (string) $lot->qty : $off;
                $back[$lot->batch_id] = bcsub($off, $take, 4);
                $lot->setAttribute('qty', bcsub((string) $lot->qty, $take, 4)); // ⓘ কেবল দেখানোর জন্য, save নয়
            }

            return $lot;
        })->filter(fn (ProductionOrderLot $lot): bool => bccomp((string) $lot->qty, '0', 4) > 0)->reverse()->values();
    }

    /**
     * লট ছাড়া কাঁচামাল — লট না-ধরা পণ্য (লবণ, পানি): গাছে নাম আর পরিমাণ থাকে, লট "—", যাতে তালিকা অসম্পূর্ণ না দেখায়।
     *
     * @return list<array{product: mixed, qty: string}>
     */
    private function unlottedInputs(ProductionOrder $order): array
    {
        $lotted = $order->lots()->where('direction', ProductionOrderLot::IN)->pluck('product_id')->all();

        return $order->moves()->whereIn('kind', [ProductionOrderMove::ISSUE, ProductionOrderMove::RETURN])
            ->whereNotIn('product_id', $lotted === [] ? [0] : $lotted)
            ->with('product')->get()
            ->groupBy('product_id')
            ->map(fn ($moves) => ['product' => $moves->first()->product, 'qty' => $moves->reduce(fn (string $s, $m) => $m->kind === ProductionOrderMove::RETURN
                ? bcsub($s, (string) $m->qty, 4) : bcadd($s, (string) $m->qty, 4), '0')])
            ->filter(fn (array $row): bool => bccomp($row['qty'], '0', 4) > 0)
            ->values()->all();
    }

    /**
     * লটটা মজুদ থেকে আর কোথায় বেরোল — উৎপাদনে ঢোকা বাদে (সেটা `used_in`-এ): বিক্রি, চালান, স্থানান্তর, সমন্বয়।
     *
     * @return list<array{source_type: string, source_id: int, document_no: ?string, date: mixed, qty: string}>
     */
    private function wentOut(Batch $batch): array
    {
        return StockMovement::query()->withoutGlobalScopes(StockService::VIEW_WALLS)
            ->where('batch_id', $batch->id)
            ->where('floor_change', '<', 0)
            ->where('source_type', '!=', ProductionOrder::STOCK_SOURCE)
            ->orderBy('trx_date')->orderBy('id')
            ->get(['source_type', 'source_id', 'document_no', 'trx_date', 'floor_change'])
            ->groupBy(fn (StockMovement $m) => $m->source_type.'#'.$m->source_id)
            ->map(fn ($rows) => [
                'source_type' => (string) $rows->first()->source_type,
                'source_id' => (int) $rows->first()->source_id,
                'document_no' => $rows->first()->document_no,
                'date' => $rows->first()->trx_date,
                'qty' => bcmul($rows->reduce(fn (string $s, StockMovement $m) => bcadd($s, (string) $m->floor_change, 4), '0'), '-1', 4),
            ])
            ->values()->all();
    }
}
