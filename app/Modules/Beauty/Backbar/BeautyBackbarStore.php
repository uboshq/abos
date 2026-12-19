<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Backbar;

use App\Core\Engines\Backbar\Contracts\BackbarStore;
use App\Core\Support\CompanyContext;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\AppointmentLine;
use App\Modules\Beauty\Models\BackbarUse;
use App\Modules\Beauty\Models\BackbarUseBatch;
use App\Modules\Beauty\Models\ColourFormula;
use App\Modules\Beauty\Models\QueueTicket;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — ব্যাকবারের ডাটা-দরজা ([[\App\Core\Engines\Backbar\BackbarEngine]]): রেসিপি, রঙের ফর্মুলা, আর Inventory-র আসল পথ —
 *   [[StockAdjustmentService::settle()]] (স্টক-বাহির + কারণের খাতে ভাউচার; কারণ "BW-BACKBAR" → ৫১০০ বিক্রীত মালের খরচ)।
 *
 * ⓘ গুদাম = শাখার গুদাম (ডিফল্টটা আগে); না থাকলে কোম্পানির ডিফল্ট।
 * ⓘ ফেরতে উল্টো সারি সেই দরে যা বের হওয়ার মুহূর্তে স্তর থেকে মাপা হয়েছিল ([[CostLayerService::costOf()]])।
 */
final class BeautyBackbarStore implements BackbarStore
{
    public const REASON = 'BW-BACKBAR';

    public function __construct(
        private readonly StockAdjustmentService $adjust,
        private readonly StockService $stock,
        private readonly CostLayerService $costs,
    ) {}

    public function lines(int $bookingId): array
    {
        $booking = Appointment::query()->find($bookingId, ['id', 'branch_id']);
        if ($booking === null) {
            return [];
        }

        return AppointmentLine::query()->where('appointment_id', $bookingId)->orderBy('starts_at')->orderBy('id')->get(['id', 'service_id'])
            ->map(fn ($l): array => ['line_id' => (int) $l->id, 'service_id' => (int) $l->service_id, 'branch_id' => (int) $booking->branch_id, 'appointment_id' => $bookingId])
            ->all();
    }

    public function ticketLines(int $ticketId): array
    {
        $ticket = QueueTicket::query()->withoutGlobalScope('user-branch')->find($ticketId, ['id', 'branch_id', 'services', 'sales_invoice_id']);
        if ($ticket === null) {
            return [];
        }
        $serviceIds = [];
        if ($ticket->sales_invoice_id !== null) {
            // ⓘ বিলের সেবা-লাইন — যা আসলে করা হলো; প্রতিটা একক একবার
            foreach (SalesInvoiceLine::query()->where('sales_invoice_id', $ticket->sales_invoice_id)->orderBy('id')->get(['product_id', 'qty']) as $l) {
                $serviceId = Service::query()->where('product_id', $l->product_id)->value('id');
                for ($i = 0; $serviceId !== null && $i < (int) bcadd((string) $l->qty, '0', 0); $i++) {
                    $serviceIds[] = (int) $serviceId;
                }
            }
        } else {
            // ⓘ বিল ছাড়া শেষ — টোকেনে লেখা নাম/কোড মিলিয়ে; না মিললে বাদ (ভুল মাল কাটার চেয়ে না-কাটা ভালো)
            foreach ((array) $ticket->services as $name) {
                $name = trim(is_array($name) ? (string) ($name['name'] ?? '') : (string) $name);
                $serviceId = $name === '' ? null : Service::query()->where(fn ($q) => $q->where('code', $name)->orWhere('name_en', $name)->orWhere('name_bn', $name))->value('id');
                if ($serviceId !== null) {
                    $serviceIds[] = (int) $serviceId;
                }
            }
        }

        return array_map(fn (int $serviceId, int $seq): array => ['line_id' => null, 'ticket_id' => $ticketId, 'seq' => $seq, 'service_id' => $serviceId,
            'branch_id' => (int) $ticket->branch_id, 'appointment_id' => null], $serviceIds, array_keys($serviceIds));
    }

