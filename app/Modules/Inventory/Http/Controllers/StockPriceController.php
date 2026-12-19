<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\SalesPriceSetter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * ⭐ "দাম সম্পাদনা" — মজুদের তালিকার সারির মেনু থেকে পপআপে (মালিক, MRG, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ এক নজরে মজুদ কোন লটে কত (লটের গায়ের দাম/MRP-সহ) আর IMEI/সিরিয়ালের পণ্যে কোন পিস তাকে (পিসের নিজের দাম থাকলে সেটাও);
 *   নিচে ক্রয় · বিক্রয় · পাইকারি দর, মার্কআপ আর মার্জিন পণ্যের ফর্মের মতোই নিজে গোনা (`productPricing`)।
 * ⓘ বিক্রয় আর পাইকারি দর পণ্যের দাম বসানোর একটাই দরজায় — [[SalesPriceSetter]] (অডিটে "আগের → নতুন")। লটের দাম মানে লটের
 *   গায়ের দাম (MRP) — তার নিজের দরজা [[BatchController::reprice()]], কারণসহ, নিজের চাবিতে। পিসের নিজের দাম বসে কেবল পুরনো
 *   যন্ত্রের পরীক্ষা-পাসে ([[SerialNumberService]]) — এখানে কেবল দেখা।
 * ⛔ ক্রয়মূল্য এখানে কেবল পণ্যের পরের কেনার ডিফল্ট দর — মজুদের খরচ-স্তর বা খাতায় হাত দেয় না (মজুদের মূল্য অটুট);
 *   খরচ ঠিক করার পথ পর্দায় লেখা।
 */
final class StockPriceController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [new Middleware('can:inventory.product.update')];
    }

    public function edit(Request $request, Product $product): View
    {
        $this->authorize('update', $product);

        $lots = DB::table('inv_stock_movements as m')
            ->leftJoin('inv_batches as b', 'b.id', '=', 'm.batch_id')
            ->leftJoin('inv_warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->where('m.company_id', CompanyContext::id())->where('m.product_id', $product->id)
            // ⓘ নাগালের গুদাম — গুদামের দেয়াল মেনে ([[Warehouse]]-এর নিজের স্কোপ)
            ->whereIn('m.warehouse_id', Warehouse::query()->pluck('id'))
            ->groupBy('m.batch_id', 'b.batch_no', 'b.expiry_date', 'b.mrp', 'm.warehouse_id', 'w.name_en', 'w.name_bn')
            ->selectRaw('m.batch_id, b.batch_no, b.expiry_date, b.mrp, w.name_en, w.name_bn,
                SUM(m.floor_change + m.unplaced_change) as on_hand, SUM(m.hold_change) as held')
            ->havingRaw('SUM(m.floor_change + m.unplaced_change) <> 0 OR SUM(m.hold_change) <> 0')
            ->orderByRaw('b.expiry_date IS NULL, b.expiry_date')->get();

        $pieces = $product->track_serial
            ? SerialNumber::query()->where('product_id', $product->id)->inStock()->inReach()->with('warehouse')->orderBy('id')->limit(300)->get()
            : collect();

        return view('inventory::stock.price', [
            'menu' => $this->menu->forUser($request->user()),
            'product' => $product,
            'lots' => $lots,
            'pieces' => $pieces,
            'showCost' => (bool) $request->user()?->can('inventory.cost.view'),
            'mayReprice' => (bool) $request->user()?->can('inventory.batch.reprice'),
        ]);
    }

    public function update(Request $request, Product $product, SalesPriceSetter $prices): RedirectResponse
    {
        $this->authorize('update', $product);
        $showCost = (bool) $request->user()?->can('inventory.cost.view');

        $data = $request->validate([
            'sale_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ] + ($showCost ? ['purchase_price' => ['nullable', 'numeric', 'min:0', 'max:999999999']] : []));

        $paper = __('inventory::stock_price.paper');
        DB::transaction(function () use ($product, $data, $prices, $paper, $showCost): void {
            $product->refresh();
            $prices->apply($product, bcadd((string) $data['sale_price'], '0', 4), [], $paper);
            if (filled($data['wholesale_price'] ?? null)) {
                $prices->applyWholesale($product, bcadd((string) $data['wholesale_price'], '0', 4), $paper);
            }
            /*
             * ⛔ কেবল পণ্যের ঘর — পরের কেনার ডিফল্ট দর। মজুদের খরচ-স্তর ([[CostLayer]]) আর খাতা যেমন ছিল; ঘরের বদল নিজেই অডিটে
             *   (IsAudited: আগের → নতুন)।
             */
            if ($showCost && filled($data['purchase_price'] ?? null)
                && bccomp((string) ($product->purchase_price ?? '0'), (string) $data['purchase_price'], 4) !== 0) {
                $product->forceFill(['purchase_price' => bcadd((string) $data['purchase_price'], '0', 4)])->save();
            }
        });

        return redirect()->route('inventory.stock.index')->with('saved', __('inventory::stock_price.saved', ['product' => $product->name()]));
    }
}
