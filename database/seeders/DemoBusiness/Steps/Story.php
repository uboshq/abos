<?php

declare(strict_types=1);

namespace Database\Seeders\DemoBusiness\Steps;

use Database\Seeders\DemoBusiness\BusinessFile;
use Database\Seeders\DemoBusiness\DemoRun;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Purchase\Models\Payment;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Purchase\Services\DirectPurchaseService;
use App\Modules\Purchase\Services\PaymentService;
use App\Modules\Sales\Models\Collection;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\DeliveryOrder;
use App\Modules\Sales\Models\InvoiceExtra;
use App\Modules\Sales\Models\InvoiceRx;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\CollectionService;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\SalesReturnService;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Supplier\Services\LabourCost;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The shop's last days, row by row, through the services behind the screens - so stock, dues, cash and the books move as they
 * would by hand, and balance.
 *
 *   purchase  DirectPurchaseService (bill + goods in; lots and pieces named; paid from the main till)
 *   sale      PosService - the counter (cash or part-paid on a named customer; serial pieces named or the oldest in stock)
 *   collect   CollectionService create + confirm          pay      PaymentService create + confirm
 *   expense   VoucherService payment voucher + post        return   SalesReturnService create + confirm, bound to its sale
 *   close_day a counter shift opened before the day's first row and closed here, counted at what the till should hold
 *   po / order / do   a depot's own papers - PO → GRN → bill, SO → challan → bill, a delivery order ([[PaperChains]])
 *
 * Each row writes its mark (demo:<kind>:<index>) on its paper - supplier bill no, narration or counter key - and a row whose mark
 * is found is skipped, so a second run adds nothing. A row the books refuse is rolled back alone (savepoint), counted as failed
 * and its reason noted; the run goes on and the command prints it - never silently dropped.
 */
final class Story implements DemoStep
{
    private int $tillAccount = 0;

    private CashTill $till;

    public function __construct(
        private readonly DirectPurchaseService $purchases,
        private readonly PosService $counter,
        private readonly CollectionService $collections,
        private readonly PaymentService $payments,
        private readonly VoucherService $vouchers,
        private readonly SalesReturnService $returns,
        private readonly ShiftService $shifts,
        private readonly CashTillService $tills,
        private readonly StockService $stock,
        private readonly PaperChains $chains,
    ) {}

    public function run(DemoRun $run): void
    {
        $this->till = $this->tills->ensurePrimaryTill();
        $this->tillAccount = (int) $this->till->account_id;
        $story = $run->file->story();
        $this->assertSameOrder($run, $story);
        $closes = $this->closesByDay($story);

        // ⓘ an earlier run's purchases (before the put-away step) still wait unplaced - shelved now, once (nothing waits after)
        $earlier = PurchaseBill::query()->where('supplier_bill_no', 'like', 'demo:'.$run->file->kind.':%')->orderBy('id')->get();
        foreach ($earlier as $bill) {
            $this->putAway($bill, $bill->trx_date?->toDateString() ?? now()->toDateString());
        }

        foreach ($story as $i => $row) {
            $day = (int) $row['day'];
            // the day's shift opens before its first row, so the close counts that day's cash - also a quiet day whose only row
            // is its close (mgo run 2: five such days in electronics found no shift)
            if (isset($closes[$day]) && $closes[$day] >= $i && $this->firstRowOf($story, $day) === $i && ! $this->done($run, $story[$closes[$day]], $closes[$day])) {
                $this->openShift($run, $closes[$day]);
            }
            if ($this->done($run, $row, $i)) {
                $run->count('story rows already there');

                continue;
            }
            try {
                DB::transaction(fn () => $this->play($run, $row, $i));
                $run->count('story: '.$row['do']);
            } catch (ValidationException|\RuntimeException|\LogicException $e) {
                $run->count('story rows failed');
                $run->note("story[{$i}] {$row['do']} (day {$day}): ".$this->reason($e));
            }
        }
    }