    public function recipe(int $serviceId): array
    {
        return ServiceRecipe::query()->where('service_id', $serviceId)->orderBy('id')->get(['product_id', 'qty', 'role'])
            ->map(fn ($r): array => ['product_id' => (int) $r->product_id, 'qty' => (string) $r->qty, 'role' => $r->role !== null ? (string) $r->role : null])->all();
    }

    public function formulaGrams(int $bookingId): ?array
    {
        $f = ColourFormula::query()->where('appointment_id', $bookingId)->orderByDesc('id')->first(['shade_grams', 'developer_grams']);
        if ($f === null || ($f->shade_grams === null && $f->developer_grams === null)) {
            return null;
        }

        return ['colour' => $f->shade_grams !== null ? (string) $f->shade_grams : null, 'developer' => $f->developer_grams !== null ? (string) $f->developer_grams : null];
    }

    public function take(array $line, int $productId, string $qty, string $source): string
    {
        $ticket = ($line['line_id'] ?? null) === null;
        $same = BackbarUse::query()->where('product_id', $productId);
        $same = $ticket ? $same->where('queue_ticket_id', $line['ticket_id'])->where('ticket_seq', $line['seq']) : $same->where('appointment_line_id', $line['line_id']);
        if ($same->exists()) {
            return 'already';
        }
        $product = Product::query()->find($productId);
        $warehouse = $this->warehouse((int) $line['branch_id']);
        $row = ['branch_id' => $line['branch_id'], 'appointment_id' => $line['appointment_id'], 'appointment_line_id' => $line['line_id'],
            'queue_ticket_id' => $ticket ? $line['ticket_id'] : null, 'ticket_seq' => $ticket ? $line['seq'] : null,
            'product_id' => $productId, 'warehouse_id' => $warehouse?->id, 'qty' => $qty, 'source' => $source];

        try {
            return DB::transaction(function () use ($row, $product, $warehouse, $qty, $line, $ticket): string {
                $onHand = $product === null || $warehouse === null ? '0' : $this->stock->floorQty($product, $warehouse);
                if ($product === null || $warehouse === null || bccomp($qty, $onHand, 4) > 0) {
                    // ⚠️ মজুদ কম — বের করা নয়, সতর্কতার সারি; সেবা আর বিল থামে না
                    BackbarUse::query()->create([...$row, 'state' => BackbarUse::SHORT,
                        'note' => __('beauty::foh.backbar.short_note', ['have' => rtrim(rtrim($onHand, '0'), '.')])]);

                    return BackbarUse::SHORT;
                }
                $use = BackbarUse::query()->create([...$row, 'state' => BackbarUse::USED,
                    'unit_cost' => bcdiv($this->costs->costOf($product, $qty), $qty, 4)]);
                $movement = $this->adjust->settle($product, $warehouse, bcmul($qty, '-1', 4), $this->reason(), now()->toDateString(),
                    $ticket ? __('beauty::foh.backbar.ticket_narration', ['ticket' => $line['ticket_id']]) : __('beauty::foh.backbar.narration', ['booking' => $line['appointment_id']]));
                $use->forceFill(['stock_movement_id' => $movement?->id])->save();
                $this->recordBatches($use, $movement);

                return BackbarUse::USED;
            });
        } catch (QueryException $e) {
            // ⓘ একই মুহূর্তে দুই ডাক — bwbu_once দেয়াল
            if ((string) $e->getCode() === '23000') {
                return 'already';
            }
            throw $e;
        }
    }

