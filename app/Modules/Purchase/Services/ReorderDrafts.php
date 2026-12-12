<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Support\DocumentStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchase\Models\PurchaseBillLine;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Purchase\Models\PurchaseOrderLine;
use Illuminate\Support\Carbon;

/**
 * ⭐ কম স্টক → ক্রয়াদেশের খসড়া — রিটেইল পরিকল্পনা অংশ ৬, কাজ ৩ (কোঅর্ডিনেটর, 12 Dec 2026)।
 *
 * ── কী আর কতটা — [[StockReports::replenishment()]]-এর হুবহু নিয়ম ─────────────────
 * - কোন পণ্য: পুনঃক্রয়ের স্তর বলা আছে (`reorder_level > 0`) আর বেচা-যোগ্য মজুদ স্তরে বা নিচে।
 * - কতটা: সর্বোচ্চ মজুদ বলা থাকলে সর্বোচ্চ − (হাতে + পথে); নইলে একবারের অর্ডার (`reorder_qty`); নইলে স্তর − (হাতে + পথে)।
 *
 * ── ⛔ যা রিপোর্টে নেই, এখানে আছে: "পথে" ────────────────────────────────
 * আগে দেওয়া, এখনো না-আসা ক্রয়াদেশ (খসড়া বা পাকা) বাদ যায় — নইলে প্রতিবার চাপলে একই ঘাটতির আরেকটা আদেশ হত, আর সপ্তাহ
 * শেষে তিন গুণ মাল আসত। ⓘ হাতে + পথে স্তরের উপরে থাকলে পণ্যটা বাদ, কারণসহ।
 *
 * ── কার কাছ থেকে, কত দরে ───────────────────────────────────────────────
 * শেষ যে সরবরাহকারীর বিলে (খাতায় বসা) পণ্যটা কেনা হয়েছিল, তার কাছে, সেই বিলের দরে। ⛔ কখনো না কেনা পণ্যে আন্দাজে
 * সরবরাহকারী বসানো হয় না — বাদ, কারণ "সরবরাহকারী জানা নেই"।
 *
 * ⛔ কেবল খসড়া — কোনো আদেশ নিজে পাকা হয় না; পাকা করা আর সই আগের মতোই মানুষের হাতে ([[PurchaseOrderService::confirm()]])।
 */
final class ReorderDrafts
{
    public const ON_ORDER = 'on_order';

    public const NO_SUPPLIER = 'no_supplier';

    public const NO_QTY = 'no_qty';

    public function __construct(
        private readonly PurchaseOrderService $orders,
        private readonly StockService $stock,
        private readonly AuditEngine $audit,
    ) {}

    /**
     * @return array{orders: list<PurchaseOrder>, skipped: list<array{product_id: int, reason: string}>}
     */
    public function draft(?Warehouse $warehouse = null, Carbon|string|null $on = null): array
    {
        $warehouse ??= Warehouse::query()->where('is_default', true)->first();
        $states = $this->stock->statesForAll();
        $onOrder = $this->onOrder();

        $bySupplier = [];
        $skipped = [];

        $products = Product::query()->where('is_active', true)->where('reorder_level', '>', 0)->orderBy('code')->get();

        foreach ($products as $product) {
            $available = (string) ($states[(int) $product->id]['available'] ?? '0');
            $level = (string) $product->reorder_level;

            if (bccomp($available, $level, 4) > 0) {
                continue; // ⓘ কম নয় — তালিকাতেই নেই
            }

            $coming = $onOrder[(int) $product->id] ?? '0';
            $cover = bcadd($available, $coming, 4);

            if (bccomp($cover, $level, 4) > 0) {
                $skipped[] = ['product_id' => (int) $product->id, 'reason' => self::ON_ORDER];

                continue;
            }

            $qty = match (true) {
                $product->max_level !== null && bccomp((string) $product->max_level, '0', 4) > 0 => bcsub((string) $product->max_level, $cover, 4),
                $product->reorder_qty !== null && bccomp((string) $product->reorder_qty, '0', 4) > 0 => (string) $product->reorder_qty,
                default => bcsub($level, $cover, 4),
            };

            if (bccomp($qty, '0', 4) <= 0) {
                $skipped[] = ['product_id' => (int) $product->id, 'reason' => self::NO_QTY];

                continue;
            }

            $last = $this->lastBought((int) $product->id);

            if ($last === null) {
                $skipped[] = ['product_id' => (int) $product->id, 'reason' => self::NO_SUPPLIER];

                continue;
            }

            $bySupplier[$last['supplier_id']][] = [
                'product_id' => (int) $product->id,
                'ordered_qty' => $qty,
                'rate' => $last['rate'],
                'narration' => __('purchase::message.reorder_line', ['available' => self::plain($available), 'level' => self::plain($level), 'coming' => self::plain($coming)]),
            ];
        }

        $made = [];

        foreach ($bySupplier as $supplierId => $lines) {
            $order = $this->orders->create([
                'supplier_id' => $supplierId,
                'warehouse_id' => $warehouse?->id,
                'trx_date' => Carbon::parse($on ?? now())->toDateString(),
                'narration' => __('purchase::message.reorder_narration'),
            ], $lines);

            $this->audit->recordAction($order, 'reorder_drafted', __('purchase::message.reorder_drafted', ['count' => count($lines)]));
            $made[] = $order;
        }

        return ['orders' => $made, 'skipped' => $skipped];
    }

    /**
     * পণ্য ধরে "পথে" — খসড়া বা পাকা ক্রয়াদেশের সারিতে যা এখনো আসেনি ([[PurchaseOrderLine::pendingQty()]])।
     *
     * @return array<int, string>
     */
    private function onOrder(): array
    {
        $pending = [];

        PurchaseOrderLine::query()
            ->whereHas('order', fn ($q) => $q->whereIn('status', [DocumentStatus::DRAFT, DocumentStatus::CONFIRMED]))
            ->get()
            ->each(function (PurchaseOrderLine $line) use (&$pending): void {
                $id = (int) $line->product_id;
                $pending[$id] = bcadd($pending[$id] ?? '0', $line->pendingQty(), 4);
            });

        return $pending;
    }

    /**
     * শেষ যে বিলে (খাতায় বসা) পণ্যটা কেনা — তার সরবরাহকারী আর দর।
     *
     * @return array{supplier_id: int, rate: string}|null
     */
    private function lastBought(int $productId): ?array
    {
        $line = PurchaseBillLine::query()
            ->where('product_id', $productId)
            ->whereHas('bill', fn ($q) => $q->whereIn('status', DocumentStatus::POSTED))
            ->with('bill:id,supplier_id')
            ->latest('id')
            ->first();

        if ($line === null || $line->bill === null || $line->bill->supplier_id === null) {
            return null;
        }

        return ['supplier_id' => (int) $line->bill->supplier_id, 'rate' => (string) $line->rate];
    }

    /** "12.5000" → "12.5", "10.0000" → "10" — সারির লেখায় পড়ার মতো */
    private static function plain(string $n): string
    {
        return str_contains($n, '.') ? rtrim(rtrim($n, '0'), '.') : $n;
    }
}
