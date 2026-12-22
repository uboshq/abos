<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Core\Support\Money;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Restaurant\Models\Recipe;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Core\Support\DocumentStatus;
use Illuminate\Support\Carbon;

/**
 * ⭐ বাজারের তালিকা — আগামীকাল কোন কাঁচামাল কতটা কিনতে হবে (ক্রয়ের রেস্টুরেন্ট ভাগ; মালিক, ২২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ হিসাব: গত N দিনের প্রতিটা খাবারের দৈনিক গড় বিক্রি × রেসিপির প্রতি-প্লেট কাঁচামাল ([[Recipe::perUnit()]]) = দিনে কতটা লাগে;
 *   তা থেকে এখন মজুদে যা আছে বাদ দিলে কিনতে হবে কতটা। আনুমানিক খরচ পণ্যের শেষ কেনা দামে।
 * ⓘ কেবল দেখানো — কিছু লেখে না, কোনো কাগজ বানায় না; কেনা হয় "রোজের বাজার"-এ (সরাসরি ক্রয়)।
 */
final class MarketList
{
    public function __construct(private readonly StockService $stock) {}

    /**
     * @return array{days: int, rows: list<array{product: Product, per_day: string, in_stock: string, to_buy: string, rate: string, cost: string}>, total: string}
     */
    public function forTomorrow(int $days = 7, int $forDays = 1): array
    {
        $days = max(1, min(60, $days));
        $forDays = max(1, min(14, $forDays));
        $from = Carbon::today()->subDays($days)->toDateString();
        $to = Carbon::yesterday()->toDateString();

        $recipes = Recipe::query()->with(['lines.product', 'product'])->whereNotNull('product_id')->get();
        if ($recipes->isEmpty()) {
            return ['days' => $days, 'rows' => [], 'total' => '0'];
        }

        // ⓘ বাজার হয় শাখা ধরে — বাছা রেস্টুরেন্ট শাখার বিক্রি আর তার গুদামের মজুদ; শাখা বাছা না থাকলে গোটা কোম্পানি
        $branchId = RestaurantBranch::current();
        $warehouses = $branchId === null ? collect() : \App\Modules\Inventory\Models\Warehouse::query()->where('branch_id', $branchId)->get();

        // ⓘ খাতায় বসা বিলের সারি — খাবার ধরে মোট বিক্রি
        $sold = SalesInvoiceLine::query()
            ->whereIn('product_id', $recipes->pluck('product_id')->all())
            ->whereHas('invoice', fn ($q) => $q->whereIn('status', DocumentStatus::POSTED)->whereBetween('trx_date', [$from, $to])
                ->when($branchId !== null, fn ($w) => $w->where('branch_id', $branchId)))
            ->selectRaw('product_id, SUM(qty) as qty')->groupBy('product_id')->pluck('qty', 'product_id');

        $need = [];
        $products = [];
        foreach ($recipes as $recipe) {
            $perDay = bcdiv((string) ($sold[$recipe->product_id] ?? '0'), (string) $days, 6);
            if (bccomp($perDay, '0', 6) <= 0) {
                continue;
            }
            foreach ($recipe->lines as $line) {
                if ($line->product === null) {
                    continue;
                }
                $id = (int) $line->product_id;
                $products[$id] = $line->product;
                $need[$id] = bcadd($need[$id] ?? '0', bcmul($perDay, $recipe->perUnit($line), 6), 6);
            }
        }

        $rows = [];
        $total = '0';
        foreach ($need as $id => $perDay) {
            $product = $products[$id];
            $wanted = bcmul($perDay, (string) $forDays, 6);
            $inStock = $warehouses->isEmpty() ? $this->stock->availableQty($product)
                : $warehouses->reduce(fn (string $sum, $w) => bcadd($sum, $this->stock->availableQty($product, $w), 6), '0');
            $toBuy = bccomp($wanted, $inStock, 6) > 0 ? bcsub($wanted, $inStock, 6) : '0';
            $rate = (string) ($product->purchase_price ?? '0');
            $cost = bcmul($toBuy, $rate, 4);
            $total = bcadd($total, $cost, 4);
            $rows[] = ['product' => $product, 'per_day' => Money::round($perDay, 3), 'in_stock' => Money::round($inStock, 3),
                'to_buy' => Money::round($toBuy, 3), 'rate' => $rate, 'cost' => $cost];
        }

        // ⓘ যা কিনতেই হবে আগে, বড় খরচ আগে
        usort($rows, fn (array $a, array $b): int => (bccomp($b['to_buy'], '0', 3) > 0) <=> (bccomp($a['to_buy'], '0', 3) > 0) ?: bccomp($b['cost'], $a['cost'], 4));

        return ['days' => $days, 'rows' => $rows, 'total' => $total];
    }
}