    /**
     * ⭐ সারি 97 — কোন ব্যাচ থেকে কতটা গেল। মজুদ-বাহির আগে-মেয়াদ-আগে নিয়মে কয়েক ব্যাচে ভাগ হতে পারে, আর settle() দেয় কেবল প্রথম
     *   চলাচল; বাকিগুলো একই লেনদেনে তার পরেই লেখা (একই পণ্য, গুদাম, উৎস) — মজুদের তালা ধরা, তাই অন্যের সারি মাঝে আসে না।
     * ⓘ ব্যাচ-না-ধরা পণ্যে কোনো সারি নয়।
     */
    private function recordBatches(BackbarUse $use, ?StockMovement $anchor): void
    {
        if ($anchor === null) {
            return;
        }
        $moves = StockMovement::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->where('product_id', $anchor->product_id)->where('warehouse_id', $anchor->warehouse_id)
            ->where('source_type', $anchor->source_type)->where('source_id', $anchor->source_id)
            ->where('id', '>=', $anchor->id)->where('floor_change', '<', 0)->whereNotNull('batch_id')
            ->orderBy('id')->get(['id', 'batch_id', 'floor_change']);
        foreach ($moves as $m) {
            BackbarUseBatch::query()->create(['backbar_use_id' => $use->id, 'batch_id' => $m->batch_id, 'stock_movement_id' => $m->id,
                'qty' => bcmul((string) $m->floor_change, '-1', 4)]);
        }
    }

    public function returnedLines(int $salesReturnId): array
    {
        $return = SalesReturn::query()->with('lines')->find($salesReturnId);
        if ($return?->sales_invoice_id === null) {
            return [];
        }
        // ⓘ সেবা-পণ্য → সেই সেবার লাইনগুলো, ক্রমে; ফেরত-লাইনের পরিমাণ যতটা, ততগুলো।
        //   ভাগ করা বিলে (দলের বুকিং) লাইন নিজের বিল জানে; না হলে বুকিংয়ের বিল; না হলে ওয়াক-ইন টোকেনের বিল
        $byProduct = [];
        $lines = AppointmentLine::query()->where('sales_invoice_id', $return->sales_invoice_id)->orderBy('starts_at')->orderBy('id')->get(['id', 'service_id']);
        if ($lines->isEmpty()) {
            $booking = Appointment::query()->where('sales_invoice_id', $return->sales_invoice_id)->first(['id']);
            $lines = $booking === null ? collect() : AppointmentLine::query()->where('appointment_id', $booking->id)->orderBy('starts_at')->orderBy('id')->get(['id', 'service_id']);
        }
        foreach ($lines as $l) {
            $productId = Service::query()->whereKey($l->service_id)->value('product_id');
            if ($productId !== null) {
                $byProduct[(int) $productId][] = ['line_id' => (int) $l->id, 'ticket_id' => null, 'seq' => null];
            }
        }
        if ($lines->isEmpty()) {
            $ticket = QueueTicket::query()->withoutGlobalScope('user-branch')->where('sales_invoice_id', $return->sales_invoice_id)->first(['id']);
            foreach ($ticket === null ? [] : $this->ticketLines((int) $ticket->id) as $l) {
                $productId = Service::query()->whereKey($l['service_id'])->value('product_id');
                if ($productId !== null) {
                    $byProduct[(int) $productId][] = ['line_id' => null, 'ticket_id' => $l['ticket_id'], 'seq' => $l['seq']];
                }
            }
        }
        $out = [];
        foreach ($return->lines as $rl) {
            $n = (int) bcadd((string) $rl->qty, '0', 0);
            $list = $byProduct[(int) $rl->product_id] ?? [];
            foreach (array_splice($list, 0, max(0, $n)) as $key) {
                $out[] = $key;
            }
            $byProduct[(int) $rl->product_id] = $list;
        }

        return $out;
    }

