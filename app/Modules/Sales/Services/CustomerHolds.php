<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\MasterData\Services\MasterListService;
use App\Modules\Sales\Models\CustomerHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ মজুদ ধরে রাখা — কারও জন্য মাল আলাদা (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; CO-র নকশা-অনুমতি একই দিনে)।
 *
 * ⓘ মজুদের আগের আটকানো-ব্যবস্থাই: [[StockService::hold()]] তালাসহ দেখে যা বেচা যায় তার বেশি নয়, লট বললে লটেও; আর আটকানো মাল
 *   বিক্রয়যোগ্য থেকে বাদ — কাউন্টার, তালিকা, লট-বাছাই সবাই একই সূত্রে ([[StockService::availableSql()]])।
 * ⓘ প্রতিটা ধরা নিজের কাগজের নামে (উৎস `customer_hold` + id) — মুক্ত করলে ঠিক ততটাই ফেরে, আর সাধারণ "ছাড়ো" পর্দা
 *   (উৎস `stock_hold`) এটা ছুঁতে পারে না।
 * ⏳ ধরে রাখা গ্রাহক নিজে কিনলে মাল ছাড়ার পথ — পরের ধাপ (CO); এখন হাতে "মুক্ত করুন", আর দিন পেরোলে রাতের কমান্ড।
 */
final class CustomerHolds
{
    public function __construct(private readonly StockService $stock) {}

    public function keep(Customer $customer, Product $product, Warehouse $warehouse, string $qty, string $keepUntil, string $note, ?Batch $batch = null): CustomerHold
    {
        $note = trim($note);
        if ($note === '') {
            throw ValidationException::withMessages(['note' => __('sales::customer_hold.note_needed')]);
        }
        if (! is_numeric($qty) || bccomp($qty, '0', 4) <= 0) {
            throw ValidationException::withMessages(['qty' => __('sales::customer_hold.qty_needed')]);
        }
        if ($keepUntil < today()->toDateString()) {
            throw ValidationException::withMessages(['keep_until' => __('sales::customer_hold.date_past')]);
        }
        if ($product->isService()) {
            throw ValidationException::withMessages(['product_id' => __('sales::customer_hold.not_goods')]);
        }
        if ($batch !== null && (int) $batch->product_id !== (int) $product->id) {
            throw ValidationException::withMessages(['batch_id' => __('sales::customer_hold.lot_not_this')]);
        }
        $reason = $this->reason();

        return DB::transaction(function () use ($customer, $product, $warehouse, $qty, $keepUntil, $note, $batch, $reason): CustomerHold {
            $hold = CustomerHold::query()->create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $warehouse->branch_id,
                'customer_id' => $customer->id,
                'product_id' => $product->id,
                'warehouse_id' => $warehouse->id,
                'batch_id' => $batch?->id,
                'reason_code_id' => $reason->id,
                'qty' => $qty,
                'keep_until' => $keepUntil,
                'note' => $note,
                'status' => CustomerHold::HELD,
                'created_by' => auth()->id(),
            ]);

            $this->stock->hold(
                product: $product,
                warehouse: $warehouse,
                qty: $qty,
                reason: $reason,
                narration: __('sales::customer_hold.narration', ['customer' => $customer->nameWithPoint(), 'note' => $note]),
                batch: $batch,
                documentNo: 'KEEP-'.$hold->id,
                sourceType: CustomerHold::STOCK_SOURCE,
                sourceId: (int) $hold->id,
            );

            return $hold;
        });
    }

    /** ⓘ "মুক্ত করুন" — ঠিক যতটা ধরা ছিল, সেই লট থেকে; দ্বিতীয়বার চাপলে কিছুই হয় না */
    public function release(CustomerHold $hold, string $why = 'hand'): CustomerHold
    {
        return DB::transaction(function () use ($hold, $why): CustomerHold {
            /** @var CustomerHold $locked */
            $locked = CustomerHold::query()->whereKey($hold->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== CustomerHold::HELD) {
                return $locked;
            }

            $this->stock->release(
                product: Product::query()->findOrFail($locked->product_id),
                warehouse: Warehouse::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->findOrFail($locked->warehouse_id),
                qty: (string) $locked->qty,
                reason: ReasonCode::query()->findOrFail($locked->reason_code_id),
                batch: $locked->batch_id === null ? null : Batch::query()->findOrFail($locked->batch_id),
                sourceType: CustomerHold::STOCK_SOURCE,
                sourceId: (int) $locked->id,
            );

            $locked->forceFill([
                'status' => $why === 'expired' ? CustomerHold::EXPIRED : CustomerHold::RELEASED,
                'released_at' => now(),
                'released_by' => auth()->id(),
                'released_why' => $why,
            ])->save();

            return $locked;
        });
    }

    /** ⓘ দিন পেরোনো ধরা — চলতি কোম্পানির; রাতের কমান্ড প্রতিটা কোম্পানির জন্য ডাকে ([[\App\Console\Commands\CustomerHoldsExpire]]) */
    public function releaseExpired(): int
    {
        $n = 0;
        foreach (CustomerHold::query()->open()->where('keep_until', '<', today()->toDateString())->orderBy('id')->get() as $hold) {
            $this->release($hold, 'expired');
            $n++;
        }

        return $n;
    }

    /**
     * ⓘ এই পণ্যের খোলা ধরা — গুদাম ধরে যোগ (তালিকা আর কাউন্টারে "ধরা ২")
     *
     * @param  list<int>  $productIds
     * @return array<int, string> পণ্য => ধরা পরিমাণ
     */
    public function openByProduct(array $productIds, ?int $warehouseId = null): array
    {
        if ($productIds === []) {
            return [];
        }

        return CustomerHold::query()->open()->whereIn('product_id', $productIds)
            ->when($warehouseId !== null, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->groupBy('product_id')->selectRaw('product_id, SUM(qty) as held')
            ->pluck('held', 'product_id')->map(fn ($v) => (string) $v)->all();
    }

    /** ⓘ "গ্রাহকের জন্য রাখা" কারণ — কোম্পানিতে না থাকলে মাস্টারের ডিফল্ট থেকে বসে ([[MasterListService::installMissingReasons()]]) */
    private function reason(): ReasonCode
    {
        $reason = ReasonCode::query()->where('code', CustomerHold::REASON)->first();
        if ($reason === null) {
            app(MasterListService::class)->installMissingReasons();
            $reason = ReasonCode::query()->where('code', CustomerHold::REASON)->first();
        }
        if ($reason === null || $reason->context !== ReasonCode::HOLD) {
            throw ValidationException::withMessages(['reason_code_id' => __('sales::customer_hold.no_reason')]);
        }

        return $reason;
    }
}
