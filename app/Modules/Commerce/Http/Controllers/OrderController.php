<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\Branch;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OnlineRefund;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Services\OnlineReturns;
use App\Modules\Commerce\Services\OrderAssignment;
use App\Modules\Commerce\Services\OrderGiftCards;
use App\Modules\Commerce\Services\OrderTags;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\ShipmentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * অনলাইন অর্ডার — তালিকা, হাতে নেওয়া অর্ডার, ধাপ বদল (ডিজিটাল কমার্স D2, 18 Dec 2026)।
 *
 * ⓘ চারটা দরজা এক তালিকার: সব অর্ডার, দোকান থেকে নেওয়া (ক্লিক-কালেক্ট), বাড়িতে পাঠানো, এন্ডলেস আইল (নতুন অর্ডার)।
 *    Retail মেনুর "শীঘ্রই" সারিগুলো এই রুটে জোড়া লাগে (CO)।
 * ⛔ নিয়ম কন্ট্রোলারে নয়, [[OnlineOrders]]-এ; অর্ডারটা আসলে বিক্রয় আদেশ (এক ইঞ্জিন)।
 */
final class OrderController implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly MenuBuilder $menu, private readonly OnlineOrders $orders) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.order.manage', except: ['index', 'pickup', 'delivery', 'show']),
            // ⛔ টাকা ফেরত আলাদা চাবি — অর্ডার সামলানো মানেই টাকা ফেরানো নয়
            new Middleware('can:commerce.payment.refund', only: ['refund', 'refundRef', 'restoreGift']),
        ];
    }

    public function index(Request $request): View
    {
        return $this->list($request, null);
    }

    public function pickup(Request $request): View
    {
        return $this->list($request, Fulfilment::PICKUP);
    }

    public function delivery(Request $request): View
    {
        return $this->list($request, Fulfilment::DELIVERY);
    }

    public function create(Request $request): View
    {
        return $this->form($request, Fulfilment::tryFrom(PhoneInput::text($request, 'fulfilment')) ?? Fulfilment::DELIVERY);
    }

    /** ⓘ এন্ডলেস আইল — কাউন্টারে মাল নেই, অন্য গুদাম থেকে অর্ডার; একই ফর্ম, পৌঁছানো আগে থেকে বাছা */
    public function aisle(Request $request): View
    {
        return $this->form($request, Fulfilment::AISLE);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = CompanyContext::id();

        $data = $request->validate([
            'shop' => ['required', 'integer', Rule::exists('commerce_storefronts', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'fulfilment' => ['required', Rule::enum(Fulfilment::class)],
            'ship_name' => ['nullable', 'string', 'max:120'],
            'ship_phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s]{6,20}$/'],
            'ship_address' => ['nullable', 'string', 'max:500'],
            'ship_area' => ['nullable', 'string', 'max:120'],
            'pickup_branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:500'],
            'pay_mode' => ['nullable', Rule::in([OnlineOrder::PREPAID, OnlineOrder::COD])],
            'lines' => ['required', 'array', 'max:50'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.qty' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $shop = Storefront::query()->findOrFail($data['shop']);
        $order = $this->orders->place($shop, $data + ['channel' => 'manual'], array_values($data['lines']));

        return redirect()->route('commerce.order.show', $order)
            ->with('saved', __('commerce::order.placed', ['no' => $order->salesOrder?->document_no]));
    }

    public function show(Request $request, OnlineOrder $order): View
    {
        return view('commerce::order.show', [
            'menu' => $this->menu->forUser($request->user()),
            'order' => $order->load(['storefront', 'salesOrder.lines.product', 'customer', ...Customer::placeVia('customer'), 'warehouse', 'pickupBranch', 'assignee']),
            // ⓘ ক্রেতাকে পাঠানোর লিংক — পুরনো অর্ডারে না থাকলে বোতাম দিয়ে বানানো হয় ([[payLink()]])
            'payLink' => filled($order->pay_token) ? route('commerce.pay.show', $order->pay_token) : null,
            // ⭐ D3 — এই অর্ডারের অনলাইন টাকার চেষ্টা (মিলানোর জন্য গেটওয়ের নম্বর আর খাতার রসিদসহ)
            'payments' => OnlinePayment::query()->with('refunds')->where('online_order_id', $order->id)->latest('id')->get(),
            // ⭐ D4 — কুরিয়ারের পার্সেল, বুক করার কুরিয়ার আর জোন (অর্ডারের এলাকা থেকে আন্দাজ করা জোন আগে বাছা)
            'shipments' => Shipment::query()->with('events')->where('online_order_id', $order->id)->latest('id')->get(),
            'couriers' => CourierAccount::query()->where('is_active', true)->whereIn('courier', CourierAccount::OUTSIDE)->orderBy('courier')->get(),
            'zones' => DeliveryZone::query()->where('is_active', true)->orderBy('name')->get(),
            'guessedZone' => DeliveryZone::forArea($order->ship_area),
            // ⭐ D5ক — ফেরতের অনুরোধ আর আর কত চাওয়া যায়
            'returnRows' => OnlineReturn::query()->where('online_order_id', $order->id)->latest('id')->get(),
            'returnRoom' => app(OnlineReturns::class)->returnable($order) ? app(OnlineReturns::class)->room($order) : [],
            'returnKits' => app(OnlineReturns::class)->returnable($order) ? app(OnlineReturns::class)->kitRoom($order) : [],
            // ⭐ গ্যাপ ৬১ — এই ফোনে আগে কতগুলো পার্সেল ফেরত এসেছে (COD ঝুঁকি)
            'returnedParcels' => filled($order->ship_phone) ? Shipment::query()->where('status', ShipmentStatus::RETURNED->value)
                ->whereIn('online_order_id', OnlineOrder::query()->where('ship_phone', $order->ship_phone)->select('id'))->count() : 0,
            // ⭐ গ্যাপ ৫০ — কাকে দেওয়া যায়
            'assignable' => $request->user()?->can('commerce.order.manage') ? app(OrderAssignment::class)->staff((int) $order->company_id) : collect(),
        ]);
    }

    /** ⓘ টাকা এসেছে কিন্তু খাতায় ওঠেনি (যেমন সইয়ের নিয়ম) — আবার চেষ্টা; একবারই বসে ([[OnlinePayments::book()]]) */
    public function bookPayment(OnlinePayment $payment): RedirectResponse
    {
        $voucher = app(OnlinePayments::class)->book($payment);

        return back()->with('saved', $voucher !== null
            ? __('commerce::payment.booked', ['no' => $voucher->document_no])
            : __('commerce::payment.not_booked', ['why' => (string) $payment->fresh()?->failed_reason]));
    }

    /** ⭐ D3-২ — ফেরত; গেটওয়ে নিজে না পারলে পোর্টালের নম্বর লাগে ([[OnlinePayments::refund()]]) */
    public function refund(Request $request, OnlinePayment $payment): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'reason' => ['required', 'string', 'max:255'],
            'refund_ref' => ['nullable', 'string', 'max:120'],
        ]);

        $refund = app(OnlinePayments::class)->refund($payment, (string) $data['amount'], $data['reason'], $data['refund_ref'] ?? null);

        return back()->with('saved', $this->refundWord($refund));
    }

    /** ⓘ সই হওয়া ফেরত, গেটওয়ে নিজে পারেনি — পোর্টালের নম্বর ([[OnlinePayments::recordRef()]]) */
    public function refundRef(Request $request, OnlineRefund $refund): RedirectResponse
    {
        $data = $request->validate(['refund_ref' => ['required', 'string', 'max:120']]);

        return back()->with('saved', $this->refundWord(app(OnlinePayments::class)->recordRef($refund, $data['refund_ref'])));
    }

    /** ⭐ D5ঘ — বাতিল অর্ডারের কার্ডের টাকা কার্ডে ফেরত ([[OrderGiftCards::restore()]]) */
    public function restoreGift(OrderGiftCard $orderGiftCard): RedirectResponse
    {
        $row = app(OrderGiftCards::class)->restore($orderGiftCard);

        return back()->with('saved', __('commerce::payment.gift_restored_done', ['amount' => Money::format($row->amount, 2)]));
    }

    private function refundWord(OnlineRefund $refund): string
    {
        $amount = Money::format($refund->amount, 2);

        return match ($refund->status) {
            OnlineRefund::PENDING => __('commerce::payment.refund_asked', ['amount' => $amount]),
            OnlineRefund::AWAITING_REF => __('commerce::payment.refund_awaiting_ref', ['amount' => $amount]),
            default => __('commerce::payment.refunded', ['amount' => $amount, 'ref' => $refund->ref])
                .($refund->books_note !== null ? ' '.__('commerce::payment.not_booked', ['why' => $refund->books_note]) : ''),
        };
    }

    public function payLink(OnlineOrder $order): RedirectResponse
    {
        $this->orders->payLink($order);

        return back()->with('saved', __('commerce::order.pay_link_made'));
    }

    public function ready(OnlineOrder $order): RedirectResponse
    {
        $this->orders->markReady($order);

        return back()->with('saved', __('commerce::order.now_ready'));
    }

    public function handOver(Request $request, OnlineOrder $order): RedirectResponse
    {
        // ⭐ গ্যাপ ৩২ — ক্রেতার বলা নেওয়ার কোড (লাগলে)
        $data = $request->validate(['pickup_code' => ['nullable', 'string', 'max:12']]);
        $this->orders->handOver($order, $data['pickup_code'] ?? null);

        // ⓘ চালান ছাড়া হাতে দেওয়া থামে না, কেবল জানায় — মাল খাতায় নামে চালানে (CO, 20 Dec 2026)
        $back = back()->with('saved', __('commerce::order.now_handed_over'));

        return $order->challanPending() ? $back->with('warning', __('commerce::order.handed_over_no_challan')) : $back;
    }

    public function cancel(Request $request, OnlineOrder $order): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->orders->cancel($order, $data['reason']);

        return back()->with('saved', __('commerce::order.now_cancelled'));
    }

    private function list(Request $request, ?Fulfilment $only): View
    {
        $list = OnlineOrder::query()->with(['storefront', 'salesOrder', 'customer', ...Customer::placeVia('customer'), 'pickupBranch'])->inViewedBranch()
            ->when($only, fn ($q, Fulfilment $f) => $q->where('fulfilment', $f->value))
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($query, $term) => $query->where(fn ($w) => $w
                ->where('ship_phone', 'like', '%'.preg_replace('/\D+/', '', $term).'%')
                ->orWhere('ship_name', 'like', "%{$term}%")
                ->orWhereHas('salesOrder', fn ($s) => $s->where('document_no', 'like', "%{$term}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('name_en', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))))
            // ⭐ গ্যাপ ৪৪ — ট্যাগ ধরে ছাঁকা (অর্ডারের পাতার ট্যাগের লিংক থেকে)
            ->when($this->tagFilter($request), fn ($query, string $tag) => $query->whereJsonContains('tags', $tag))
            // ⭐ গ্যাপ ৫০ — আমার অর্ডার: কেবল আমাকে দেওয়া
            ->when($request->boolean('mine'), fn ($query) => $query->where('assigned_to', (int) $request->user()?->id))
            ->tap(fn ($q) => ListSort::apply($q, $request, ['newest' => ['id', 'desc'], 'oldest' => ['id', 'asc']]));

        $status = collect(OnlineOrderStatus::cases())->mapWithKeys(fn (OnlineOrderStatus $s) => [$s->value => __('commerce::order.status.'.$s->value)])->all();
        $fulfilment = collect(Fulfilment::cases())->mapWithKeys(fn (Fulfilment $f) => [$f->value => __('commerce::order.fulfilment.'.$f->value)])->all();

        $filters = Columns::set([
            Columns::is('status', __('commerce::order.field.status'), 'status', $status),
            $only === null ? Columns::is('fulfilment', __('commerce::order.field.fulfilment'), 'fulfilment', $fulfilment) : null,
            // ⭐ গ্যাপ ৭৫ — এলাকা (ডেলিভারি জোন) আর কুরিয়ার ধরে ছাঁকা
            $only === Fulfilment::PICKUP ? null : Columns::is('zone', __('commerce::order_queue.zone'), 'commerce_orders.zone_id',
                DeliveryZone::query()->orderBy('name')->limit(200)->pluck('name', 'id')->all()),
            $only === Fulfilment::PICKUP ? null : $this->courierFacet(),
        ]);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at', of: ['customer_id', 'warehouse_id', 'storefront_id'], by: 'created_by'));
        $filters->apply($list, $request);

        /*
         * ⭐ সর্বমোট — গোটা ছাঁকা তালিকার অর্ডারের মোট, বাতিল বাদ ([[GrandTotals]]; sv23 লাল)।
         * ⓘ মোট বিক্রয় আদেশে থাকে — সারিপিছু একটা ছোট প্রশ্ন, শাখার দেয়াল ছাড়া (অর্ডার তালিকা নিজেই দেখা শাখার)।
         */
        $grand = $this->grandTotals((clone $list)->select(['commerce_orders.id', 'commerce_orders.status'])
            ->addSelect(['so_total' => SalesOrder::acrossBranches()->select('total')->whereColumn('sal_orders.id', 'commerce_orders.sales_order_id')]),
            ['total' => "CASE WHEN t.status <> '".OnlineOrderStatus::CANCELLED->value."' THEN t.so_total ELSE 0 END"]);

        return view('commerce::order.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'grand' => $grand,
            'orders' => $list->paginate(PerPage::of())->withQueryString(),
            'only' => $only,
            'q' => $request->query('q'),
            'tag' => $this->tagFilter($request),
            'mine' => $request->boolean('mine'),
            // ⭐ গ্যাপ ৭৫ — ট্র্যাকিং CSV-র কুরিয়ার বাছাই (কেবল চালু হিসাব)
            'importCouriers' => $only === Fulfilment::DELIVERY ? CourierAccount::query()->where('is_active', true)->orderBy('id')->get(['id', 'courier'])
                ->mapWithKeys(fn (CourierAccount $a) => [$a->id => __('commerce::shipment.courier.'.$a->courier).' #'.$a->id])->all() : [],
        ]);
    }

    /** ⓘ গ্যাপ ৭৫ — যে কুরিয়ারে পার্সেল গেছে (বাতিল পার্সেল বাদ); কুরিয়ারের হিসাব না থাকলে ছাঁকনিও নেই */
    private function courierFacet(): ?ChoiceFacet
    {
        $choices = [];
        foreach (CourierAccount::query()->orderBy('id')->limit(50)->get(['id', 'courier']) as $account) {
            $choices[(string) $account->id] = [
                'label' => __('commerce::shipment.courier.'.$account->courier).' #'.$account->id,
                'apply' => fn ($q) => $q->whereExists(fn ($s) => $s->selectRaw('1')->from('commerce_shipments')
                    ->whereColumn('commerce_shipments.online_order_id', 'commerce_orders.id')
                    ->where('commerce_shipments.courier_id', $account->id)
                    ->where('commerce_shipments.status', '<>', ShipmentStatus::CANCELLED->value)),
            ];
        }

        return $choices === [] ? null : (new ChoiceFacet('courier', __('commerce::order_queue.courier'), $choices))->look('teal', '🚚');
    }

    /** ⓘ গ্যাপ ৪৪ — ?tag= কেবল বৈধ এক ট্যাগ হলে; নইলে ছাঁকা নয় */
    private function tagFilter(Request $request): ?string
    {
        $raw = $request->query('tag');

        if (! is_string($raw) || trim($raw) === '' || str_contains($raw, ',')) {
            return null;
        }

        try {
            return OrderTags::parse($raw)[0] ?? null;
        } catch (ValidationException) {
            return null;
        }
    }

    private function form(Request $request, Fulfilment $fulfilment): View
    {
        $name = fn ($m) => $m->code.' · '.(app()->getLocale() === 'bn' && filled($m->name_bn) ? $m->name_bn : $m->name_en);
        $shops = Storefront::query()->where('status', StorefrontStatus::LIVE->value)->orderBy('code')->get();
        $shop = $shops->firstWhere('id', (int) $request->query('shop')) ?? $shops->first();

        // ⓘ কেবল এই দোকানে প্রকাশিত পণ্য — দাম আর মজুদ সেবা আবার যাচাই করে
        $productIds = $shop ? StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->pluck('product_id') : collect();

        return view('commerce::order.form', [
            'menu' => $this->menu->forUser($request->user()),
            'fulfilment' => $fulfilment,
            'shops' => $shops->mapWithKeys(fn ($s) => [$s->id => $s->code.' · '.$s->name()])->all(),
            'shop' => $shop,
            'products' => Product::query()->whereIn('id', $productIds)->where('is_active', true)->orderBy('code')->limit(2000)->get()
                ->mapWithKeys(fn ($p) => [$p->id => $name($p)])->all(),
            // ⛔ হেডারের শাখার গ্রাহক — একই মানুষ প্রতি শাখায় আলাদা গ্রাহক (sv23 লাল)
            'customers' => Customer::query()->inViewedBranch()->orderBy('code')->limit(2000)->get()->mapWithKeys(fn ($c) => [$c->id => $name($c)])->all(),
            'branches' => Branch::query()->orderBy('code')->get()->mapWithKeys(fn ($b) => [$b->id => $name($b)])->all(),
            'payModes' => [OnlineOrder::COD => __('commerce::order.pay_mode.cod'), OnlineOrder::PREPAID => __('commerce::order.pay_mode.prepaid')],
            'fulfilments' => collect(Fulfilment::cases())->mapWithKeys(fn (Fulfilment $f) => [$f->value => __('commerce::order.fulfilment.'.$f->value)])->all(),
        ]);
    }
}