    /**
     * A cancelled bill: every service line it billed - the booking lines (own bill, else the booking's), else the walk-in
     * ticket's lines - so all their back-bar goods go back on the shelf ([[giveBack()]], once each).
     *
     * @return list<array{line_id: ?int, ticket_id: ?int, seq: ?int}>
     */
    public function cancelledLines(int $invoiceId): array
    {
        $lines = AppointmentLine::query()->where('sales_invoice_id', $invoiceId)->orderBy('id')->pluck('id');
        if ($lines->isEmpty()) {
            $booking = Appointment::query()->where('sales_invoice_id', $invoiceId)->value('id');
            $lines = $booking === null ? collect() : AppointmentLine::query()->where('appointment_id', $booking)->orderBy('id')->pluck('id');
        }
        if ($lines->isNotEmpty()) {
            return $lines->map(fn ($id): array => ['line_id' => (int) $id, 'ticket_id' => null, 'seq' => null])->values()->all();
        }
        $ticket = QueueTicket::query()->withoutGlobalScope('user-branch')->where('sales_invoice_id', $invoiceId)->value('id');

        return $ticket === null ? [] : array_map(fn (array $l): array => ['line_id' => null, 'ticket_id' => $l['ticket_id'], 'seq' => $l['seq']],
            $this->ticketLines((int) $ticket));
    }

    public function giveBack(array $key): int
    {
        $n = 0;
        $uses = BackbarUse::query()->where('state', BackbarUse::USED);
        $uses = ($key['line_id'] ?? null) !== null ? $uses->where('appointment_line_id', $key['line_id'])
            : $uses->where('queue_ticket_id', $key['ticket_id'])->where('ticket_seq', $key['seq']);
        foreach ($uses->get() as $use) {
            DB::transaction(function () use ($use, &$n): void {
                $locked = BackbarUse::query()->whereKey($use->id)->lockForUpdate()->first();
                if ($locked === null || $locked->state !== BackbarUse::USED) {
                    return;
                }
                $product = Product::query()->find($locked->product_id);
                $warehouse = Warehouse::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->find($locked->warehouse_id);
                if ($product === null || $warehouse === null) {
                    return;
                }
                $movement = $this->adjust->settle($product, $warehouse, (string) $locked->qty, $this->reason(), now()->toDateString(),
                    $locked->appointment_id !== null ? __('beauty::foh.backbar.return_narration', ['booking' => $locked->appointment_id])
                        : __('beauty::foh.backbar.ticket_return_narration', ['ticket' => $locked->queue_ticket_id]), (string) $locked->unit_cost);
                $locked->forceFill(['state' => BackbarUse::RETURNED, 'reversal_movement_id' => $movement?->id])->save();
                $n++;
            });
        }

        return $n;
    }

    /**
     * শাখার গুদাম — শাখার "ব্যাকবারের গুদাম" দেওয়া থাকলে সেটা (§13-66: খুচরা তাক ছোঁয় না), নইলে ডিফল্টটা আগে;
     * ব্যবহারকারীর গুদাম-ছাঁকনি এখানে খাটে না (সেবা শেষের পরে চলে)।
     */
    private function warehouse(int $branchId): ?Warehouse
    {
        $base = fn () => Warehouse::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('deleted_at');
        $backbar = self::backbarWarehouseId($branchId);
        if ($backbar !== null && ($own = $base()->whereKey($backbar)->first()) !== null) {
            return $own;
        }

        return $base()->where('branch_id', $branchId)->orderByDesc('is_default')->orderBy('id')->first()
            ?? $base()->orderByDesc('is_default')->orderBy('id')->first();
    }

    /** শাখার ব্যাকবারের গুদাম (§13-66) — না দেওয়া থাকলে null */
    public static function backbarWarehouseId(int $branchId): ?int
    {
        $id = \App\Modules\Beauty\Models\BranchProfile::query()->where('branch_id', $branchId)->value('backbar_warehouse_id');

        return $id === null ? null : (int) $id;
    }

    /** "সেবায় মাল খরচ" কারণ — না থাকলে বসে, খাত ৫১০০ */
    private function reason(): ReasonCode
    {
        return ReasonCode::query()->firstOrCreate(
            ['code' => self::REASON, 'context' => ReasonCode::STOCK_ISSUE],
            ['company_id' => CompanyContext::id(), 'name_en' => 'Used in a salon service', 'name_bn' => 'সেবায় মাল খরচ', 'returns_to_stock' => false,
                'is_active' => true, 'account_id' => Account::query()->where('code', StandardChart::COST_OF_GOODS_SOLD)->value('id')],
        );
    }
}
