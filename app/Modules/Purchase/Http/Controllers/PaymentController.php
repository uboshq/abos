<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\Concerns\FiltersByDate;
use App\Core\Concerns\GrandTotals;
use App\Core\Concerns\SortsLists;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\PartyRegistry;
use App\Core\Services\SettingsService;
use App\Core\Services\SlipIsNotUsedTwice;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\MasterData\Models\TransferMode;
use App\Modules\Purchase\Http\Requests\PaymentRequest;
use App\Modules\Purchase\Models\Payment;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Services\PaymentService;
use App\Modules\Purchase\Services\PaymentWithholding;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Models\SupplierBankDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * পরিশোধ — পর্দা।
 */
class PaymentController extends Controller implements HasMiddleware
{
    use AuthorizesResource;
    use FiltersByDate;
    use GrandTotals;
    use SortsLists;

    public function __construct(
        private readonly PaymentService $service,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            ...static::resourcePermissions(Payment::class, 'payment'),
            new Middleware('can:purchase.payment.create', only: ['confirm']),
            // ⓘ প্রিভিউ ফর্মেরই অংশ — যিনি পরিশোধ লিখতে পারেন, কেবল তিনিই
            new Middleware('can:purchase.payment.create', only: ['simulate', 'slipCheck']),
            new Middleware('can:purchase.payment.cancel', only: ['cancel']),
        ];
    }

    public function index(Request $request): View
    {
        $query = Payment::query()
            ->search($request->query('q'))
            // ⭐ এক প্রস্তাবের পরিশোধগুলো (?proposal=PP-…) — ধাপ খ ১১, ৭ অক্টোবর ২০২৬
            ->when(filled($request->query('proposal')), fn ($q) => $q->where('proposal_no', PhoneInput::text($request, 'proposal')))
            ->with(['supplier', 'account'])
            // বাতিলগুলো লুকানো, মোছা নয় (নিয়ম ৫)
            ->when(! $request->boolean('cancelled'),
                fn ($q) => $q->where('status', '<>', DocumentStatus::CANCELLED))
            ->tap(Standard::on(picks: ['status' => [__('core.list_filter.status'), 'status', 'core.status.']], branch: 'branch_id', of: ['supplier_id'], by: 'created_by', money: 'amount'));

        $dates = $this->applyDateRange($query, $request);

        $sort = $this->applySort($query, $request, [
            'recent' => fn ($q) => $q->orderByDesc('trx_date')->orderByDesc('id'),
            'oldest' => fn ($q) => $q->orderBy('trx_date')->orderBy('id'),
            'largest' => fn ($q) => $q->orderByDesc('amount'),
            'supplier' => fn ($q) => $q->orderBy('supplier_id')->orderByDesc('trx_date'),
        ]);

        /*
         * তালিকার যোগফল — **গোটা ছাঁকনির**, এই পাতার নয়।
         *
         * ⓘ `clone` লাগে কারণ `paginate()` কোয়েরিটা খেয়ে ফেলে; আর
         * `reorder()` লাগে কারণ যোগফলে ক্রমের কোনো মানে নেই।
         *
         * ⚠️ দেখানো হবে কি না সেটা রূপ ঠিক করে ([[Ui::listFoot]]) —
         * কন্ট্রোলার জানে না কে কোন রূপে বসে আছেন, জানার দরকারও নেই।
         */
        $totalled = (clone $query)->reorder();

        return view('purchase::payment.index', [
            'menu' => $this->menu->forUser($request->user()),
            'grand' => $this->grandTotals($query, ['amount' => 't.amount']),
            'payments' => $query->paginate(PerPage::of())->withQueryString(),
            'totals' => [
                'rows' => (clone $totalled)->count(),
                'money' => (clone $totalled)->sum('amount'),
            ],
            'q' => $request->query('q'),
            'dates' => $dates,
            'sort' => $sort,
            'sortOptions' => $this->sortLabels(),
            'showCancelled' => $request->boolean('cancelled'),
        ]);
    }

    public function create(Request $request): View
    {
        return view('purchase::payment.form', [
            'menu' => $this->menu->forUser($request->user()),
            'payment' => new Payment(['trx_date' => now()->toDateString()]),
            'bill' => $this->chosenBill($request),
            ...$this->formData(),
        ]);
    }

    public function store(PaymentRequest $request): RedirectResponse
    {
        $document = $this->service->create($request->documentData(), $request->lineData());

        return $this->afterSave($request, $document, __('purchase::message.payment_created'));
    }

    /**
     * ⭐ পোস্টের আগে খাতায় যা যাবে — Dr/Cr, খাত আর শাখা (নকশা #১০, SAP-এর "Simulate")। ⓘ কিছুই লেখা হয় না: ফর্মের মান থেকে
     * একটা না-রাখা পরিশোধ বানিয়ে পোস্টের একই [[PaymentService::linesFor()]] ডাকা হয় — তাই প্রিভিউ আর খাতা কখনো আলাদা নয়।
     */
    /**
     * ⭐ স্লিপ/TrxID-এর তাৎক্ষণিক উত্তর — জমার একই নিয়মে ([[SlipIsNotUsedTwice::isUsed()]]: এই সরবরাহকারী, বাতিল বাদে, সম্পাদনায়
     * নিজেকে বাদ)। ⓘ কিছু লেখে না, আর হেডারে বাছা শাখার বাইরের সরবরাহকারী ৪০৪ — প্রিভিউর মতোই।
     */
    public function slipCheck(Request $request): JsonResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer'],
            'instrument_no' => ['nullable', 'string', 'max:64'],
            'payment' => ['nullable', 'integer'],
            // ⭐ খাত — জমার একই প্রশ্ন, খাত ধরে (নিরীক্ষা ৮, ২৪ অক্টোবর ২০২৬); না এলে আগের মতো পক্ষ ধরে। ⓘ খোঁজা নিজের কোম্পানির
            // সারিতেই ([[SlipIsNotUsedTwice]]), তাই অন্য কোম্পানির খাতের id পাঠিয়ে কিছু জানা যায় না
            'account_id' => ['nullable', 'integer'],
        ]);

        $supplier = Supplier::query()->inViewedBranch()->find((int) $data['supplier_id']);
        abort_if($supplier === null, 404);

        $no = trim((string) ($data['instrument_no'] ?? ''));

        if ($no === '') {
            return response()->json(['state' => 'empty', 'message' => '']);
        }

        $used = app(SlipIsNotUsedTwice::class)->isUsed(
            'pur_payments', $no, (int) $supplier->id, 'supplier_id', isset($data['payment']) ? (int) $data['payment'] : null,
            isset($data['account_id']) ? (int) $data['account_id'] : null,
        );

        return response()->json([
            'state' => $used ? 'used' : 'free',
            'message' => $used ? __('purchase::validation.slip_used_twice', ['no' => $no]) : __('money.screen.slip_free'),
        ]);
    }

    public function simulate(PaymentRequest $request): JsonResponse
    {
        $data = $request->documentData();
        $paper = new Payment([
            ...$data,
            'document_no' => '—',
            'charge_amount' => blank($data['charge_amount'] ?? null) ? '0' : $data['charge_amount'],
        ]);
        // ⛔ হেডারে বাছা শাখার বাইরের সরবরাহকারী নয় — শাখায় সীমিত মানুষ অন্য শাখার দেনা, কাটা বা ব্যাংক প্রিভিউ দিয়েও দেখেন না (fe, ২২ অক্টোবর ২০২৬)
        $supplier = Supplier::query()->inViewedBranch()->find((int) $data['supplier_id']);
        abort_if($supplier === null, 404);
        // ⭐ কাটা — পোস্টের একই হিসাবে ([[PaymentWithholding::forLines()]]); প্রিভিউ আর খাতা কখনো আলাদা নয়
        $cut = PaymentWithholding::forLines($supplier, $request->lineData());
        $paper->forceFill(['ait_amount' => $cut['ait'], 'vds_amount' => $cut['vds']]);
        $branchId = $supplier === null ? null : (app(PartyRegistry::class)
            ->branchesOf([['supplier', (int) $supplier->id]])['supplier:'.$supplier->id] ?? null);
        $branch = Branch::query()->find($branchId ?? CompanyContext::branchId());

        $rows = [];
        $debit = '0';
        $credit = '0';
        foreach ($this->service->linesFor($paper) as $line) {
            $account = Account::query()->find((int) $line['account_id']);
            $d = (string) ($line['debit'] ?? '0');
            $c = (string) ($line['credit'] ?? '0');
            $rows[] = [
                // ⭐ দেনার সারিতে সরবরাহকারীর নাম — নকশার "২১১০ দেনা · জাবেদ অ্যাগ্রো" (মিল-তালিকার ফাঁক ৮)
                'account' => ($account === null ? '—' : $account->code.' '.$account->name())
                    .(($line['party_type'] ?? null) === 'supplier' && $supplier !== null ? ' · '.$supplier->name() : ''),
                'party' => ($line['party_type'] ?? null) === 'supplier' ? $supplier?->name() : null,
                'branch' => $branch?->name(),
                'debit' => bccomp($d, '0', 4) > 0 ? Money::format($d) : '',
                'credit' => bccomp($c, '0', 4) > 0 ? Money::format($c) : '',
            ];
            $debit = bcadd($debit, $d, 4);
            $credit = bcadd($credit, $c, 4);
        }

        return response()->json([
            'rows' => $rows,
            'debit' => Money::format($debit),
            'credit' => Money::format($credit),
            'balanced' => bccomp($debit, $credit, 4) === 0,
            'ait' => Money::format($cut['ait']),
            'vds' => Money::format($cut['vds']),
            'net' => Money::format(bcsub(bcsub(bcadd((string) ($data['amount'] ?? '0'), '0', 4), $cut['ait'], 4), $cut['vds'], 4)),
        ]);
    }

    /**
     * ⭐ নিচের বোতাম-সারি (নকশা): "খসড়া রাখুন" কেবল রাখে; "পোস্ট" (বা "সইয়ে পাঠান") রেখে সাথে সাথে পোস্টের চেষ্টা করে।
     * ⓘ সই লাগলে ([[HeldForApproval]]) কাগজ সইয়ের পথে যায় — ভুল নয়, তাই দেখানোর পাতায় "সইয়ে পাঠানো হল"। অন্য বাধায় খসড়া
     * থাকে আর সম্পাদনায় ফেরে, কারণসহ — লেখা হারায় না।
     */
    private function afterSave(Request $request, Payment $payment, string $saved): RedirectResponse
    {
        if ($request->input('intent') !== 'post') {
            return redirect()->route('purchase.payment.show', $payment)->with('saved', $saved);
        }

        try {
            $this->service->confirm($payment->fresh());
        } catch (HeldForApproval) {
            return redirect()->route('purchase.payment.show', $payment)->with('saved', __('purchase::message.payment_sent_to_sign'));
        } catch (ValidationException $e) {
            return redirect()->route('purchase.payment.edit', $payment)->withErrors($e->errors())->withInput()
                ->with('saved', $saved);
        }

        return redirect()->route('purchase.payment.show', $payment)->with('saved', __('purchase::message.payment_confirmed'));
    }

    public function show(Request $request, Payment $payment): View
    {
        $payment->load(['lines.bill', 'supplier', 'account', 'creator']);

        return view('purchase::payment.show', [
            'menu' => $this->menu->forUser($request->user()),
            'payment' => $payment,
        ]);
    }

    public function edit(Request $request, Payment $payment): View
    {
        $payment->load(['lines.bill']);

        return view('purchase::payment.form', [
            'menu' => $this->menu->forUser($request->user()),
            'payment' => $payment,
            'bill' => null,
            ...$this->formData(),
        ]);
    }

    public function update(PaymentRequest $request, Payment $payment): RedirectResponse
    {
        $this->service->update($payment, $request->documentData(), $request->lineData());

        return $this->afterSave($request, $payment, __('purchase::message.payment_updated'));
    }

    public function confirm(Payment $payment): RedirectResponse
    {
        $this->service->confirm($payment);

        return redirect()
            ->route('purchase.payment.show', $payment)
            ->with('saved', __('purchase::message.payment_confirmed'));
    }

    public function cancel(Request $request, Payment $payment): RedirectResponse
    {
        $reason = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ])['reason'];

        $this->service->cancel($payment, $reason);

        return redirect()
            ->route('purchase.payment.show', $payment)
            ->with('saved', __('purchase::message.payment_cancelled'));
    }

    /** বিল ধরে খোলা হলে ওই বিলের বকেয়াটাই আগে থেকে বসে। */
    private function chosenBill(Request $request): ?PurchaseBill
    {
        $id = $request->integer('purchase_bill_id');

        if ($id <= 0) {
            return null;
        }

        return PurchaseBill::query()
            ->where('status', DocumentStatus::CONFIRMED)
            ->with('supplier')
            ->find($id);
    }

    /**
     * টাকার খাত — নগদ, ব্যাংক, মোবাইল; অন্য শাখার টিল বাদ ([[Account::scopeNotAnotherBranchsTill()]], ৩০ সেপ্টেম্বর ২০২৬)।
     * ⓘ পরিশোধের প্রস্তাবও এটাই নেয় ([[PaymentScheduleController::propose()]]) — এক তালিকা, এক জায়গায়।
     * ⚠️ ভেতরের OR বাইরে না ছড়াতে পুরনো প্রশ্নটা উপ-প্রশ্ন।
     */
    public static function moneyAccounts(): Collection
    {
        $moneyCodes = StandardChart::MONEY_PARENTS;

        return Account::query()->notAnotherBranchsTill()->whereIn('id', Account::query()->postable()
            ->whereIn('code', $moneyCodes)
            ->orWhereIn('parent_id', Account::query()->whereIn('code', $moneyCodes)->select('id'))
            ->select('id'))
            ->orderBy('code')->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        $moneyCodes = StandardChart::MONEY_PARENTS;
        $accounts = self::moneyAccounts();
        $suppliers = Supplier::query()->inViewedBranch()->activeOrOwing()->forPurchasing()->orderBy('name_en')->get();

        return [
            // ⓘ যাঁদের ব্যাংক তথ্য (সই-পাওয়া বা অপেক্ষার) আছে — এক প্রশ্নে; পর্দা কেবল এঁদের বাক্স আঁকে (নকশা #৬)
            'bankSuppliers' => $suppliers->whereIn('id', SupplierBankDetail::query()
                ->whereIn('supplier_id', $suppliers->pluck('id'))->distinct()->pluck('supplier_id')->all())->values(),
            /*
             * ⭐ নকশার ডানের "নিয়ন্ত্রণ" আর নিচের মূল বোতাম — কোম্পানিতে টাকা দেওয়ায় সই চালু থাকলে "সইয়ে পাঠান", নইলে "পোস্ট"
             * (নকশা #১১)। ⓘ পোস্টের মুহূর্তে আসল বিচার [[DocumentApproval::assertClear()]]-এর; এটা কেবল বোতামের নাম।
             */
            'signatures' => app(ApprovalEngine::class)->requires('purchase', 'payment', null, class_basename(Payment::class)),
            // ⭐ মাথায় "সই দেবেন: … (ধাপ 1/N)" — একই ছক, একই শর্ত (মিল-তালিকা #৪; [[ApprovalEngine::firstSigner()]])
            'firstSigner' => app(ApprovalEngine::class)->firstSigner('purchase', 'payment', null, class_basename(Payment::class)),
            'threeHands' => (bool) app(SettingsService::class)->get('purchase.payment_three_hands', true),
            'modes' => TransferMode::query()->orderBy('code')->get()
                ->mapWithKeys(fn ($m) => [$m->id => $m->name_en ?: $m->code])->all(),

            /*
             * ⭐ খাতে টাকা আছে কি না (নকশা #২৪) — প্রতিটা টাকার খাতের ধরন আর এখনকার জের, পাতা খোলার মুহূর্তের। ⓘ পোস্টের আসল
             * পাহারা নগদ আর MFS-এ ([[PaymentService::assertMoneyIsThere()]]); ব্যাংকে কম থাকলে কেবল সতর্কতা।
             */
            'balances' => $accounts->mapWithKeys(fn (Account $a) => [$a->id => [
                'kind' => $a->money_kind,
                'balance' => bcadd($a->balanceInView(), '0', 2),
            ]])->all(),
            // ⭐ কেবল পণ্যের সরবরাহকারী — পরিশোধ ক্রয় বিল মেটায়; সেবাদাতা নয় (মালিক, ২ অক্টোবর ২০২৬)
            // ⭐ জের-থাকা নিষ্ক্রিয় সরবরাহকারীও — বন্ধ সরবরাহকারীর বাকি দেনা মেটানোর পথ ([[PickableWhileOwing]], ১৩ অক্টোবর ২০২৬)
            'suppliers' => $suppliers,
            // ⭐ অন্য শাখার টিলের খাত বাদ (৩০ সেপ্টেম্বর ২০২৬) — [[Account::scopeNotAnotherBranchsTill()]]
            // ⚠️ ভেতরের OR বাইরে না ছড়াতে পুরনো প্রশ্নটা উপ-প্রশ্ন হয়ে গেছে
            'accounts' => $accounts,

            /*
             * যে বিলগুলোয় এখনো টাকা বাকি।
             *
             * পুরো শোধ হয়ে যাওয়া বিল তালিকায় রাখলে ব্যবহারকারীকে
             * প্রতিবার খুঁজে বের করতে হত কোনটায় এখনো বাকি — আর ভুল
             * করে শোধ হওয়া বিলে আবার টাকা বসানোর সুযোগ থাকত।
             */
            'openBills' => PurchaseBill::query()
                ->where('status', DocumentStatus::CONFIRMED)
                ->with('supplier')
                /*
                 * withPaid — নিচের ছাঁকনি ও পর্দার লেখা, দুইটাই এই অঙ্কটা
                 * চায়। এটা ছাড়া ২০০টা বিলের জন্য ছাঁকতে ২০০ আর দেখাতে
                 * আরও ২০০ কোয়েরি হত; মাপা পাতায় দেখা গেছে আটবার।
                 */
                ->withPaid()
                /*
                 * ⭐ বাকি থাকা বিল ডাটাবেজেই ছাঁকা, তারপর সীমা — ক্রয় ⚠️১৩ (৬ অক্টোবর ২০২৬; [[PurchaseBill::scopeStillOwed()]])।
                 * ⛔ আগে সাম্প্রতিক ২০০টা এনে PHP-তে ছাঁকা হত, তাই পুরনো বাকি বিল কোনোদিন আসত না। ⓘ পুরনোটা আগে — আগে
                 * পুরনো বাকি শোধ।
                 */
                ->stillOwed()
                // ⭐ শেষ দিনের ক্রমে — আগে যেটার দিন পেরোয়, টাকা আগে সেটায় (নকশা #৩: "শেষ দিনের ক্রমে"); দিন না থাকলে শেষে, তারিখ ধরে
                ->orderByRaw('due_on IS NULL')
                ->orderBy('due_on')
                ->orderBy('trx_date')
                ->orderBy('id')
                ->limit(500)
                ->get(),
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
