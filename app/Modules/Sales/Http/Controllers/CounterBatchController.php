<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Services\CounterFeatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ কাউন্টারের সারিতে ব্যাচ আর মেয়াদ — আগে-মেয়াদ-আগে-বিক্রি (FEFO) ক্রমে, এই গুদামে যতটা বেচা যায়
 *   (Abos CO, ১৮ ডিসেম্বর ২০২৬ — মালিকের অ্যাপোলো তালিকার ১৪; ফার্মেসি-ধরনে `batch_guard`)।
 *
 * ⓘ কেবল পড়া, কিছু লেখে না। প্রথম ব্যাচটাই বিলে বেরোয় — বিল পাকা হওয়ার সময় [[StockService::issue()]] একই FEFO ক্রমে
 *   লট ধরে, তাই পর্দার দেখানো আর গুদামের বেরোনো এক।
 * ⛔ মেয়াদ পেরোনো ব্যাচ তালিকায় নেই ([[StockService::availableSql()]] আগেই বাদ দেয়); তাকে থাকলে কেবল মোট সংখ্যা
 *   (`expired`) — ক্যাশিয়ার জানেন মাল আছে কিন্তু বেচা যাবে না।
 * ⓘ সুইচ বন্ধ বা লটহীন পণ্যে খালি উত্তর — পর্দা তখন কিছুই আঁকে না।
 */
final class CounterBatchController extends Controller
{
    public function __invoke(Request $request, CounterFeatures $features): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'warehouse_id' => ['nullable', 'integer'],
        ]);

        $empty = ['list' => [], 'expired' => '0'];

        if (! $features->on('batch_guard', ViewedBranch::one() ?? CompanyContext::branchId())) {
            return response()->json($empty);
        }

        $product = Product::query()->find((int) $data['product_id']);

        if ($product === null || ! $product->track_batch) {
            return response()->json($empty);
        }

        $warehouseId = (int) ($data['warehouse_id'] ?? 0);
        $warehouse = $warehouseId > 0 ? Warehouse::query()->find($warehouseId) : Warehouse::defaultInView();

        $rows = DB::table('inv_stock_movements')
            ->where('company_id', CompanyContext::id())
            ->where('product_id', $product->id)
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id))
            ->whereNotNull('batch_id')
            ->groupBy('batch_id')
            ->selectRaw('batch_id, COALESCE(SUM('.StockService::availableSql().'), 0) as qty, COALESCE(SUM(floor_change - hold_change), 0) as floor')
            ->get()
            ->keyBy('batch_id');

        $batches = Batch::query()->whereIn('id', $rows->keys())->get();

        $list = $batches->filter(fn (Batch $b): bool => ! $b->hasExpired() && bccomp((string) $rows[$b->id]->qty, '0', 4) > 0)
            ->sortBy(fn (Batch $b): string => ($b->expiry_date === null ? '1' : '0').($b->expiry_date?->format('Ymd') ?? '').str_pad((string) $b->id, 10, '0', STR_PAD_LEFT), SORT_STRING)
            ->values()
            ->map(fn (Batch $b): array => [
                'id' => (int) $b->id,
                'no' => (string) $b->batch_no,
                'expiry' => $b->expiry_date?->format('m/Y') ?? '',
                'days' => $b->daysLeft(),
                'qty' => str_replace(',', '', \App\Core\Support\Money::quantity((string) $rows[$b->id]->qty, 3)),
            ])->all();

        $expired = $batches->filter(fn (Batch $b): bool => $b->hasExpired())
            ->reduce(fn (string $sum, Batch $b): string => bccomp((string) $rows[$b->id]->floor, '0', 4) > 0 ? bcadd($sum, (string) $rows[$b->id]->floor, 4) : $sum, '0');

        return response()->json(['list' => $list, 'expired' => str_replace(',', '', \App\Core\Support\Money::quantity((string) $expired, 3))]);
    }
}