    /** @param array<string, mixed> $row */
    private function play(DemoRun $run, array $row, int $i): void
    {
        match ($row['do']) {
            'purchase' => $this->purchase($run, $row, $i),
            'sale' => $this->sale($run, $row, $i),
            'collect' => $this->collect($run, $row, $i),
            'pay' => $this->pay($run, $row, $i),
            'expense' => $this->expense($run, $row, $i),
            'return' => $this->giveBack($run, $row, $i),
            'close_day' => $this->closeDay($run, $row, $i),
            'po' => $this->chains->po($run, $row, $i),
            'order' => $this->chains->order($run, $row, $i),
            'do' => $this->chains->deliveryOrder($run, $row, $i),
        };
    }

    /**
     * A row is found again by its place in the story ([[DemoRun::mark()]]), so a file whose rows were moved, added in the
     * middle or taken out would silently match the wrong rows and place some twice (CO 20 Dec 2026, mgo run 2). Before any
     * row runs, every row an earlier run made must still be the same row: the same action, the same goods and quantities,
     * or the same amount. One that is not stops the whole run - the command's transaction takes back everything.
     *
     * @param  list<array<string, mixed>>  $story
     */
    private function assertSameOrder(DemoRun $run, array $story): void
    {
        $prefix = 'demo:'.$run->file->kind.':';
        // the first table to claim a mark owns it: a sale's own cash receipt or voucher may carry the sale's narration
        $sources = [
            'purchase' => [PurchaseBill::query()->with('lines'), 'supplier_bill_no'],
            'sale' => [SalesInvoice::query()->with('lines'), 'narration'],
            'return' => [SalesReturn::query()->with('lines'), 'narration'],
            'collect' => [Collection::query(), 'narration'],
            'pay' => [Payment::query(), 'narration'],
            'close_day' => [CounterShift::query(), 'narration'],
            'expense' => [Voucher::query()->where('type', Voucher::PAYMENT), 'narration'],
            'po' => [PurchaseOrder::query()->with('lines'), 'narration'],
            'order' => [SalesOrder::query()->with('lines'), 'narration'],
            'do' => [DeliveryOrder::query()->with('lines'), 'narration'],
        ];
        $made = [];
        foreach ($sources as $do => [$query, $column]) {
            foreach ($query->where($column, 'like', $prefix.'%')->get() as $record) {
                $index = substr((string) $record->{$column}, strlen($prefix));
                if (ctype_digit($index) && ! isset($made[(int) $index])) {
                    $made[(int) $index] = [$do, $record];
                }
            }
        }

        $changed = [];
        foreach ($made as $i => [$do, $record]) {
            $row = $story[$i] ?? null;
            $why = match (true) {
                $row === null => 'the file has no such row any more',
                $row['do'] !== $do => "an earlier run made a {$do} here, the file now says {$row['do']}",
                default => $this->differs($run, $row, $do, $record),
            };
            if ($why !== null) {
                $changed[] = "story[{$i}]: {$why}";
            }
        }
        if ($changed !== []) {
            ksort($changed);
            throw new \RuntimeException('The story order changed since an earlier run on this company - rows would be placed twice. '
                .'Load the file into a new company code (or put the rows back in their old order). '.implode('; ', array_slice($changed, 0, 5))
                .(count($changed) > 5 ? ' (and '.(count($changed) - 5).' more)' : ''));
        }
    }

    /**
     * Why a row an earlier run made is not this file row - null when it is the same.
     *
     * @param  array<string, mixed>  $row
     */
    private function differs(DemoRun $run, array $row, string $do, object $record): ?string
    {
        if (in_array($do, ['purchase', 'sale', 'return', 'po', 'order', 'do'], true)) {
            $want = [];
            foreach ($row['lines'] as $line) {
                $id = $run->products[$line[0]]->id ?? null;
                if ($id === null) {
                    return "product {$line[0]} is not in the company";
                }
                $want[$id] = bcadd($want[$id] ?? '0', (string) $line[1], 4);
            }
            $have = [];
            foreach ($record->lines as $line) {
                // ⓘ an order's line keeps its quantity as ordered_qty (PO, SO), a delivery order's as qty
                $have[$line->product_id] = bcadd($have[$line->product_id] ?? '0', (string) ($line->qty ?? $line->ordered_qty), 4);
            }
            ksort($want);
            ksort($have);

            return $want === $have ? null : 'its goods or quantities are not the ones in the file';
        }
        if (in_array($do, ['collect', 'pay', 'expense'], true)) {
            return bccomp((string) $record->amount, (string) $row['amount'], 4) === 0
                ? null : 'it was '.$record->amount.', the file now says '.$row['amount'];
        }

        return null;
    }

