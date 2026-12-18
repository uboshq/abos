<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockAdjustmentService;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Restaurant\Models\Wastage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ অপচয় লেখা — মজুদ থেকে নামানো আর খরচ মাপা (মালিক, ১৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ অর্ডারে-রাঁধা পদ (রেসিপি `to_order`) মজুদে থাকে না — তার উপকরণ বিক্রির সময় কাটে। তাই ফেলা পদ মানে
 *   **উপকরণ** নামানো (রেসিপির পরিমাণ × কত প্লেট ÷ ফলন, অপচয়-% সহ); অন্য সব পণ্য নিজেই নামে।
 * ⓘ নামানো মজুদের নিজের পথে ([[StockAdjustmentService::issue()]]) — খরচের স্তর আর খাতার লেখা সেখানেই; এখানে দ্বিতীয়
 *   কোনো খাতার নিয়ম নেই। কারণের কোড "মজুদ সমন্বয়" ধরনের — ঐ কোডের খাতাতেই খরচ বসে।
 */
final class WastageBook
{
    public function __construct(
        private readonly StockAdjustmentService $stock,
        private readonly CostLayerService $costs,
    ) {}

    /** @param array{product_id: int, qty: string, cause: string, reason_code_id: int, warehouse_id?: int|null, trx_date?: string|null, note?: string|null, order_line_id?: int|null} $data */
    public function record(array $data, User $by): Wastage
    {
        $product = Product::query()->findOrFail($data['product_id']);
        $reason = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->where('is_active', true)->findOrFail($data['reason_code_id']);
        $warehouse = isset($data['warehouse_id']) ? Warehouse::query()->findOrFail($data['warehouse_id'])
            : Warehouse::query()->where('is_default', true)->active()->first();
        if ($warehouse === null) {
            throw ValidationException::withMessages(['warehouse_id' => __('inventory::validation.production_needs_warehouse')]);
        }
        if (! in_array($data['cause'], Wastage::CAUSES, true)) {
            throw ValidationException::withMessages(['cause' => __('restaurant::wastage.cause_needed')]);
        }

        $qty = (string) $data['qty'];
        $date = $data['trx_date'] ?? now()->toDateString();

        return DB::transaction(function () use ($product, $reason, $warehouse, $qty, $date, $data, $by): Wastage {
            $row = Wastage::query()->create(['company_id' => CompanyContext::id(), 'branch_id' => RestaurantBranch::required(),
                'trx_date' => $date, 'product_id' => $product->id, 'qty' => $qty, 'cause' => $data['cause'], 'reason_code_id' => $reason->id,
                'warehouse_id' => $warehouse->id, 'cost' => '0', 'by_recipe' => false, 'order_line_id' => $data['order_line_id'] ?? null,
                'note' => $data['note'] ?? null, 'created_by' => $by->id]);
            $row->forceFill(['waste_no' => 'WST-'.str_pad((string) $row->id, 6, '0', STR_PAD_LEFT)])->save();

            $narration = $row->waste_no.' · '.__('restaurant::wastage.cause_'.$data['cause']).($row->note ? ' · '.$row->note : '');
            $cost = '0';
            $recipe = Recipe::query()->with('lines.product')->where('product_id', $product->id)->where('is_active', true)->first();

            if ($recipe !== null && $recipe->isMadeToOrder() && $recipe->lines->isNotEmpty()) {
                $yield = bccomp((string) $recipe->yield_qty, '0', 4) > 0 ? (string) $recipe->yield_qty : '1';
                foreach ($recipe->lines as $line) {
                    if ($line->product === null) {
                        continue;
                    }
                    $need = bcdiv(bcmul((string) $line->qty, $qty, 6), $yield, 6);
                    $need = bcmul($need, bcadd('1', bcdiv((string) ($line->waste_pct ?? '0'), '100', 6), 6), 4);
                    if (bccomp($need, '0', 4) <= 0) {
                        continue;
                    }
                    $cost = bcadd($cost, $this->costs->costOf($line->product, $need), 4);
                    $this->stock->issue($line->product, $warehouse, $need, $reason, $date, $narration);
                }
                $row->forceFill(['by_recipe' => true]);
            } else {
                $cost = $this->costs->costOf($product, $qty);
                $this->stock->issue($product, $warehouse, $qty, $reason, $date, $narration);
            }

            $row->forceFill(['cost' => $cost])->save();

            return $row;
        });
    }
}
