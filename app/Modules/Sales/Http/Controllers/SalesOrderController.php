<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\Concerns\GrandTotals;
use App\Core\Concerns\SortsLists;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\PackConversion;
use App\Modules\Sales\Http\Requests\SalesOrderRequest;
use App\Modules\Sales\Models\DeliveryOrder;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\OrderProgress;
use App\Modules\Sales\Services\OrderTracking;
use App\Modules\Sales\Services\SalesOrderService;
use App\Modules\Sales\Services\SellableStock;
use App\Modules\Sales\Support\DeliveryOrderStatus;
use App\Modules\Sales\Support\OrderListFilters;
use App\Modules\Sales\Support\SalesOrderStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * বিক্রয় আদেশ — পর্দা।
 */
class SalesOrderController extends Controller implements HasMiddleware
{
    use AuthorizesResource;
    use GrandTotals;
    use SortsLists;

    public function __construct(
        private readonly SalesOrderService $service,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            ...static::resourcePermissions(SalesOrder::class, 'order'),
            // ⓘ ট্র্যাকিং পাতাটা কেবল পড়ার — আদেশ দেখার অনুমতিই যথেষ্ট
            new Middleware('can:sales.order.view', only: ['track']),
            new Middleware('can:sales.order.update', only: ['confirm']),
            new Middleware('can:sales.order.cancel', only: ['cancel']),
            // ⭐ বন্ধ — নিজের চাবি (মালিক, ৪ অক্টোবর ২০২৬; [[SalesOrderService::close()]])
            new Middleware('can:sales.order.close', only: ['close']),
            /*
             * ⭐ নতুন ধারার দুই দরজা (নকশার ধাপ ৮)। পরিমাণ কমানো: আদেশ দেখার চাবি, আর ভিতরে সেবা নিজে দেখে মানুষটা এখনকার
             * অনুমোদনকারী কি না ([[SalesOrderService::setApprovedQuantities()]] → ৪০৩)। বাকিটা বন্ধ: বন্ধের চাবি।
             */
            new Middleware('can:sales.order.view', only: ['quantities']),
            new Middleware('can:sales.order.close', only: ['rejectRest']),
        ];
    }

    /**
     * আদেশ কোথায় দাঁড়িয়ে — আদেশ · আংশিক · মাল গেছে · বিল হয়েছে।
     *
     * ── ⭐ মালিকের চাওয়া, ১৯ সেপ্টেম্বর ২০২৬ ─────────────────────────
     * *"এখানে Order Tracking-এর ব্যবস্থা করতে হবে… অ্যাপ ১০০% হওয়ার পর
     * সব customer তার নিজের, employee তার অধীনের সকল order ট্রেস করতে
     * পারবে।"*
     *
     * ⓘ আজ পাতাটা কর্মীদের — সব আদেশ, আর প্রতিটার ধাপ। ⚠️ গ্রাহকের
     * নিজের আদেশ পরের ধাপ, কিন্তু আজকের পাতাটা সত্যিকারের কাজ করে:
     * "আসছে" লেখা খালি বোতাম বসানো এখানে নিয়মবিরুদ্ধ।
     *
     * ⓘ হিসাবটা [[OrderTracking]]-এ, আর সেখানেই লেখা কেন সাব-কোয়েরি।
     */
    public function track(Request $request, OrderTracking $tracking): View
    {
        $term = trim(PhoneInput::text($request, 'q')) ?: null;
        $stage = in_array($request->query('stage'), OrderTracking::STAGES, true)
            ? PhoneInput::text($request, 'stage')
            : 'all';

        // ⓘ গ্রাহকের পাতা থেকে এলে কেবল তাঁর আদেশ — সংখ্যা আর তালিকা এক কথা বলে
        $customerId = (int) $request->query('customer') ?: null;

        // ⭐ ছাঁকনি — তারিখ, ডিপো, এলাকা, টাকা (মালিকের অডিট, ২৫ নভেম্বর ২০২৬)
        $filters = app(OrderListFilters::class)->track();
        $also = function ($q) use ($filters, $request): void {
            $filters->apply($q, $request);
        };

        return view('sales::order.track', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, fn () => $tracking->query($term, $stage, $customerId), $request),
            'orders' => $tracking->rows($term, $stage, $customerId, $also),
            // ⭐ যোগফলের পট্টি — গোটা ছাঁকনির আদেশের মোট, পাতার নয় (মালিক, ৫ অক্টোবর ২০২৬)
            'grand' => $this->grandTotals($tracking->query($term, $stage, $customerId, $also), ['total' => 't.total']),
            'counts' => $tracking->counts($term, $customerId, $also),
            'tracking' => $tracking,
            'stage' => $stage,
            'customer' => $customerId === null ? null : Customer::query()->with(Customer::PLACE)->find($customerId),
        ]);
    }

    public function index(Request $request, OrderTracking $tracking): View
    {
        /*
         * ⭐ ট্যাব — অপেক্ষমাণ, আংশিক, ব্যাক অর্ডার, ইতিহাস এক তালিকায় (নকশার পর্যালোচনা, ধাপ ৭-এর ২,
         * ১ অক্টোবর ২০২৬)। ⓘ অচেনা বা চাবিহীন ট্যাব মানে "সব" — ভুল ঠিকানায় খালি পাতা নয়।
         */
        $tab = PhoneInput::text($request, 'tab', OrderTracking::LIST_ALL);
        $tab = isset(OrderTracking::LIST_TABS[$tab])
            && ($request->user()?->can(OrderTracking::LIST_TABS[$tab]['permission']) ?? false)
            ? $tab : OrderTracking::LIST_ALL;

        /*
         * ⭐ ছাঁকনি — কেন্দ্রীয় ইঞ্জিন ([[OrderListFilters]], ১৫ নভেম্বর ২০২৬): অবস্থা, মাল যাওয়া, তারিখ, ডিপো, এলাকা, টাকা।
         * ⓘ তালিকার নিজের কোয়েরি ছাঁকনি ছাড়া — খোঁজা, উপরের ট্যাব, বাতিল লুকানো (নিয়ম ৫) আর "কেবল আমার"; প্যানেলের
         *   সংখ্যা আর কার্ড এটা থেকেই।
         */
        $filters = app(OrderListFilters::class)->set();
        $base = function () use ($request, $tracking, $tab) {
            // বাতিলগুলো লুকানো, মোছা নয় (নিয়ম ৫) — "সব" ট্যাবে চাইলে দেখা যায়
            $orders = $tracking->applyListTab(SalesOrder::query()->search($request->query('q')), $tab, $request->boolean('cancelled'));

            /*
             * ⭐ "কেবল আমার সইয়ের অপেক্ষায়" — সইয়ের ট্যাবের ভিতরে (নকশার §৪)। ⓘ সইয়ের ইনবক্সের একই প্রশ্ন
             * ([[ApprovalEngine::pendingQueryFor()]]), তাই দুই পাতা কখনো দুই কথা বলে না।
             */
            if ($tab === OrderTracking::LIST_AWAITING && $request->boolean('mine') && $request->user() !== null) {
                $orders->whereIn('sal_orders.id', app(ApprovalEngine::class)->pendingQueryFor($request->user())
                    ->where('approvable_type', SalesOrder::class)
                    ->where('action', SalesOrderService::APPROVAL_ACTION)
                    ->select('approvable_id'));
            }

            return $orders;
        };

        // ⓘ ট্যাবের গোনা খোঁজা আর সব ছাঁকনি মানে — নাহলে ট্যাব বলত "১২০" আর খুললে দেখাত "৩"
        $countBase = SalesOrder::query()->search($request->query('q'));
        $filters = $filters->plus(Standard::facets($base(), of: ['customer_id', 'warehouse_id'], by: 'created_by'));
        $filters->apply($countBase, $request);
        $counts = $tracking->listCounts($countBase);

        $query = $base()->with(['customer.location.parent', 'customer.branch', 'warehouse']);
        $filters->apply($query, $request);

        $sort = $this->applySort($query, $request, [
            'recent' => fn ($q) => $q->orderByDesc('trx_date')->orderByDesc('id'),
            'oldest' => fn ($q) => $q->orderBy('trx_date')->orderBy('id'),
            'largest' => fn ($q) => $q->orderByDesc('total'),
            'customer' => fn ($q) => $q->orderBy('customer_id')->orderByDesc('trx_date'),
        ]);

        return view('sales::order.index', [
            'menu' => $this->menu->forUser($request->user()),
            // ⭐ ফেরত আর বাতিল মোটে নয় — ফোনের দরজার একই নিয়ম (fe, ১৭ অক্টোবর ২০২৬)
            'grand' => $this->grandTotals((clone $query)->whereNotIn($query->getModel()->qualifyColumn('status'), SalesOrderStatus::UNCOUNTED), ['total' => 't.total']),
            'orders' => $orders = $query->paginate(PerPage::of())->withQueryString(),
            // ⭐ প্রতিটা আদেশের অবস্থা ও অগ্রগতি — পাতার পঞ্চাশটার জন্য একবারে ([[OrderProgress::compute()]])
            'states' => app(OrderProgress::class)->compute($orders->getCollection()),
            'q' => $request->query('q'),
            // ⭐ ছাঁকনি প্যানেল আর কার্ড — ইঞ্জিন থেকে
            'filters' => Panel::of($filters, $base, $request),
            'sort' => $sort,
            'sortOptions' => $this->sortLabels(),
            'showCancelled' => $request->boolean('cancelled'),
            'tab' => $tab,
            'tabs' => $this->listTabs($request, $tab, $counts),
            'mine' => $request->boolean('mine'),
        ]);
    }

    /**
     * তালিকার ওপরের ট্যাব — যে ট্যাব খোলার চাবি নেই সে আঁকা হয় না (চাপলে ৪০৩-এর চেয়ে না দেখানো ভালো)।
     *
     * ⓘ ঠিকানায় বাকি ছাঁকনি (খোঁজা, তারিখ, সাজানো) থাকে; পাতা নম্বর যায় না, নতুন ট্যাব প্রথম পাতা থেকে।
     *
     * @param  array<string, int>  $counts
     * @return list<array{key: string, label: string, hint: string, url: string, count: int, active: bool}>
     */
    private function listTabs(Request $request, string $active, array $counts): array
    {
        $keep = $request->except(['tab', 'page']);
        $tabs = [];

        foreach (OrderTracking::LIST_TABS as $key => $tab) {
            if (! ($request->user()?->can($tab['permission']) ?? false)) {
                continue;
            }

            $tabs[] = [
                'key' => $key,
                'label' => __($tab['label']),
                'hint' => __($tab['hint']),
                'url' => route('sales.order.index', $key === OrderTracking::LIST_ALL ? $keep : [...$keep, 'tab' => $key]),
                'count' => $counts[$key] ?? 0,
                'active' => $key === $active,
            ];
        }

        /*
         * ⭐ "পুরনো DO (n)" — কেবল যতক্ষণ কোম্পানিতে খোলা DO আছে, আর DO দেখার চাবি থাকলে; চাপলে DO-র ডেস্ক (নকশার §৪)।
         * ⓘ খোলা DO নিজের নম্বরে শেষ হয় — শেষ হলে ট্যাবটা নিজেই সরে।
         */
        if ($request->user()?->can('sales.do.view') ?? false) {
            $openDos = DeliveryOrder::query()->whereNotIn('status', DeliveryOrderStatus::CLOSED)->count();

            if ($openDos > 0) {
                $tabs[] = [
                    'key' => 'old_do',
                    'label' => __('sales::order_status.tab_old_do'),
                    'hint' => __('sales::order_status.hint_tab_old_do'),
                    'url' => route('sales.delivery_order.index'),
                    'count' => $openDos,
                    'active' => false,
                ];
            }
        }

        return $tabs;
    }

    public function create(Request $request): View
    {
        return view('sales::order.form', [
            'menu' => $this->menu->forUser($request->user()),
            'order' => new SalesOrder(['trx_date' => now()->toDateString()]),
            ...$this->formData(),
        ]);
    }

    public function store(SalesOrderRequest $request): RedirectResponse
    {
        $document = $this->service->create($request->documentData(), $request->lineData());

        return redirect()
            ->route('sales.order.show', $document)
            ->with('saved', __('sales::message.order_created'));
    }

    public function show(Request $request, SalesOrder $order): View
    {
        $order->load(['lines.product.unit', 'customer', 'warehouse', 'challans', 'creator', 'quotation']);

        $order->loadMissing('closer');

        return view('sales::order.show', [
            'menu' => $this->menu->forUser($request->user()),
            'order' => $order,
            // ⭐ মাথার আর প্রতি লাইনের অবস্থা ও অগ্রগতি ([[OrderProgress]], মালিক, ৪ অক্টোবর ২০২৬)
            'status' => app(OrderProgress::class)->of($order),
            ...$this->flowFacts($request, $order),
        ]);
    }

    /**
     * ⭐ আদেশের পাতার নতুন ধারার অংশ — সইয়ের অপেক্ষা, পরিমাণ কমানোর অধিকার, ধরা মাল, আর "জমা" বোতাম (নকশার ধাপ ৮)।
     *
     * @return array{approval: ?Approval, mayLower: bool, held: array<int, string>, atp: array<int, array{have: string, want: string}>, replacesDo: bool}
     */
    private function flowFacts(Request $request, SalesOrder $order): array
    {
        $engine = app(ApprovalEngine::class);
        $approval = $order->status === SalesOrderStatus::AWAITING_APPROVAL
            ? $engine->latestFor($order, SalesOrderService::APPROVAL_ACTION)
            : null;
        $approval = $approval?->isPending() ? $approval : null;

        return [
            'approval' => $approval,
            'mayLower' => $approval !== null && $request->user() !== null && $engine->canDecide($approval, $request->user()),
            'held' => $order->status === SalesOrderStatus::CONFIRMED && $order->warehouse_id !== null
                ? $this->service->heldByThisOrder($order)
                : [],
            'atp' => $this->atp($order),
            'replacesDo' => $this->service->replacesDo(),
        ];
    }

    /** ⓘ কত আছে আর কত চাই — ফোনের আদেশের একই উৎস ([[SalesOrderService::availableToPromise()]]) */
    private function atp(SalesOrder $order): array
    {
        return $this->service->availableToPromise($order);
    }

    /**
     * ⭐ সুপারভাইজার পরিমাণ কমান — পাতা থেকে ([[SalesOrderService::setApprovedQuantities()]]: কেবল এখনকার অনুমোদনকারী, ০ থেকে চাওয়া)।
     */
    public function quantities(Request $request, SalesOrder $order): RedirectResponse
    {
        $data = $request->validate(
            ['qty' => ['required', 'array'], 'qty.*' => ['required', 'numeric', 'min:0']],
            [],
            ['qty.*' => __('sales::order_status.field_lower_qty')],
        );

        $this->service->setApprovedQuantities(
            $order,
            array_map(fn ($v) => (string) $v, $data['qty']),
            $request->user(),
        );

        return redirect()
            ->route('sales.order.show', $order)
            ->with('saved', __('sales::order_status.lower_saved'));
    }

    /**
     * ⭐ এক লাইনের বাকিটা "আর দেওয়া হবে না" — পাতা থেকে, কারণসহ ([[SalesOrderService::rejectRemainder()]])।
     */
    public function rejectRest(Request $request, SalesOrder $order): RedirectResponse
    {
        $data = $request->validate(
            [
                'line_id' => ['required', 'integer'],
                'reject_qty' => ['required', 'numeric', 'gt:0'],
                'reject_reason' => ['required', 'string', 'max:255'],
            ],
            [],
            [
                'line_id' => __('sales::order_status.field_reject_line'),
                'reject_qty' => __('sales::order_status.field_reject_qty'),
                'reject_reason' => __('sales::order_status.field_reject_reason'),
            ],
        );

        $line = $order->lines()->whereKey((int) $data['line_id'])->firstOrFail();

        $this->service->rejectRemainder($line, (string) $data['reject_qty'], (string) $data['reject_reason']);

        return redirect()
            ->route('sales.order.show', $order)
            ->with('saved', __('sales::order_status.reject_saved'));
    }

    public function edit(Request $request, SalesOrder $order): View
    {
        $order->load(['lines.product']);

        return view('sales::order.form', [
            'menu' => $this->menu->forUser($request->user()),
            'order' => $order,
            ...$this->formData(),
        ]);
    }

    public function update(SalesOrderRequest $request, SalesOrder $order): RedirectResponse
    {
        $this->service->update($order, $request->documentData(), $request->lineData());

        return redirect()
            ->route('sales.order.show', $order)
            ->with('saved', __('sales::message.order_updated'));
    }

    public function confirm(SalesOrder $order): RedirectResponse
    {
        $this->service->confirm($order);

        return redirect()
            ->route('sales.order.show', $order)
            ->with('saved', __('sales::message.order_confirmed'));
    }

    public function cancel(Request $request, SalesOrder $order): RedirectResponse
    {
        $reason = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ])['reason'];

        $this->service->cancel($order, $reason);

        return redirect()
            ->route('sales.order.show', $order)
            ->with('saved', __('sales::message.order_cancelled'));
    }

    /**
     * ⭐ আদেশ বন্ধ — পুরো বিলের পরে কারণ ছাড়া, কম রেখে কারণসহ ([[SalesOrderService::close()]])।
     */
    public function close(Request $request, SalesOrder $order): RedirectResponse
    {
        // ⛔ বন্ধের নিজের চাবি — middleware()-এর পাশাপাশি পদ্ধতির ভিতরেও, যাতে দরজা কোনো পথেই খোলা না থাকে
        $this->authorize('sales.order.close');

        // ⓘ ঘরের নাম পর্দার ভাষায় — বার্তায় ডাটাবেসের কলাম ("close reason") নয়
        $reason = $request->validate(
            ['close_reason' => ['nullable', 'string', 'max:500']],
            [],
            ['close_reason' => __('sales::order_status.field_close_reason')],
        )['close_reason'] ?? null;

        $this->service->close($order, $reason);

        return redirect()
            ->route('sales.order.show', $order)
            ->with('saved', __('sales::order_status.closed_flash'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        /*
         * ⚠️ `withOutstanding()` — নিচের `customerTerms`-এর জন্য, আর
         * কারণটা গোনার। প্রতিটা ক্রেতার বকেয়া ওখানে চাওয়া হয়, আর
         * স্কোপটা না দিলে `outstanding()` নিজে খাতা খুঁজত — ক্রেতাপ্রতি
         * একটা কোয়েরি। ⓘ ছয়জনের ডেমোতে চোখে পড়ে না, তিন হাজার
         * ক্রেতার ডিপোতে পাতা খোলা মানেই তিন হাজার কোয়েরি।
         */
        $customers = Customer::query()->inViewedBranch()->active()->withOutstanding()->with(Customer::PLACE)->orderBy('name_en')->get();
        $products = Product::query()->soldInViewedBranch()->active()->with('unit')->orderBy('name_en')->get();

        return [
            'customers' => $customers,
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            'products' => $products,

            /*
             * ⭐ ক্রেতার খাতা — ২১ সেপ্টেম্বর ২০২৬, মালিকের নির্দেশে।
             *
             * ⓘ পুরো তালিকাটা পাতার সাথেই একবার যায়, তাই ক্রেতা বদলালে
             * নতুন কোনো অনুরোধ লাগে না — কাউন্টারের পর্দা ঠিক এভাবেই করে।
             */
            /*
             * ⚠️ অঙ্কগুলো **স্ট্রিং** হয়ে যায়, float হয়ে নয়।
             *
             * ⛔ প্রথমে `(float)` লেখা হয়েছিল, আর [[MoneyIsNeverAFloatTest]]
             * সেটা ধরে ফেলল — ঠিক কাজ করেছে। ⓘ পর্দায় সংখ্যাটা কেবল
             * দেখানো হয় (`x-text`), তাই float বানানোর কোনো দরকারই নেই,
             * অথচ ১২৩৪.৫৬ একদিন ১২৩৪.৫৬০০০০০০০১ হয়ে ফুটে উঠতে পারত।
             *
             * ⓘ সীমা ছাড়ানোর তুলনাটা ব্রাউজারে `parseFloat` দিয়ে হয়, আর
             * সেখানে স্ট্রিং দিলেও একই উত্তর।
             */
            'customerTerms' => $customers->mapWithKeys(fn (Customer $c) => [$c->id => [
                /*
                 * ⓘ দুইটা ঘর, দুইটা কাজ। কাঁচা মানটা তুলনার জন্য (সীমা
                 * ছাড়িয়েছে কি না), আর লেখাটা দেখানোর জন্য।
                 *
                 * ⚠️ একটাই ঘর রাখলে হয় পর্দায় `5000.0000` ফুটত (ঘরটা
                 * `decimal:4`), নয় তুলনায় `12,31,87,500.00`-র কমাগুলো
                 * `parseFloat` ভেঙে দিত।
                 */
                'limit' => $c->effectiveCreditLimit(),
                'due' => (string) $c->outstanding(),
                'limit_text' => Money::format($c->effectiveCreditLimit()),
                'due_text' => Money::format($c->outstanding()),
            ]])->all(),

            /*
             * ⭐ বারকোড → পণ্য।
             *
             * ⚠️ বারকোড ছাড়া পণ্যগুলো বাদ, নাহলে একটা ফাঁকা চাবি সব
             * বারকোডহীন পণ্যের একটাকে ধরে বসত।
             */
            'barcodes' => $products
                ->filter(fn (Product $p) => (string) $p->barcode !== '')
                ->mapWithKeys(fn (Product $p) => [(string) $p->barcode => (string) $p->id])
                ->all(),

            /*
             * ⭐ প্যাকের বারকোড → পণ্য ও পরিমাণ — ধাপ ৬, ২২ সেপ্টেম্বর ২০২৬।
             *
             * ⛔ বারকোডগুলো সংরক্ষিত হত, কিন্তু কোনো পর্দা ওগুলো
             * খুঁজত না — স্ক্যানার কেবল পণ্যের নিজেরটা মিলাত।
             *
             * ⓘ আলাদা চাবি, এক মানচিত্রে মিশিয়ে নয়: পণ্যের
             * বারকোডে পরিমাণ সবসময় ১, আর প্যাকেরটাতে `factor`।
             * ⚠️ মিশালে একটাই মানচিত্রে দুই রকম মান বসত, আর JS-এ
             * কেন একটায় সংখ্যা আর অন্যটায় বস্তু তা বোঝা যেত না।
             */
            'packBarcodes' => app(PackConversion::class)->barcodesFor($products),

            /*
             * ⭐ কতটা বেচা যায় — কাউন্টারের **একই** সূত্রে।
             *
             * ⛔ এখানে আলাদা করে গুনলে একই পণ্যের পাশে দুই পর্দায় দুইটা
             * সংখ্যা বসত ([[SellableStock]]-এ কারণ লেখা)।
             *
             * ⓘ গুদাম ধরা হয় না: অর্ডারের ফর্মে গুদামের ঘরটা বদলানো যায়,
             * আর পাতাটা তখন নতুন করে আসে না। ⚠️ তাই সংখ্যাটা **সব গুদাম
             * মিলিয়ে** — একটা ইঙ্গিত হিসেবে সেটাই সৎ, কারণ একটা নির্দিষ্ট
             * গুদামের সংখ্যা দেখিয়ে সেটা বাসি রাখা আরও খারাপ।
             */
            'stock' => app(SellableStock::class)->byProduct(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sortLabels(): array
    {
        return [
            'recent' => __('sales::sort.recent'),
            'oldest' => __('sales::sort.oldest'),
            'largest' => __('sales::sort.largest'),
            'customer' => __('sales::sort.customer'),
        ];
    }
}
