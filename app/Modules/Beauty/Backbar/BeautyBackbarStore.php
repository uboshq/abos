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
use App\Modules\Beauty\Models\ColourFormula;
use App\Modules\Beauty\Models\Service;
use App\Modules\Beauty\Models\ServiceRecipe;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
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
        if (BackbarUse::query()->where('appointment_line_id', $line['line_id'])->where('product_id', $productId)->exists()) {
            return 'already';
        }
        $product = Product::query()->find($productId);
        $warehouse = $this->warehouse((int) $line['branch_id']);
        $row = ['branch_id' => $line['branch_id'], 'appointment_id' => $line['appointment_id'], 'appointment_line_id' => $line['line_id'],
            'product_id' => $productId, 'warehouse_id' => $warehouse?->id, 'qty' => $qty, 'source' => $source];

        try {
            return DB::transaction(function () use ($row, $product, $warehouse, $qty, $line): string {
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
                    __('beauty::foh.backbar.narration', ['booking' => $line['appointment_id']]));
                $use->forceFill(['stock_movement_id' => $movement?->id])->save();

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

    public function returnedLines(int $salesReturnId): array
    {
        $return = SalesReturn::query()->with('lines')->find($salesReturnId);
        $booking = $return?->sales_invoice_id === null ? null : Appointment::query()->where('sales_invoice_id', $return->sales_invoice_id)->first(['id']);
        if ($booking === null) {
            return [];
        }
        $byProduct = [];
        foreach (AppointmentLine::query()->where('appointment_id', $booking->id)->orderBy('starts_at')->orderBy('id')->get(['id', 'service_id']) as $l) {
            $productId = Service::query()->whereKey($l->service_id)->value('product_id');
            if ($productId !== null) {
                $byProduct[(int) $productId][] = (int) $l->id;
            }
        }
        $out = [];
        foreach ($return->lines as $rl) {
            $n = (int) bcadd((string) $rl->qty, '0', 0);
            foreach (array_splice($byProduct[(int) $rl->product_id], 0, max(0, $n)) as $lineId) {
                $out[] = $lineId;
            }
        }

        return $out;
    }

    public function giveBack(int $lineId): int
    {
        $n = 0;
        foreach (BackbarUse::query()->where('appointment_line_id', $lineId)->where('state', BackbarUse::USED)->get() as $use) {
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
                    __('beauty::foh.backbar.return_narration', ['booking' => $locked->appointment_id]), (string) $locked->unit_cost);
                $locked->forceFill(['state' => BackbarUse::RETURNED, 'reversal_movement_id' => $movement?->id])->save();
                $n++;
            });
        }

        return $n;
    }

    /** শাখার গুদাম — ডিফল্টটা আগে; ব্যবহারকারীর গুদাম-ছাঁকনি এখানে খাটে না (সেবা শেষের পরে চলে) */
    private function warehouse(int $branchId): ?Warehouse
    {
        $base = fn () => Warehouse::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('deleted_at');

        return $base()->where('branch_id', $branchId)->orderByDesc('is_default')->orderBy('id')->first()
            ?? $base()->orderByDesc('is_default')->orderBy('id')->first();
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
