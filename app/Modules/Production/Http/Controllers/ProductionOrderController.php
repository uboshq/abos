<?php

declare(strict_types=1);

namespace App\Modules\Production\Http\Controllers;

use App\Core\Concerns\SortsLists;
use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\ListFilter\ChoiceFacet;
use App\Core\ListFilter\Facets;
use App\Core\ListFilter\FilterSet;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\QualityInspection;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\InProcessCheck;
use App\Modules\Production\Models\ProductionJobWork;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\CapacityPlan;
use App\Modules\Production\Services\InProcessChecks;
use App\Modules\Production\Services\ProductionOrders;
use App\Modules\Production\Support\WarehouseInReach;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ উৎপাদন আদেশ — তালিকা, নতুন, পাতা, প্রতিটা ধাপ আর ছাপা (প্রোডাকশন স্যুট ধাপ ২, ২২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ধাপের অঙ্ক আর খাতা [[ProductionOrders]]-এ (ধাপ ১) — এখানে কেবল অনুরোধ নেওয়া আর ফেরত পাঠানো; ভুল অবস্থায় ধাপটা সেবাই আটকায়।
 */
class ProductionOrderController extends Controller
{
    use SortsLists;

    /** তালিকার ছাঁকনি — মালিকের তিন ঘর (পরিকল্পনা: পরিকল্পিত · চলছে · বন্ধ) আর বাতিল */
    public const STAGES = [
        'planned' => [ProductionOrder::PLANNED],
        'running' => [ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS, ProductionOrder::DONE],
        'closed' => [ProductionOrder::CLOSED],
        'cancelled' => [ProductionOrder::CANCELLED],
    ];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly ProductionOrders $orders,
    ) {}

    public function index(Request $request): View
    {
        $stages = [];
        foreach (self::STAGES as $key => $statuses) {
            $stages[$key] = ['label' => __('production::field.stage_'.$key), 'apply' => fn (Builder $q) => $q->whereIn('status', $statuses)];
        }

        $set = new FilterSet([
            (new ChoiceFacet('stage', __('production::field.stage'), $stages))->look('blue', '●'),
            Facets::dates(__('production::field.planned_on')),
        ]);

        $base = fn () => ProductionOrder::query()
            ->when(PhoneInput::text($request, 'q') !== '', function (Builder $q) use ($request) {
                $term = '%'.PhoneInput::text($request, 'q').'%';
                $q->where(fn (Builder $w) => $w->where('document_no', 'like', $term)
                    ->orWhereHas('product', fn (Builder $p) => $p->where('name_en', 'like', $term)->orWhere('name_bn', 'like', $term)));
            })
            ->when($request->query('from'), fn (Builder $q, $from) => $q->where('planned_on', '>=', $from))
            ->when($request->query('to'), fn (Builder $q, $to) => $q->where('planned_on', '<=', CarbonImmutable::parse((string) $to)->toDateString()));

        $query = $base()->with(['product', 'warehouse', 'bom']);
        $set = $set->plus(Standard::facets($base(), branch: 'branch_id', of: ['warehouse_id', 'product_id'], by: 'created_by'));
        $set->apply($query, $request);

        $sort = $this->applySort($query, $request, [
            'recent' => fn ($q) => $q->orderByDesc('id'),
            'planned_on' => fn ($q) => $q->orderBy('planned_on')->orderBy('id'),
        ]);

        return view('production::order.index', [
            'menu' => $this->menu->forUser($request->user()),
            'orders' => $query->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($set, $base, $request),
            'q' => $request->query('q'),
            'sort' => $sort,
            'sortOptions' => ['recent' => __('production::field.sort_recent'), 'planned_on' => __('production::field.sort_planned_on')],
        ]);
    }

    public function create(Request $request): View
    {
        return view('production::order.create', [
            'menu' => $this->menu->forUser($request->user()),
            // ⓘ চালু আর শেষ হয়ে যায়নি (আজ বা সামনে কার্যকর) — কোন দিনে কোনটা, তা আদেশের তারিখে যাচাই হয় ([[ProductionOrders::plan()]])
            'boms' => Bom::query()->where('is_active', true)->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', now()->toDateString()))
                ->whereHas('inputs')->with('product')->orderBy('code')->orderBy('version')->get(),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            'chosenBom' => $request->integer('bom') ?: null,
            'overReceiptDefault' => $this->orders->companyOverReceiptPercent(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bom_id' => ['required', 'integer', Rule::exists('prd_boms', 'id')->where('company_id', CompanyContext::id())->whereNull('deleted_at')],
            'warehouse_id' => ['required', 'integer', new WarehouseInReach],
            'planned_qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0'],
            'planned_on' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:300'],
            // ⛔ এই আদেশের নিজের গ্রহণের ছাদ — ফাঁকা মানে কোম্পানির সেটিং ([[ProductionOrders::overReceiptPercent()]])
            'over_receipt_percent' => ['nullable', 'integer', 'min:0', 'max:'.ProductionOrders::OVER_RECEIPT_MAX],
        ]);

        $order = $this->orders->plan([...$data, 'planned_qty' => (string) $data['planned_qty']]);

        return redirect()->route('production.order.show', $order)->with('saved', __('production::message.order_planned', ['no' => $order->document_no]));
    }

    public function show(Request $request, ProductionOrder $order): View
    {
        $order->load(['product.unit', 'warehouse', 'bom.lines.product.unit', 'bom.steps.workCenter', 'moves.product', 'times.workCenter', 'jobWorks.workCenter']);
        $centers = WorkCenter::query()->active()->orderBy('code')->get();
        $needs = $this->needRows($order);

        return view('production::order.show', [
            'menu' => $this->menu->forUser($request->user()),
            'order' => $order,
            'needs' => $needs,
            // ⭐ গুদামে আছে কি না — কাঁচামাল দেওয়া যখনও সামনে; আর মেঝেতে যা আছে (ফেরতের ঘর)
            'stock' => in_array($order->status, [ProductionOrder::PLANNED, ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS], true)
                ? $this->orders->availability($order, $needs) : [],
            'onTheFloor' => in_array($order->status, [ProductionOrder::IN_PROGRESS, ProductionOrder::DONE], true) ? $this->orders->onTheFloor($order) : [],
            'releaseWaiting' => $this->orders->releaseWaiting($order),
            // ⭐ প্রক্রিয়ার মাঝে পরিদর্শন — বিন্দু, শেষ রায়, আর এই আদেশের সব পরিদর্শন
            'points' => app(InProcessChecks::class)->points($order),
            'checks' => InProcessCheck::acrossBranches()->with('values')->where('order_id', $order->id)->orderByDesc('id')->get(),
            'centers' => $centers->reject(fn (WorkCenter $c) => $c->isOutside())->values(),
            'outside' => $centers->filter(fn (WorkCenter $c) => $c->isOutside())->values(),
            // ⭐ তৈরি মালের পরিদর্শন (ধাপ ৫) — উৎস এই আদেশ
            'inspections' => QualityInspection::acrossBranches()->where('source_type', ProductionOrder::STOCK_SOURCE)
                ->where('source_id', $order->id)->orderBy('id')->get(),
            // ⭐ কবে শেষ হতে পারে (ধারণক্ষমতার ক্যালেন্ডার) — খোলা আদেশে; কথা-দেওয়া আদেশগুলোর পরে সামনে-ভরাট
            'finish' => in_array($order->status, [ProductionOrder::PLANNED, ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS], true)
                ? ['value' => app(CapacityPlan::class)->build()['orders'][(int) $order->id]['finish'] ?? null]
                : null,
        ]);
    }

    public function print(Request $request, ProductionOrder $order, PrintEngine $print): Response
    {
        // ⛔ বাতিল আদেশ ছাপা হয় না — ছাপলে মেঝেতে চালু আদেশের মতোই দেখাত (ACancelledPaperLooksValidTest-এর নিয়ম)
        abort_if($order->status === ProductionOrder::CANCELLED, 404);

        $order->load(['product.unit', 'warehouse', 'bom']);
        $pdf = $print->render(
            template: 'production::print.order',
            data: ['title' => __('production::doc.order').' '.$order->document_no, 'order' => $order, 'needs' => $this->needRows($order)],
            paper: PaperSize::chosen(PaperSize::fromQuery($request), PaperSize::A4),
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$order->document_no.'.pdf"']);
    }

    public function release(ProductionOrder $order): RedirectResponse
    {
        $order = $this->orders->release($order);

        // ⓘ ছক চালু = সইয়ের জন্য গেল, এখনো পরিকল্পিত
        $back = $this->back($order, $order->status === ProductionOrder::PLANNED ? 'release_asked' : 'released');

        // ⭐ ছাড়ার সময়েই বলা — গুদামে কোন কাঁচামাল কম (মেঝেতে গিয়ে জানার আগে)
        $rows = $this->needRows($order);
        $stock = $this->orders->availability($order, $rows);
        $short = collect($rows)->filter(fn (array $r) => bccomp($stock[(int) $r['product']->id]['short'], '0', 4) > 0)
            ->map(fn (array $r) => $r['product']->name().' '.Money::quantity($stock[(int) $r['product']->id]['short'], 3));

        return $short->isEmpty() ? $back : $back->with('notice', __('production::message.release_short', ['items' => $short->implode(', ')]));
    }

    /** কাঁচামাল দেওয়া — খালি ঘর মানে BOM যতটা বলে ততটা; দিলে কেবল যে সারিতে সংখ্যা লেখা */
    public function issue(Request $request, ProductionOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['nullable', 'array'],
            'lines.*' => ['nullable', 'numeric', PlainNumber::RULE, 'min:0'],
            'on' => ['nullable', 'date'],
        ]);

        $allowed = collect($this->orders->needs($order))
            ->flatMap(fn (array $n) => array_filter([(int) $n['line']->product_id, (int) $n['line']->substitute_product_id]))->all();
        $lines = collect($data['lines'] ?? [])
            ->filter(fn ($qty) => $qty !== null && $qty !== '')
            ->mapWithKeys(fn ($qty, $productId) => [(int) $productId => (string) $qty])
            ->only($allowed)
            ->all();

        // ⓘ সব ঘর খালি = যা বাকি তা-ই (BOM-এর পুরোটা নয় — আগে কিছু দেওয়া থাকলে দুইবার যেত)
        if ($lines === []) {
            $lines = collect($this->needRows($order))
                ->filter(fn (array $row) => bccomp($row['left'], '0', 4) > 0)
                ->mapWithKeys(fn (array $row) => [(int) $row['product']->id => $row['left']])
                ->all();
        }

        $this->orders->issue($order, $lines, $data['on'] ?? null);

        return $this->back($order, 'issued');
    }

    /** ⭐ মেঝেতে বেঁচে যাওয়া কাঁচামাল গুদামে — ঘরগুলো পণ্য আর লট ধরে (`back[পণ্য][লট]`, লট নেই মানে ০) */
    public function giveBack(Request $request, ProductionOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'back' => ['required', 'array', 'max:200'],
            'back.*' => ['array', 'max:200'],
            'back.*.*' => ['nullable', 'numeric', PlainNumber::RULE, 'min:0', 'max:999999999'],
            'note' => ['nullable', 'string', 'max:200'],
            'on' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        $lines = [];
        foreach ($data['back'] as $productId => $lots) {
            foreach ($lots as $batchId => $qty) {
                if ($qty !== null && $qty !== '') {
                    $lines[] = ['product_id' => (int) $productId, 'batch_id' => (int) $batchId ?: null, 'qty' => (string) $qty];
                }
            }
        }

        $this->orders->returnMaterials($order, $lines, $data['note'] ?? null, $data['on'] ?? null);

        return $this->back($order, 'given_back');
    }

    /** শ্রম আর মেশিনের সময় লেখা — কাজের জায়গার হারে চলতি কাজে (ধাপ ৪) */
    public function time(Request $request, ProductionOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'work_center_id' => ['required', 'integer', Rule::exists('prd_work_centers', 'id')->where('company_id', CompanyContext::id())->whereNull('deleted_at')],
            'minutes' => ['required', 'numeric', PlainNumber::RULE, 'gt:0', 'max:100000'],
            'step' => ['nullable', 'string', 'max:120'],
            'on' => ['nullable', 'date'],
        ]);

        $this->orders->logTime($order, (int) $data['work_center_id'], (string) $data['minutes'], $data['step'] ?? null, $data['on'] ?? null);

        return $this->back($order, 'timed');
    }

    /** ⭐ প্রক্রিয়ার মাঝে পরিদর্শন — এক বিন্দুতে মাপ লেখা; রায় নিজে থেকে ([[InProcessChecks::record()]]) */
    public function check(Request $request, ProductionOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'step_id' => ['required', 'integer'],
            'values' => ['required', 'array', 'max:50'],
            'values.*' => ['nullable', 'string', 'max:30'],
            'note' => ['nullable', 'string', 'max:300'],
            'on' => ['nullable', 'date'],
        ]);

        $check = app(InProcessChecks::class)
            ->record($order, (int) $data['step_id'], $data['values'], $data['note'] ?? null, $data['on'] ?? null);

        return redirect()->route('production.order.show', $order)->with($check->passed() ? 'saved' : 'notice',
            __('production::message.qc_checked_'.$check->result, ['no' => $check->document_no, 'step' => $check->step_name]));
    }

    /** ⭐ নষ্ট লেখা — OEE-র মান ([[ProductionOrders::scrap()]]) */
    public function scrap(Request $request, ProductionOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0', 'max:999999999'],
            'reason' => ['required', 'string', 'max:200'],
            'on' => ['nullable', 'date'],
        ]);

        $this->orders->scrap($order, (string) $data['qty'], (string) $data['reason'], $data['on'] ?? null);

        return $this->back($order, 'scrapped');
    }

    /** বাইরের কারিগরের কাছে পাঠানো (ধাপ ৫) */
    public function jobOut(Request $request, ProductionOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'work_center_id' => ['required', 'integer', Rule::exists('prd_work_centers', 'id')->where('company_id', CompanyContext::id())->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:300'],
            'on' => ['nullable', 'date'],
        ]);

        $this->orders->sendOut($order, (int) $data['work_center_id'], $data['note'] ?? null, $data['on'] ?? null);

        return $this->back($order, 'sent_out');
    }

    /** কারিগরের কাছ থেকে ফেরত আর মজুরির বিল (ধাপ ৫) */
    public function jobBack(Request $request, ProductionOrder $order, ProductionJobWork $job): RedirectResponse
    {
        abort_unless((int) $job->order_id === (int) $order->id, 404);

        $data = $request->validate([
            'charge' => ['required', 'numeric', PlainNumber::RULE, 'min:0', 'max:999999999'],
            'bill_no' => ['nullable', 'string', 'max:60'],
            'on' => ['nullable', 'date'],
        ]);

        $this->orders->bringBack($job, (string) $data['charge'], $data['bill_no'] ?? null, $data['on'] ?? null);

        return $this->back($order, 'came_back');
    }

    public function receive(Request $request, ProductionOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0'],
            'on' => ['nullable', 'date'],
            'expiry' => ['nullable', 'date'],
        ]);

        $this->orders->receive($order, (string) $data['qty'], $data['on'] ?? null, $data['expiry'] ?? null);

        return $this->back($order, 'received');
    }

    /** ⭐ সহ-পণ্য/উপজাত গ্রহণ — BOM-এর ভাগ % ধরে ([[ProductionOrders::receiveCoProduct()]]) */
    public function coReceive(Request $request, ProductionOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'qty' => ['required', 'numeric', PlainNumber::RULE, 'gt:0', 'max:999999999'],
            'on' => ['nullable', 'date'],
        ]);

        $this->orders->receiveCoProduct($order, (int) $data['product_id'], (string) $data['qty'], $data['on'] ?? null);

        return $this->back($order, 'co_received');
    }

    public function close(ProductionOrder $order): RedirectResponse
    {
        $this->orders->close($order);

        return $this->back($order, 'closed');
    }

    public function cancel(ProductionOrder $order): RedirectResponse
    {
        $this->orders->cancel($order);

        return $this->back($order, 'cancelled');
    }

    /**
     * BOM যা বলে বনাম যা দেওয়া হয়েছে — প্রতিটা কাঁচামালে।
     *
     * @return list<array{product: mixed, need: string, issued: string, left: string, substitute: ?Product, ratio: string, sub_issued: string}>
     */
    private function needRows(ProductionOrder $order): array
    {
        return $this->orders->materialRows($order);
    }

    private function back(ProductionOrder $order, string $step): RedirectResponse
    {
        return redirect()->route('production.order.show', $order)->with('saved', __('production::message.step_'.$step, ['no' => $order->document_no]));
    }
}
