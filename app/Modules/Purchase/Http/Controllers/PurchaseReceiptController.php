<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\Concerns\FiltersByDate;
use App\Core\Concerns\GrandTotals;
use App\Core\Concerns\SortsLists;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\DocumentStatus;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchase\Http\Requests\PurchaseReceiptRequest;
use App\Modules\Supplier\Services\LabourCost;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Purchase\Models\PurchaseReceipt;
use App\Modules\Purchase\Services\PurchaseLots;
use App\Modules\Purchase\Services\PurchaseReceiptService;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * মাল বুঝে নেওয়ার পর্দা।
 */
class PurchaseReceiptController extends Controller implements HasMiddleware
{
    use AuthorizesResource;
    use FiltersByDate;
    use GrandTotals;
    use SortsLists;

    public function __construct(
        private readonly PurchaseReceiptService $receipts,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            ...static::resourcePermissions(PurchaseReceipt::class, 'receipt'),
            new Middleware('can:purchase.receipt.create', only: ['confirm', 'unloading']),
            new Middleware('can:purchase.bill.create', only: ['bill']),
            new Middleware('can:purchase.receipt.cancel', only: ['cancel']),
        ];
    }

    public function index(Request $request): View
    {
        $query = PurchaseReceipt::query()
            ->search($request->query('q'))
            ->with(['supplier', 'warehouse'])
            ->when(! $request->boolean('cancelled'),
                fn ($q) => $q->where('status', '<>', DocumentStatus::CANCELLED))
            ->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'core.status.']], branch: 'branch_id', of: ['supplier_id', 'warehouse_id'], by: 'created_by', money: 'total'));

        $dates = $this->applyDateRange($query, $request);

        $sort = $this->applySort($query, $request, [
            'recent' => fn ($q) => $q->orderByDesc('trx_date')->orderByDesc('id'),
            'oldest' => fn ($q) => $q->orderBy('trx_date')->orderBy('id'),
            'largest' => fn ($q) => $q->orderByDesc('total'),
            'supplier' => fn ($q) => $q->orderBy('supplier_id')->orderByDesc('trx_date'),
        ]);

        return view('purchase::receipt.index', [
            'menu' => $this->menu->forUser($request->user()),
            'grand' => $this->grandTotals($query, ['total' => 't.total']),
            'receipts' => $query->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'q' => $request->query('q'),
            'dates' => $dates,
            'sort' => $sort,
            'sortOptions' => $this->sortLabels(),
            'showCancelled' => $request->boolean('cancelled'),
        ]);
    }

    public function create(Request $request): View
    {
        /*
         * আদেশ ধরে খোলা হলে লাইনগুলো আগে থেকে ভরা থাকে — যা বাকি ঠিক
         * ততটুকু নিয়ে।
         *
         * গুদামের লোক ট্রাকের পাশে দাঁড়িয়ে এটা লেখেন। প্রতিটা লাইন হাতে
         * খুঁজে বের করতে বললে সময় লাগত, আর তাড়াহুড়োয় ভুল পণ্য বাছা হত।
         */
        $order = $this->chosenOrder($request);

        return view('purchase::receipt.form', [
            'menu' => $this->menu->forUser($request->user()),
            /*
             * ⛔ তারিখটা আজকের দিয়ে ভরা হয় না — ২১ সেপ্টেম্বর ২০২৬।
             *
             * ⭐ মালিকের নির্দেশ: *"Received on, Billing date egulo faka
             * thakbe, hate fill korar por create hobe"*।
             *
             * ⚠️ কাগজটা আজকের নাও হতে পারে: সরবরাহকারীর বিল তিন দিন
             * আগের, মাল পরশু এসেছে। ⓘ ঘরটা আগে থেকে ভরা থাকলে মানুষ
             * সেটা **পড়েন না** — চোখ পরের ঘরে চলে যায়, আর আজকের
             * তারিখেই কাগজটা বসে যায়।
             *
             * ⛔ ফল নীরব: খাতায় ভুল দিনে ভুক্তি, মাসের হিসাব মেলে না,
             * আর কেউ বলতে পারে না কেন।
             *
             * ⓘ ঘরটা `required` থেকে যায়, তাই খালি রেখে সংরক্ষণ করা
             * যায় না — খালি ঘর জোর করে প্রশ্নটা করায়।
             */
            'receipt' => new PurchaseReceipt,
            'order' => $order,
            'orders' => PurchaseOrder::query()->open()->with('supplier')
                ->orderByDesc('trx_date')->limit(200)->get(),
            ...$this->formData(),
        ]);
    }

    public function store(PurchaseReceiptRequest $request): RedirectResponse
    {
        $receipt = $this->receipts->create($request->documentData(), $request->lineData());

        return redirect()
            ->route('purchase.receipt.show', $receipt)
            ->with('saved', __('purchase::message.receipt_created'));
    }

    public function show(Request $request, PurchaseReceipt $receipt): View
    {
        $receipt->load(['lines.product.unit', 'supplier', 'warehouse', 'order', 'creator']);

        return view('purchase::receipt.show', [
            'menu' => $this->menu->forUser($request->user()),
            'receipt' => $receipt,

            // ⓘ এই মাল গ্রহণের বিল(গুলো) — বিল এখন আপনা থেকে হয়, তাই পাতাটা বলে কোনটা
            'bills' => PurchaseBill::query()
                ->where('status', '<>', DocumentStatus::CANCELLED)
                ->whereHas('lines', fn ($q) => $q->whereIn('purchase_receipt_line_id', $receipt->lines->pluck('id')))
                ->orderBy('id')
                ->get(['id', 'document_no', 'status']),

            // ⓘ কিছু অংশের বিল বাকি থাকলে তবেই "বিল তৈরি করুন"
            'unbilled' => $receipt->status === DocumentStatus::CONFIRMED
                && $receipt->lines->contains(fn ($line) => bccomp($line->unbilledQty(), '0', 4) > 0),
        ]);
    }

    public function edit(Request $request, PurchaseReceipt $receipt): View
    {
        $receipt->load(['lines.product', 'order.lines']);

        return view('purchase::receipt.form', [
            'menu' => $this->menu->forUser($request->user()),
            'receipt' => $receipt,
            'order' => $receipt->order,
            'orders' => PurchaseOrder::query()->open()->with('supplier')
                ->orderByDesc('trx_date')->limit(200)->get(),
            ...$this->formData($receipt->supplier_id),
        ]);
    }

    public function update(PurchaseReceiptRequest $request, PurchaseReceipt $receipt): RedirectResponse
    {
        $this->receipts->update($receipt, $request->documentData(), $request->lineData());

        return redirect()
            ->route('purchase.receipt.show', $receipt)
            ->with('saved', __('purchase::message.receipt_updated'));
    }

    /**
     * মাল বুঝে নেওয়া নিশ্চিত — আর সাথে সাথে বিল (মালিকের নির্দেশ, ১৯ সেপ্টেম্বর ২০২৬)।
     *
     * ⓘ বার্তাটা বলে বিলের কী হলো: নিশ্চিত, সইয়ের অপেক্ষায়, নাকি হয়নি
     * আর কেন। ⚠️ বিল না হলে মাল গ্রহণ ফেরে না — পাতায় "বিল তৈরি করুন"
     * বোতাম থাকে ([[bill()]])।
     */
    public function confirm(PurchaseReceipt $receipt): RedirectResponse
    {
        $result = $this->receipts->confirmAndBill($receipt);

        return $this->backWithBill($result['receipt'], $result, __('purchase::message.receipt_confirmed'));
    }

    /**
     * ⭐ আনলোডিং — খসড়া মাল গ্রহণের পাতার কার্ড থেকে (মালিক, ১৮ নভেম্বর ২০২৬: "ওকে"; [[PurchaseReceiptService::setUnloading()]])।
     * ⓘ বাছাই, অঙ্ক, আর সারি ধরে হাতের কার্টনপ্রতি দর (`unload_rates[সারির id]`, খালি = সমান ভাগ)।
     */
    public function unloading(Request $request, PurchaseReceipt $receipt): RedirectResponse
    {
        $data = $request->validate([
            ...LabourCost::rules('unload_', LabourCost::UNLOADING),
            'unload_rates' => ['nullable', 'array', 'max:500'],
            'unload_rates.*' => ['nullable', 'numeric', 'min:0', 'max:99999'],
        ]);

        $this->receipts->setUnloading(
            $receipt,
            array_intersect_key($data, array_flip(LabourCost::fields('unload_'))) + ['unload_mode' => null],
            (array) ($data['unload_rates'] ?? []),
        );

        return redirect()
            ->route('purchase.receipt.show', $receipt)
            ->with('saved', __('supplier::labour.saved'));
    }

    /**
     * নিশ্চিত মাল গ্রহণের বাকি অংশের বিল — পুরনো মাল গ্রহণ, বা যেটার বিল আটকে গিয়েছিল।
     */
    public function bill(PurchaseReceipt $receipt): RedirectResponse
    {
        return $this->backWithBill($receipt, $this->receipts->billFor($receipt), null);
    }

    /**
     * @param  array{bill: ?PurchaseBill, held: bool, problem: ?string}  $result
     */
    private function backWithBill(PurchaseReceipt $receipt, array $result, ?string $lead): RedirectResponse
    {
        $bill = $result['bill'];

        $said = match (true) {
            $bill !== null && $result['held'] => __('purchase::message.auto_bill_held', ['no' => $bill->document_no]),
            $bill !== null && $result['problem'] === null => __('purchase::message.auto_bill_made', ['no' => $bill->document_no]),
            $bill !== null => __('purchase::message.auto_bill_draft', ['no' => $bill->document_no, 'why' => $result['problem']]),
            $result['problem'] !== null => __('purchase::message.auto_bill_failed', ['why' => $result['problem']]),
            default => __('purchase::message.auto_bill_nothing_left'),
        };

        return redirect()
            ->route('purchase.receipt.show', $receipt)
            ->with('saved', trim(($lead ?? '').' '.$said));
    }

    public function cancel(Request $request, PurchaseReceipt $receipt): RedirectResponse
    {
        $reason = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ])['reason'];

        $this->receipts->cancel($receipt, $reason);

        return redirect()
            ->route('purchase.receipt.show', $receipt)
            ->with('saved', __('purchase::message.receipt_cancelled'));
    }

    private function chosenOrder(Request $request): ?PurchaseOrder
    {
        $id = $request->integer('purchase_order_id');

        if ($id <= 0) {
            return null;
        }

        return PurchaseOrder::query()->open()->with(['lines.product.unit', 'supplier'])->find($id);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?int $keepSupplierId = null): array
    {
        return [
            'suppliers' => Supplier::query()->inViewedBranch()->active()->forPurchasing($keepSupplierId)->orderBy('name_en')->get(),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            'products' => Product::query()->soldInViewedBranch()->active()->with('unit')->orderBy('name_en')->get(),

            // ⭐ খালি লট-ঘরের প্রস্তাব — খরচ হয় না, সংরক্ষণে কাগজের তারিখে বসে ([[PurchaseLots]], মালিক, ৫ অক্টোবর ২০২৬)
            'lotHint' => app(PurchaseLots::class)->upcoming(Carbon::today()),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sortLabels(): array
    {
        return [
            'recent' => __('purchase::sort.recent'),
            'oldest' => __('purchase::sort.oldest'),
            'largest' => __('purchase::sort.largest'),
            'supplier' => __('purchase::sort.supplier'),
        ];
    }
}