    /** @param array<string, mixed> $row */
    private function done(DemoRun $run, array $row, int $i): bool
    {
        $mark = $run->mark($i);

        return match ($row['do']) {
            'purchase' => PurchaseBill::query()->where('supplier_bill_no', $mark)->exists(),
            'sale' => SalesInvoice::query()->where('narration', $mark)->exists(),
            'collect' => Collection::query()->where('narration', $mark)->exists(),
            'pay' => Payment::query()->where('narration', $mark)->exists(),
            'expense' => Voucher::query()->where('narration', $mark)->exists(),
            'return' => SalesReturn::query()->where('narration', $mark)->exists(),
            'close_day' => CounterShift::query()->where('narration', $mark)->where('status', CounterShift::CLOSED)->exists(),
            'po' => PurchaseOrder::query()->where('narration', $mark)->exists(),
            'order' => SalesOrder::query()->where('narration', $mark)->exists(),
            'do' => DeliveryOrder::query()->where('narration', $mark)->exists(),
            default => false,
        };
    }

    /** @param array<string, mixed> $row */
    private function purchase(DemoRun $run, array $row, int $i): void
    {
        $date = $run->day((int) $row['day'], $i);
        $lines = [];
        $total = '0';
        foreach ($row['lines'] as $line) {
            $product = $run->products[$line[0]];
            $spec = $run->file->product((string) $line[0]);
            $rate = (string) ($line[2] ?? $spec['purchase_price']);
            $lines[] = array_filter([
                'product_id' => $product->id, 'unit_id' => $product->unit_id, 'qty' => (string) $line[1], 'free_qty' => '0',
                'rate' => $rate, 'sales_price' => (string) $spec['sale_price'], 'tax' => '0',
                'batch_no' => $product->track_batch ? 'L'.$date->format('ymd').'-'.$line[0] : null,
                'expiry_date' => $product->track_batch ? $date->addDays((int) ($spec['expiry_days'] ?? 365))->toDateString() : null,
                'serials' => $product->track_serial ? array_map('strval', (array) ($line[3] ?? [])) : null,
                'serial_kind' => $product->track_serial ? ($spec['serial_kind'] ?? 'imei') : null,
            ], fn ($v) => $v !== null);
            $total = bcadd($total, bcmul((string) $line[1], $rate, 4), 4);
        }
        $bought = $this->purchases->complete([
            'supplier_id' => $run->suppliers[$row['supplier']]->id,
            'warehouse_id' => $run->warehouse($row['branch'] ?? null)->id,
            'trx_date' => $date->toDateString(),
            'supplier_bill_no' => $run->mark($i),
            'paid_now' => $this->paid($row['paid'] ?? 0, $total),
            'paid_from_account_id' => $this->tillAccount,
        ] + $this->unloading($row), $lines);
        $this->putAway($bought['bill'], $date->toDateString());
    }

