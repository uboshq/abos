<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Restaurant\Models\Wastage;
use App\Modules\Restaurant\Services\WastageBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট › অপচয় (মালিক, ১৭ ডিসেম্বর ২০২৬; [[WastageBook]])।
 * ⛔ দেখা `restaurant.view`; লেখা `restaurant.wastage.manage` (রান্নাঘরও পায়)।
 */
final class WastageController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly WastageBook $book) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.wastage.manage', only: ['store']),
        ];
    }

    public function index(Request $request): View
    {
        $from = $request->filled('from') ? rescue(fn () => Carbon::parse((string) $request->query('from')), today()->startOfMonth(), false) : today()->startOfMonth();
        $to = $request->filled('to') ? rescue(fn () => Carbon::parse((string) $request->query('to')), today(), false) : today();

        $rows = Wastage::query()->with(['product', 'reason', 'creator'])->where('branch_id', RestaurantBranch::current() ?? 0)
            ->whereBetween('trx_date', [$from->toDateString(), $to->toDateString()]);

        return view('restaurant::wastage.index', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from,
            'to' => $to,
            'rows' => (clone $rows)->latest('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'byCause' => (clone $rows)->selectRaw('cause, COUNT(*) AS n, COALESCE(SUM(cost), 0) AS cost')->groupBy('cause')->get()->keyBy('cause'),
            'total' => (string) (clone $rows)->sum('cost'),
            'products' => Product::query()->active()->orderBy('code')->limit(800)->get(['id', 'code', 'name_en', 'name_bn']),
            'reasons' => ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->where('is_active', true)->orderBy('code')->get(),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            'canManage' => (bool) $request->user()?->can('restaurant.wastage.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();
        $data = $request->validate([
            'product' => ['required', 'string', 'max:120'],
            'qty' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'cause' => ['required', Rule::in(Wastage::CAUSES)],
            'reason_code_id' => ['required', 'integer', Rule::exists('mdm_reason_codes', 'id')->where('company_id', $companyId)->where('context', ReasonCode::STOCK_ADJUSTMENT)],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'trx_date' => ['nullable', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $code = trim(explode(' · ', (string) $data['product'])[0]);
        $product = Product::query()->where('code', $code)->first();
        if ($product === null) {
            throw ValidationException::withMessages(['product' => __('restaurant::cards.no_product')]);
        }

        $row = $this->book->record(['product_id' => (int) $product->id, 'qty' => (string) $data['qty'], 'cause' => (string) $data['cause'],
            'reason_code_id' => (int) $data['reason_code_id'], 'warehouse_id' => isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null,
            'trx_date' => $data['trx_date'] ?? null, 'note' => $data['note'] ?? null], $request->user());

        return redirect()->route('restaurant.wastage.index')->with('status', __('restaurant::wastage.saved', ['no' => $row->waste_no]));
    }
}
