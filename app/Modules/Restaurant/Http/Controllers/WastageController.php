<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\ListFilter\Facets;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Restaurant\Models\Wastage;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Restaurant\Services\WastageBook;
use App\Modules\Restaurant\Support\RestaurantLists;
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
        $from = $request->filled('from') ? rescue(fn () => Carbon::parse(PhoneInput::moment($request->query('from')) ?? 'now'), today()->startOfMonth(), false) : today()->startOfMonth();
        $to = $request->filled('to') ? rescue(fn () => Carbon::parse(PhoneInput::moment($request->query('to')) ?? 'now'), today(), false) : today();

        $q = trim(PhoneInput::text($request, 'q', ''));
        $reasons = ReasonCode::query()->where('context', ReasonCode::STOCK_ADJUSTMENT)->where('is_active', true)->orderBy('code')->get();
        // ⭐ ABOS-এর তালিকার ছাঁচ — তারিখ (আগের `from`/`to`, ডিফল্ট এই মাস), কারণ আর কারণ-কোড ধরে গোনা ছাঁকনি ([[Panel::of()]])
        $set = new FilterSet([
            Facets::dates(__('restaurant::lists.dates')),
            RestaurantLists::choice('cause', __('restaurant::wastage.cause'), collect(Wastage::CAUSES)->mapWithKeys(fn ($c) => [$c => __('restaurant::wastage.cause_'.$c)])->all(), 'cause', 'red', '!'),
            RestaurantLists::choice('reason', __('restaurant::wastage.reason'), $reasons->mapWithKeys(fn ($r) => [(string) $r->id => (string) $r->code])->all(), 'reason_code_id', 'violet', '#'),
        ]);
        $base = fn () => Wastage::query()->where('branch_id', RestaurantBranch::current() ?? 0)
            ->whereBetween('trx_date', [$from->toDateString(), $to->toDateString()])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('waste_no', 'like', '%'.$q.'%')->orWhereHas('product', fn ($p) => $p->where('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')->orWhere('code', 'like', '%'.$q.'%'))));
        $rows = $base()->with(['product', 'reason', 'creator']);
        $set = $set->plus(Standard::facets($base(), branch: 'branch_id', of: ['warehouse_id', 'product_id'], by: 'created_by'));
        $set->apply($rows, $request);
        $sorted = clone $rows;
        $sort = RestaurantLists::sort($sorted, $request, ['recent' => fn ($w) => $w->latest('id'), 'oldest' => fn ($w) => $w->oldest('id'), 'amount' => fn ($w) => $w->orderByDesc('cost')]);

        return view('restaurant::wastage.index', [
            'menu' => $this->menu->forUser($request->user()),
            'from' => $from,
            'to' => $to,
            'rows' => $sorted->paginate(PerPage::of())->withQueryString(),
            'sort' => $sort,
            'filters' => Panel::of($set, $base, $request),
            'byCause' => (clone $rows)->selectRaw('cause, COUNT(*) AS n, COALESCE(SUM(cost), 0) AS cost')->groupBy('cause')->get()->keyBy('cause'),
            'total' => (string) (clone $rows)->sum('cost'),
            'products' => Product::query()->active()->orderBy('code')->limit(800)->get(['id', 'code', 'name_en', 'name_bn']),
            'reasons' => $reasons,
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