    /**
     * The shop shelves what it bought the same day - the Stock Placement screen's own step ([[StockService::place()]], as
     * [[StockPlacementController::placeLines()]] calls it). Without it a direct purchase's goods wait "unplaced" and are not
     * sellable (mgo run 2, CO 20 Dec 2026: every branch sold its opening stock, then "available 0" though it had bought more).
     */
    private function putAway(PurchaseBill $bill, string $day): void
    {
        $waiting = StockMovement::query()->withoutGlobalScopes(StockService::VIEW_WALLS)
            ->where('company_id', $bill->company_id)->where('source_id', $bill->id)->where('source_type', 'like', PurchaseBill::STOCK_SOURCE.'%')
            ->groupBy('product_id', 'warehouse_id', 'batch_id', 'source_type')
            ->selectRaw('product_id, warehouse_id, batch_id, source_type, SUM(unplaced_change) AS qty, SUM(unplaced_free_change) AS free')
            ->get();
        foreach ($waiting as $row) {
            if (bccomp((string) $row->qty, '0', 4) <= 0 && bccomp((string) $row->free, '0', 4) <= 0) {
                continue;
            }
            $this->stock->place(
                product: Product::query()->findOrFail($row->product_id),
                warehouse: Warehouse::query()->withoutGlobalScopes()->findOrFail($row->warehouse_id),
                qty: bccomp((string) $row->qty, '0', 4) > 0 ? (string) $row->qty : '0',
                sourceType: (string) $row->source_type,
                sourceId: (int) $bill->id,
                date: $day,
                documentNo: (string) $bill->document_no,
                batch: $row->batch_id === null ? null : Batch::query()->withoutGlobalScopes()->find($row->batch_id),
                freeQty: bccomp((string) $row->free, '0', 4) > 0 ? (string) $row->free : '0',
            );
        }
    }

    /** @param array<string, mixed> $row */
    private function sale(DemoRun $run, array $row, int $i): void
    {
        $warehouse = $run->warehouse($row['branch'] ?? null);
        $wholesale = ($row['price'] ?? 'retail') === 'wholesale';
        $lines = [];
        $total = '0';
        foreach ($row['lines'] as $line) {
            $product = $run->products[$line[0]];
            $spec = $run->file->product((string) $line[0]);
            // ⓘ the product's own price - retail, or wholesale on a wholesale bill; a story never names its own rate ([[BusinessFile]])
            $byWholesale = $wholesale && isset($spec['wholesale_price']) && bccomp((string) $spec['wholesale_price'], '0', 4) > 0;
            $rate = (string) ($byWholesale ? $spec['wholesale_price'] : $spec['sale_price']);
            $one = ['product_id' => $product->id, 'qty' => (string) $line[1], 'rate' => $rate];
            if ($byWholesale) {
                // the counter's wholesale switch marks each line so ([[PosController::wholesaleLines()]])
                $one['price_basis'] = InvoiceExtra::WHOLESALE;
            }
            if ($product->track_serial) {
                $one['serials'] = (array) ($line[3] ?? []) ?: $this->oldestPieces($product, $warehouse, (int) $line[1]);
            }
            $lines[] = $one;
            $total = bcadd($total, bcmul((string) $line[1], $rate, 4), 4);
        }
        $sold = $this->counter->checkout([
            'warehouse_id' => $warehouse->id,
            'customer_id' => isset($row['customer']) ? $run->customers[$row['customer']]->id : null,
            'account_id' => $this->tillAccount,
            'paid' => $this->paid($row['paid'] ?? 'all', $total),
            'narration' => $run->mark($i),
            'idempotency_key' => $run->mark($i),
            'trx_date' => $run->day((int) $row['day'], $i)->toDateString(),
        ], $lines);
        if (filled($row['rx']['doctor'] ?? null)) {
            // the prescription behind a controlled medicine, kept on the bill as the counter's keepRx() does ([[CounterRx]])
            InvoiceRx::query()->create(['company_id' => $sold['invoice']->company_id, 'invoice_id' => $sold['invoice']->id,
                'doctor' => mb_substr((string) $row['rx']['doctor'], 0, 120), 'patient' => $row['rx']['patient'] ?? null, 'has_photo' => false]);
        }
        if ($wholesale) {
            // the bill remembers it was wholesale, as the counter's keepSaleKind() does
            InvoiceExtra::query()->updateOrCreate(['invoice_id' => $sold['invoice']->id],
                ['company_id' => $sold['invoice']->company_id, 'sale_kind' => InvoiceExtra::WHOLESALE]);
        }
    }

    /** @param array<string, mixed> $row */
    private function collect(DemoRun $run, array $row, int $i): void
    {
        $collection = $this->collections->create([
            'customer_id' => $run->customers[$row['customer']]->id, 'trx_date' => $run->day((int) $row['day'], $i)->toDateString(),
            'amount' => (string) $row['amount'], 'instrument' => 'cash', 'account_id' => $this->tillAccount, 'narration' => $run->mark($i),
        ], []);
        $this->collections->confirm($collection);
    }

