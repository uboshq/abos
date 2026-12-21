<?php

declare(strict_types=1);

namespace Database\Seeders\DemoBusiness\Steps;

use Database\Seeders\DemoBusiness\DemoRun;
use App\Core\Support\DocumentStatus;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchase\Models\PurchaseReceipt;
use App\Modules\Purchase\Services\PurchaseOrderService;
use App\Modules\Purchase\Services\PurchaseReceiptService;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\DeliveryOrderService;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\SalesOrderService;
use App\Modules\Sales\Services\SalesPrice;
use App\Modules\Supplier\Services\LabourCost;

/**
 * ⭐ A depot's own papers, row by row, for the demo story ([[Story]]; CO 20 Dec 2026) - each through the service behind its screen:
 *
 *   po     purchase order (confirmed) → goods received (GRN, confirmed) → its purchase bill (confirmAndBill) → shelved
 *   order  sales order (confirmed) → challan (confirmed, goods out) → bill from the challan (confirmed);
 *          'until' => 'order' | 'challan' stops earlier, so the open lists show a real paper waiting
 *   do     a delivery order written and submitted (the dealer's request); after the run commits the system's own listener holds
 *          its goods and checks the account, and it waits on the depot desk for the counter - the demo never bills it
 *
 * The row's mark (demo:<kind>:<index>) sits on the first paper's narration (PO, SO or DO) - [[Story::done()]] finds it there.
 * The later papers carry no mark: a challan or bill with it would read as a "sale" row to the order guard.
 * ⓘ Prices: a PO line names its rate or takes the product's purchase price; an order or DO line never names one - the order is
 *   at the price the system gives that customer ([[SalesPrice]]), so the bill's price check sees no cut.
 * ⛔ A DO is never billed inside the run: its approval signal fires after the commit (DB::afterCommit), and its listener would then
 *   hold goods again for a DO already billed.
 */
final class PaperChains
{
    public function __construct(
        private readonly PurchaseOrderService $orders,
        private readonly PurchaseReceiptService $receipts,
        private readonly SalesOrderService $salesOrders,
        private readonly DeliveryChallanService $challans,
        private readonly SalesInvoiceService $invoices,
        private readonly DeliveryOrderService $deliveryOrders,
        private readonly SalesPrice $prices,
        private readonly StockService $stock,
    ) {}

    /** @param array<string, mixed> $row */
    public function po(DemoRun $run, array $row, int $i): void
    {
        $date = $run->day((int) $row['day'], $i);
        $warehouse = $run->warehouse($row['branch'] ?? null);
        $lines = [];
        $codes = [];
        foreach ($row['lines'] as $line) {
            $product = $run->products[$line[0]];
            $codes[$product->id] = (string) $line[0];
            $lines[] = ['product_id' => $product->id, 'ordered_qty' => (string) $line[1],
                'rate' => (string) ($line[2] ?? $run->file->product((string) $line[0])['purchase_price'])];
        }
        $order = $this->orders->create(['supplier_id' => $run->suppliers[$row['supplier']]->id, 'warehouse_id' => $warehouse->id,
            'trx_date' => $date->toDateString(), 'expected_on' => $date->toDateString(), 'narration' => $run->mark($i)], $lines);
        $order = $this->orders->confirm($order)->load('lines');

        $received = [];
        foreach ($order->lines as $line) {
            $product = Product::query()->findOrFail($line->product_id);
            $spec = $run->file->product($codes[(int) $line->product_id] ?? (string) $product->code);
            $received[] = array_filter([
                'product_id' => $line->product_id, 'purchase_order_line_id' => $line->id, 'received_qty' => (string) $line->ordered_qty,
                'rate' => (string) $line->rate,
                'expiry_date' => $product->track_batch ? $date->addDays((int) ($spec['expiry_days'] ?? 365))->toDateString() : null,
            ], fn ($v) => $v !== null);
        }
        $receipt = $this->receipts->create(['purchase_order_id' => $order->id, 'warehouse_id' => $warehouse->id,
            'trx_date' => $date->toDateString(), 'supplier_challan_no' => 'CH-'.$order->document_no, 'unload_mode' => LabourCost::SUPPLIER], $received);
        $done = $this->receipts->confirmAndBill($receipt->fresh());
        if ($done['problem'] !== null) {
            throw new \RuntimeException('the goods came in but the bill stopped: '.$done['problem']);
        }
        $this->shelve($done['receipt'], $date->toDateString());
    }

