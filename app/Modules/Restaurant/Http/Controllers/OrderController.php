<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\MenuCardItem;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\RestOrderLine;
use App\Modules\Restaurant\Services\FloorBoard;
use App\Modules\Restaurant\Services\RestaurantOrders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট › অর্ডার ব্যবস্থাপনা (মালিক, ১৭ ডিসেম্বর ২০২৬; [[RestaurantOrders]])।
 * ⛔ দেখা `restaurant.view`; অর্ডার নেওয়া/পাঠানো/বিলে তোলা `restaurant.order.manage`; পাঠানো পদ বাতিল আরও `restaurant.order.void`।
 */
final class OrderController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly RestaurantOrders $orders) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.order.manage', except: ['index', 'show']),
        ];
    }

    public function index(Request $request, FloorBoard $floor): View
    {
        $branchId = RestaurantBranch::current() ?? 0;
        $status = PhoneInput::text($request, 'status', 'live');
        $kind = PhoneInput::text($request, 'kind', '');
        $q = trim(PhoneInput::text($request, 'q', ''));

        // ⭐ ABOS-এর তালিকার ছাঁচ — গোনা ছাঁকনি ([[Panel::of()]]); শাখার দেয়াল আর খোঁজা base-এ, তাই সংখ্যা আর তালিকা এক কথা বলে।
        //   ⓘ "চলছে" (খোলা + কাউন্টারে) ডিফল্ট, আগের মতোই; পুরনো লিংক (`?status=paid`, `?kind=delivery`) একই তালিকা খোলে
        $set = new \App\Core\ListFilter\FilterSet([
            \App\Modules\Restaurant\Support\RestaurantLists::choice('status', __('restaurant::orders.status'),
                ['live' => __('restaurant::orders.status_live')] + collect(RestOrder::STATUSES)->mapWithKeys(fn ($s) => [$s => __('restaurant::orders.status_'.$s)])->all(),
                'status', 'violet', '●', fn ($w, string $v) => $v === 'live' ? $w->whereIn('status', RestOrder::LIVE) : $w->where('status', $v), 'live'),
            \App\Modules\Restaurant\Support\RestaurantLists::choice('kind', __('restaurant::orders.kind'),
                collect(RestOrder::KINDS)->mapWithKeys(fn ($k) => [$k => __('restaurant::orders.kind_'.$k)])->all(), 'kind', 'blue', '🍽'),
            \App\Modules\Restaurant\Support\RestaurantLists::dates('created_at', __('restaurant::lists.dates')),
        ]);
        $base = fn () => RestOrder::query()->where('branch_id', $branchId)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('order_no', 'like', '%'.$q.'%')->orWhere('guest_name', 'like', '%'.$q.'%')->orWhere('guest_phone', 'like', '%'.$q.'%')));
        $query = $base()->with(['table', 'lines', 'waiter']);
        $set->apply($query, $request);
        $sort = \App\Modules\Restaurant\Support\RestaurantLists::sort($query, $request, [
            'recent' => fn ($w) => $w->latest('id'),
            'oldest' => fn ($w) => $w->oldest('id'),
            'number' => fn ($w) => $w->orderBy('order_no'),
        ]);
        $grand = RestOrder::grandOf($query);
        $orders = $query->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        $states = $floor->statesFor($branchId);

        return view('restaurant::orders.index', [
            'menu' => $this->menu->forUser($request->user()),
            'orders' => $orders,
            'grand' => $grand,
            'sort' => $sort,
            'filters' => \App\Core\ListFilter\Panel::of($set, $base, $request),
            'status' => $status,
            'kind' => $kind,
            'freeTables' => DiningTable::query()->where('branch_id', $branchId)->where('is_active', true)->orderBy('area')->orderBy('code')->get()
                ->filter(fn (DiningTable $t) => in_array($states[$t->id] ?? FloorBoard::FREE, [FloorBoard::FREE, FloorBoard::CLEANING, FloorBoard::RESERVED], true)),
            'cards' => MenuCard::query()->where('is_active', true)->orderBy('sort')->get(),
            'canManage' => (bool) $request->user()?->can('restaurant.order.manage'),
            'tableStates' => $states,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();
        $data = $request->validate([
            'kind' => ['required', Rule::in(RestOrder::KINDS)],
            'table_id' => ['nullable', 'integer', Rule::exists('rest_tables', 'id')->where('company_id', $companyId)],
            'covers' => ['nullable', 'integer', 'min:1', 'max:99'],
            'guest_name' => ['nullable', 'string', 'max:80'],
            'guest_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
            'menu_card_id' => ['nullable', 'integer', Rule::exists('rest_menu_cards', 'id')->where('company_id', $companyId)],
            'delivery_address' => ['nullable', 'required_if:kind,delivery', 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $order = $this->orders->open($data, $request->user());

        return $this->back($request, $order->id)->with('status', __('restaurant::orders.opened', ['no' => $order->order_no]));
    }

    public function show(Request $request, int $order, FloorBoard $floor): View
    {
        $row = RestOrder::query()->with(['table', 'card', 'waiter', 'invoice', 'lines.product', 'lines.voider'])->inViewedBranch()->findOrFail($order);
        $this->orders->reopenIfBillDropped($row);

        $items = $row->menu_card_id === null ? collect()
            : MenuCardItem::query()->with('product')->where('menu_card_id', $row->menu_card_id)->orderBy('section')->orderBy('sort')->get();
        $states = $floor->statesFor((int) $row->branch_id);
        $order = $row->fresh(['table', 'card', 'waiter', 'invoice', 'lines.product', 'lines.voider']);

        // ⭐ অর্ডারের পদ — ABOS-এর তালিকার ছাঁচে: কোর্স আর রান্নাঘরের অবস্থা ধরে গোনা ছাঁকনি ([[Panel::of()]])
        $courses = $order->lines->pluck('course')->unique()->sort()->values();
        $set = new \App\Core\ListFilter\FilterSet([
            \App\Modules\Restaurant\Support\RestaurantLists::choice('course', __('restaurant::orders.course'),
                $courses->mapWithKeys(fn ($c) => [(string) $c => __('restaurant::orders.course').' '.$c])->all(), 'course', 'violet', '#'),
            \App\Modules\Restaurant\Support\RestaurantLists::choice('kitchen', __('restaurant::orders.kitchen'),
                ['waiting' => __('restaurant::orders.not_sent'), 'sent' => __('restaurant::orders.sent'), 'off' => __('restaurant::orders.void')], 'fired_at', 'amber', '🔥',
                fn ($w, string $v) => match ($v) {
                    'waiting' => $w->whereNull('voided_at')->whereNull('fired_at'),
                    'sent' => $w->whereNull('voided_at')->whereNotNull('fired_at'),
                    default => $w->whereNotNull('voided_at'),
                }),
        ]);
        $base = fn () => \App\Modules\Restaurant\Models\RestOrderLine::query()->where('order_id', $order->id);
        $lines = $base()->with(['product', 'voider']);
        $set->apply($lines, $request);
        $sort = \App\Modules\Restaurant\Support\RestaurantLists::sort($lines, $request, [
            'time' => fn ($w) => $w->orderBy('course')->orderBy('id'),
            'recent' => fn ($w) => $w->orderByDesc('id'),
        ]);

        return view('restaurant::orders.show', [
            'menu' => $this->menu->forUser($request->user()),
            'order' => $order,
            'lines' => $lines->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'filters' => \App\Core\ListFilter\Panel::of($set, $base, $request),
            'sort' => $sort,
            'items' => $items,
            'products' => $items->isEmpty() ? Product::query()->active()->orderBy('code')->limit(800)->get(['id', 'code', 'name_en', 'name_bn', 'sale_price']) : collect(),
            'freeTables' => DiningTable::query()->where('branch_id', $row->branch_id)->where('is_active', true)->orderBy('code')->get()
                ->filter(fn (DiningTable $t) => ($states[$t->id] ?? FloorBoard::FREE) !== FloorBoard::OCCUPIED),
            'canManage' => (bool) $request->user()?->can('restaurant.order.manage'),
            'canVoid' => (bool) $request->user()?->can('restaurant.order.void'),
        ]);
    }

    public function addLine(Request $request, int $order): RedirectResponse
    {
        $row = RestOrder::query()->inViewedBranch()->findOrFail($order);
        $data = $request->validate([
            'product' => ['required', 'string', 'max:120'],
            'qty' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'course' => ['nullable', 'integer', 'min:1', 'max:9'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        $code = trim(explode(' · ', (string) $data['product'])[0]);
        $product = Product::query()->where('code', $code)->first();
        if ($product === null) {
            throw ValidationException::withMessages(['product' => __('restaurant::cards.no_product')]);
        }

        $this->orders->addLine($row, $product, (string) $data['qty'], (int) ($data['course'] ?? 1), $data['note'] ?? null, $request->user());

        return $this->back($request, $row->id)->with('status', __('restaurant::orders.added', ['dish' => $product->name()]));
    }

    public function fire(Request $request, int $order): RedirectResponse
    {
        $row = RestOrder::query()->inViewedBranch()->findOrFail($order);
        $course = $request->filled('course') ? (int) $request->input('course') : null;
        $sent = $this->orders->fire($row, $course);

        return $this->back($request, $row->id)->with('status', __('restaurant::orders.fired', ['n' => $sent]));
    }

    public function voidLine(Request $request, int $line): RedirectResponse
    {
        $row = RestOrderLine::query()->with('order')->whereHas('order', fn ($q) => $q->inViewedBranch())->findOrFail($line);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $this->orders->voidLine($row, $data['reason'] ?? null, $request->user());

        return redirect()->route('restaurant.order.show', $row->order_id)->with('status', __('restaurant::orders.voided'));
    }

    public function move(Request $request, int $order): RedirectResponse
    {
        $row = RestOrder::query()->inViewedBranch()->findOrFail($order);
        $data = $request->validate(['table_id' => ['required', 'integer', Rule::exists('rest_tables', 'id')->where('company_id', CompanyContext::id())]]);
        $this->orders->moveTable($row, DiningTable::query()->inViewedBranch()->findOrFail((int) $data['table_id']));

        return redirect()->route('restaurant.order.show', $row->id)->with('status', __('restaurant::orders.moved'));
    }

    public function bill(Request $request, int $order): RedirectResponse
    {
        $row = RestOrder::query()->inViewedBranch()->findOrFail($order);
        $invoice = $this->orders->bill($row, $request->user());

        return $this->back($request, $row->id)->with('status', __('restaurant::orders.billed', ['no' => $invoice->document_no]));
    }

    public function cancel(Request $request, int $order): RedirectResponse
    {
        $row = RestOrder::query()->inViewedBranch()->findOrFail($order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:300']]);
        $this->orders->cancel($row, (string) $data['reason'], $request->user());

        return redirect()->route('restaurant.order.index')->with('status', __('restaurant::orders.cancelled', ['no' => $row->order_no]));
    }

    /** ⭐ বিল ভাগ — বাছা পদ নতুন অর্ডারে, একই টেবিলে ([[RestaurantOrders::splitOff()]]) */
    public function split(Request $request, int $order): RedirectResponse
    {
        $row = RestOrder::query()->inViewedBranch()->findOrFail($order);
        $data = $request->validate(['lines' => ['required', 'array', 'min:1', 'max:200'], 'lines.*' => ['integer']]);
        $new = $this->orders->splitOff($row, $data['lines'], $request->user());

        return $this->back($request, $new->id)->with('status', __('restaurant::orders.split_done', ['no' => $new->order_no, 'from' => $row->order_no]));
    }

    /** ⭐ টিপ — বিলের পরে, খাতায় কর্মীর প্রাপ্য টিপে ([[RestaurantOrders::tip()]]) */
    public function tip(Request $request, int $order): RedirectResponse
    {
        $row = RestOrder::query()->inViewedBranch()->findOrFail($order);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'money_account_id' => ['required', 'integer'],
        ]);
        $this->orders->tip($row, (string) $data['amount'], (int) $data['money_account_id'], $request->user());

        return $this->back($request, $row->id)->with('status', __('restaurant::orders.tip_done', ['amount' => \App\Core\Support\Money::format((string) $data['amount'], 2)]));
    }

    /**
     * ⭐ কাজ সেরে কোথায় ফেরা — রেস্টুরেন্টের কাউন্টার থেকে এলে (`to=counter`) কাউন্টারেই, নাহলে অর্ডারের পাতায় আগের মতো
     * ([[CounterController]]; মালিক, ২২ ডিসেম্বর ২০২৬)।
     */
    private function back(Request $request, int $orderId): RedirectResponse
    {
        return $request->input('to') === 'counter'
            ? redirect()->route('restaurant.counter', ['order' => $orderId])
            : redirect()->route('restaurant.order.show', $orderId);
    }
}