    /** @param array<string, mixed> $row */
    private function pay(DemoRun $run, array $row, int $i): void
    {
        $payment = $this->payments->create([
            'supplier_id' => $run->suppliers[$row['supplier']]->id, 'trx_date' => $run->day((int) $row['day'], $i)->toDateString(),
            'amount' => (string) $row['amount'], 'instrument' => 'cash', 'account_id' => $this->tillAccount, 'narration' => $run->mark($i),
        ], []);
        // ⛔ the one who proposed a supplier payment does not pay it (three hands) - the shop's accounts clerk confirms it
        $this->asTheSecondHand($run, fn () => $this->payments->confirm($payment));
    }

    /** @param array<string, mixed> $row */
    private function expense(DemoRun $run, array $row, int $i): void
    {
        $code = BusinessFile::EXPENSE_HEADS[$row['head']] ?? (string) $row['head'];
        $head = StandardChart::find($code) ?? throw new \RuntimeException("expense head {$row['head']} ({$code}) is not in the chart");
        $amount = (string) $row['amount'];
        $voucher = $this->vouchers->create(
            ['type' => Voucher::PAYMENT, 'trx_date' => $run->day((int) $row['day'], $i)->toDateString(), 'narration' => $run->mark($i),
                'instrument' => 'cash', 'branch_id' => $run->branch($row['branch'] ?? null)->id],
            [['account_id' => $head->id, 'debit' => $amount, 'credit' => '0', 'narration' => $row['note'] ?? null],
                ['account_id' => $this->tillAccount, 'debit' => '0', 'credit' => $amount]],
        );
        $this->vouchers->post($voucher);
    }

    /** @param array<string, mixed> $row */
    private function giveBack(DemoRun $run, array $row, int $i): void
    {
        $sale = SalesInvoice::query()->where('narration', $run->mark((int) $row['of']))->first()
            ?? throw new \RuntimeException("the sale story[{$row['of']}] it returns from is not there");
        $lines = [];
        foreach ($row['lines'] as $line) {
            $lines[] = array_filter(['product_id' => $run->products[$line[0]]->id, 'qty' => (string) $line[1], 'free_qty' => '0',
                'serials' => isset($line[3]) ? array_map('strval', (array) $line[3]) : null], fn ($v) => $v !== null);
        }
        $return = $this->returns->create([
            'customer_id' => $sale->customer_id, 'sales_invoice_id' => $sale->id, 'warehouse_id' => $sale->warehouse_id,
            'trx_date' => $run->day((int) $row['day'], $i)->toDateString(), 'narration' => $run->mark($i),
            'reason_code_id' => $this->returnReason($run)->id, 'reason_note' => $row['note'] ?? 'Demo return',
        ], $lines);
        $this->returns->confirm($return);
    }

    /** @param array<string, mixed> $row */
    private function closeDay(DemoRun $run, array $row, int $i): void
    {
        $shift = CounterShift::query()->where('narration', $run->mark($i))->where('status', CounterShift::OPEN)->first()
            ?? throw new \RuntimeException('no shift was opened for this day (another shift of the same user or till was open)');
        $expected = (string) $this->shifts->figures($shift)['expected'];
        // ⓘ the shift keeps the times the service gave it (now): its own report counts bills by those times, so a back-dated
        //   shift would show none
        $this->shifts->close($shift, $expected, $run->mark($i));
    }

    private function openShift(DemoRun $run, int $closeIndex): void
    {
        $this->closeLeftover($run);
        if ($this->shifts->openFor((int) $run->user->id) !== null || CounterShift::query()->open()->where('cash_till_id', $this->till->id)->exists()) {
            $run->note("story[{$closeIndex}] close_day: a shift of this user or till is already open - the day is not opened");

            return;
        }
        // the drawer is counted at what the till's books hold when the day starts
        $balance = $this->till->balance();
        $this->shifts->open($this->till, $balance, $run->mark($closeIndex));
    }