    /** @param array<string, mixed> $row */
    public function order(DemoRun $run, array $row, int $i): void
    {
        $date = $run->day((int) $row['day'], $i)->toDateString();
        $warehouse = $run->warehouse($row['branch'] ?? null);
        $customer = $run->customers[$row['customer']];
        $lines = [];
        foreach ($row['lines'] as $line) {
            $product = $run->products[$line[0]];
            $lines[] = ['product_id' => $product->id, 'ordered_qty' => (string) $line[1],
                'rate' => (string) $this->prices->for($customer, $product, $date)->price];
        }
        $order = $this->salesOrders->create(['customer_id' => $customer->id, 'warehouse_id' => $warehouse->id, 'trx_date' => $date,
            'deliver_on' => $date, 'narration' => $run->mark($i)], $lines);
        $order = $this->salesOrders->confirm($order)->load('lines');
        $until = (string) ($row['until'] ?? 'bill');
        if ($until === 'order' || $order->status !== DocumentStatus::CONFIRMED) {
            return; // ⓘ an order that waits (asked for, or held by a signature the company keeps) - a real state worth showing
        }

        $challan = $this->challans->create(['sales_order_id' => $order->id, 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'trx_date' => $date, 'own_transport' => true],
            $order->lines->map(fn ($l) => ['product_id' => $l->product_id, 'sales_order_line_id' => $l->id,
                'delivered_qty' => (string) $l->ordered_qty, 'rate' => (string) $l->rate])->all());
        $challan = $this->challans->confirm($challan->fresh());
        if ($until === 'challan') {
            return;
        }

        $rates = $order->lines->keyBy('id');
        $bill = $this->invoices->create(['delivery_challan_id' => $challan->id, 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'trx_date' => $date],
            $challan->lines()->get()->map(fn ($l) => ['product_id' => $l->product_id, 'delivery_challan_line_id' => $l->id,
                'qty' => (string) $l->delivered_qty, 'rate' => (string) ($rates->get($l->sales_order_line_id)?->rate ?? $l->rate), 'discount' => '0'])->all());
        $this->invoices->confirm($bill);
    }

    /** @param array<string, mixed> $row */
    public function deliveryOrder(DemoRun $run, array $row, int $i): void
    {
        $order = $this->deliveryOrders->create([
            'customer_id' => $run->customers[$row['customer']]->id, 'warehouse_id' => $run->warehouse($row['branch'] ?? null)->id,
            'trx_date' => $run->day((int) $row['day'], $i)->toDateString(), 'narration' => $run->mark($i),
        ], array_map(fn ($line) => ['product_id' => $run->products[$line[0]]->id, 'qty' => (string) $line[1]], $row['lines']), $run->user);
        $this->deliveryOrders->submit($order, $run->user);
    }

    /**
     * The received goods go on the shelf the same day - the Stock Placement screen's own step ([[StockService::place()]]), as
     * [[Story]] does for a direct purchase: a GRN's goods also wait "unplaced" and are not sellable till then.
     */
    private function shelve(PurchaseReceipt $receipt, string $day): void
    {
        $waiting = StockMovement::query()->withoutGlobalScopes(StockService::VIEW_WALLS)
            ->where('company_id', $receipt->company_id)->where('source_id', $receipt->id)->where('source_type', PurchaseReceipt::STOCK_SOURCE)
            ->groupBy('product_id', 'warehouse_id', 'batch_id')
            ->selectRaw('product_id, warehouse_id, batch_id, SUM(unplaced_change) AS qty, SUM(unplaced_free_change) AS free')
            ->get();
        foreach ($waiting as $row) {
            if (bccomp((string) $row->qty, '0', 4) <= 0 && bccomp((string) $row->free, '0', 4) <= 0) {
                continue;
            }
            $this->stock->place(
                product: Product::query()->findOrFail($row->product_id),
                warehouse: Warehouse::query()->withoutGlobalScopes()->findOrFail($row->warehouse_id),
                qty: bccomp((string) $row->qty, '0', 4) > 0 ? (string) $row->qty : '0',
                sourceType: PurchaseReceipt::STOCK_SOURCE,
                sourceId: (int) $receipt->id,
                date: $day,
                documentNo: (string) $receipt->document_no,
                batch: $row->batch_id === null ? null : Batch::query()->withoutGlobalScopes()->find($row->batch_id),
                freeQty: bccomp((string) $row->free, '0', 4) > 0 ? (string) $row->free : '0',
            );
        }
    }
}
