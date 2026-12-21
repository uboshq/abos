<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyRegistry;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\CustomerHold;
use App\Modules\Sales\Services\CustomerHolds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ "মজুদ ধরে রাখা" — মজুদের তালিকার সারির মেনু থেকে পপআপে (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; [[CustomerHolds]])।
 *
 * ⓘ এক পাতায়: এই পণ্যের খোলা ধরাগুলো (কার জন্য, কত, কতদিন, কেন, "মুক্ত করুন") আর নতুন ধরার ফর্ম। চাবি মজুদ আটকানোর
 *   (`inventory.stock.hold`) — একই কাজ, একই দরজা।
 */
final class CustomerHoldController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly CustomerHolds $holds,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:inventory.stock.view', only: ['create']),
            new Middleware('can:inventory.stock.hold', only: ['store', 'release']),
        ];
    }

    public function create(Request $request, Product $product): View
    {
        $stock = app(StockService::class);
        $warehouses = Warehouse::query()->active()->orderBy('code')->get()
            ->map(fn (Warehouse $w) => ['warehouse' => $w, 'available' => $stock->availableQty($product, $w)])
            ->filter(fn (array $row) => bccomp($row['available'], '0', 4) > 0)->values();

        // ⓘ লট ধরা পণ্যে লট বাছা যায় — লটে যা বিক্রয়যোগ্য ([[StockService::hold()]] লটেও মাপে)
        $lots = $product->track_batch
            ? DB::table('inv_stock_movements as m')->join('inv_batches as b', 'b.id', '=', 'm.batch_id')
                ->where('m.company_id', CompanyContext::id())->where('m.product_id', $product->id)
                ->groupBy('m.batch_id', 'b.batch_no', 'b.expiry_date', 'm.warehouse_id')
                ->selectRaw('m.batch_id, b.batch_no, b.expiry_date, m.warehouse_id, SUM(m.floor_change - m.hold_change) as qty')
                ->havingRaw('SUM(m.floor_change - m.hold_change) > 0')->orderBy('b.expiry_date')->get()
            : collect();

        $customers = collect(app(PartyRegistry::class)->forPicker())->firstWhere('type', 'customer')['options'] ?? [];

        return view('sales::customer_hold.create', [
            'menu' => $this->menu->forUser($request->user()),
            'product' => $product,
            'warehouses' => $warehouses,
            'lots' => $lots,
            'customers' => $customers,
            'open' => CustomerHold::query()->open()->where('product_id', $product->id)->with(['customer', 'warehouse', 'batch'])
                ->orderBy('keep_until')->get(),
            'mayHold' => (bool) $request->user()?->can('inventory.stock.hold'),
        ]);
    }

    public function store(Request $request, Product $product): RedirectResponse
    {
        $company = CompanyContext::id();
        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('company_id', $company)],
            'warehouse_id' => ['required', 'integer', Rule::exists('inv_warehouses', 'id')->where('company_id', $company)],
            'batch_id' => ['nullable', 'integer', Rule::exists('inv_batches', 'id')->where('company_id', $company)],
            'qty' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'keep_until' => ['required', 'date', 'after_or_equal:today'],
            'note' => ['required', 'string', 'max:300'],
        ]);

        $hold = $this->holds->keep(
            Customer::openInReach((int) $data['customer_id'], $request->user()), // ⓘ one customer by key — the person's reach
            $product,
            Warehouse::query()->findOrFail((int) $data['warehouse_id']),
            (string) $data['qty'],
            (string) $data['keep_until'],
            (string) $data['note'],
            filled($data['batch_id'] ?? null) ? Batch::query()->findOrFail((int) $data['batch_id']) : null,
        );

        return redirect()->route('inventory.stock.index')->with('saved', __('sales::customer_hold.kept', [
            'qty' => rtrim(rtrim((string) $hold->qty, '0'), '.'),
            'product' => $product->name(),
            'customer' => $hold->customer?->nameWithPoint() ?? '',
        ]));
    }

    public function release(CustomerHold $hold): RedirectResponse
    {
        abort_unless((int) $hold->company_id === CompanyContext::id(), 404);
        $this->holds->release($hold);

        return redirect()->route('inventory.stock.index')->with('saved', __('sales::customer_hold.released', [
            'qty' => rtrim(rtrim((string) $hold->qty, '0'), '.'),
        ]));
    }
}