    /**
     * A day of this demo whose close never happened (its close row failed or an earlier run stopped) leaves its shift open, and
     * no later day could open one. Such a shift - this kind's mark, this user - is closed now, counted at what the till should
     * hold, and noted. A shift that is not this demo's own is never touched.
     */
    private function closeLeftover(DemoRun $run): void
    {
        $left = CounterShift::query()->open()->where('user_id', $run->user->id)
            ->where('narration', 'like', 'demo:'.$run->file->kind.':%')->get();
        foreach ($left as $shift) {
            $this->shifts->close($shift, (string) $this->shifts->figures($shift)['expected'], (string) $shift->narration);
            $run->note("a shift left open by {$shift->narration} was closed before the next day");
        }
    }

    /** @param \Closure(): mixed $work */
    private function asTheSecondHand(DemoRun $run, \Closure $work): void
    {
        $checker = $run->checker ?? throw new \RuntimeException('the shop has no second person to confirm this');
        Auth::setUser($checker);
        try {
            $work();
        } finally {
            Auth::setUser($run->user);
        }
    }

    /**
     * The unloading of a direct purchase must be answered before the bill confirms. The file's 'unloading' => amount means the
     * shop paid the labour in cash from the main till; left out, the supplier's people unloaded it.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function unloading(array $row): array
    {
        if (isset($row['unloading']) && is_numeric($row['unloading']) && bccomp((string) $row['unloading'], '0', 2) > 0) {
            return ['unload_mode' => LabourCost::CASH, 'unload_amount' => (string) $row['unloading'], 'unload_account_id' => $this->tillAccount,
                'unload_payee' => 'Unloading labour'];
        }

        return ['unload_mode' => LabourCost::SUPPLIER];
    }

    /**
     * @param  list<array<string, mixed>>  $story
     * @return array<int, int> day => index of its close_day row
     */
    private function closesByDay(array $story): array
    {
        $closes = [];
        foreach ($story as $i => $row) {
            if ($row['do'] === 'close_day') {
                $closes[(int) $row['day']] ??= $i;
            }
        }

        return $closes;
    }

    /** @param list<array<string, mixed>> $story */
    private function firstRowOf(array $story, int $day): ?int
    {
        foreach ($story as $i => $row) {
            if ((int) $row['day'] === $day) {
                return $i;
            }
        }

        return null;
    }

    /** @return list<string> the oldest pieces of a serial product still on the shelf of this store */
    private function oldestPieces(Product $product, Warehouse $warehouse, int $qty): array
    {
        return SerialNumber::query()->where('product_id', $product->id)->where('warehouse_id', $warehouse->id)
            ->where('status', SerialNumber::IN_STOCK)->orderBy('id')->limit($qty)->pluck('serial_no')->map(fn ($s) => (string) $s)->all();
    }

    /** A sales-return reason that puts the goods back on the shelf without a second signature - the company's own, or a demo one. */
    private function returnReason(DemoRun $run): ReasonCode
    {
        $found = ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->active()
            ->where('returns_to_stock', true)->where('needs_approval', false)->where('needs_lot', false)->orderBy('id')->first();

        return $found ?? ReasonCode::query()->create(['code' => 'DEMO-RET', 'name_en' => 'Customer changed mind', 'name_bn' => 'ক্রেতা মত বদলেছেন',
            'context' => ReasonCode::SALES_RETURN, 'returns_to_stock' => true, 'needs_approval' => false, 'visible_to_customer' => true,
            'needs_note' => false, 'needs_lot' => false, 'is_active' => true, 'created_by' => $run->user->id]);
    }

    /** 'all' = the whole bill, a number = that much (never above the bill), 0 = nothing now. */
    private function paid(mixed $paid, string $total): string
    {
        if ($paid === 'all') {
            return $total;
        }
        $paid = is_numeric($paid) ? (string) $paid : '0';

        return bccomp($paid, $total, 4) > 0 ? $total : $paid;
    }

    private function reason(\Throwable $e): string
    {
        if ($e instanceof ValidationException) {
            return implode(' | ', array_map(fn ($m) => implode(' ', (array) $m), $e->errors()));
        }

        return class_basename($e).': '.$e->getMessage();
    }
}
