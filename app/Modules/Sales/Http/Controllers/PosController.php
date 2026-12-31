<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Contracts\CounterGiftCards;
use App\Core\Contracts\KnowsAUsersEmployee;
use App\Core\Contracts\PieceSources;
use App\Core\Contracts\RecipeBook;
use App\Core\Contracts\SalesOffers;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Attachment\AttachmentEngine;
use App\Core\Engines\Print\PaperSize;
use App\Core\ListFilter\Standard;
use App\Core\Services\AllBranchesView;
use App\Core\Services\FormIsNotSubmittedTwice;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\BanglaQr;
use App\Core\Support\CompanyContext;
use App\Core\Support\CounterMode;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Core\Support\PhoneInput;
use App\Core\Support\QrCode;
use App\Core\Support\ViewedBranch;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\ApprovalFlow;
use App\Models\AuditTrail;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\PackBarcode;
use App\Modules\Inventory\Services\ProductVariants;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\Sales\Models\CardTerminal;
use App\Modules\Sales\Models\Doctor;
use App\Modules\Sales\Models\InvoiceBilledFor;
use App\Modules\Sales\Models\InvoiceExtra;
use App\Modules\Sales\Models\InvoiceRx;
use App\Modules\Sales\Models\RefillReminder;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Services\CounterApproval;
use App\Modules\Sales\Services\CounterCode;
use App\Modules\Sales\Services\CounterFeatures;
use App\Modules\Sales\Services\CounterOffers;
use App\Modules\Sales\Services\CounterOverride;
use App\Modules\Sales\Services\CounterRefunds;
use App\Modules\Sales\Services\CounterRx;
use App\Modules\Sales\Services\HeldCounterSaleFinisher;
use App\Modules\Sales\Services\PointsOtp;
use App\Modules\Sales\Services\PosService;
use App\Modules\Sales\Services\SalesPrice;
use App\Modules\Sales\Services\ScaleBarcode;
use App\Modules\Sales\Services\SellerOtp;
use App\Modules\Sales\Services\ShiftMovements;
use App\Modules\Sales\Services\ShiftService;
use App\Modules\Sales\Services\TradeInService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * কাউন্টারের পর্দা।
 *
 * ── কেন পণ্যগুলো আগেই পাঠানো হয় ──────────────────────────────────────
 * পুরো পণ্যতালিকা পাতার সাথেই যায়, আর খোঁজা হয় ব্রাউজারেই। প্রতিটা
 * অক্ষরে সার্ভারে গেলে কাউন্টারে দেরি হত — আর ডিপোর ইন্টারনেট গেলে
 * বিক্রিই বন্ধ হয়ে যেত (docs/Decision — নেটওয়ার্ক গেলে কী)।
 *
 * তালিকা বড় হলে (কয়েক হাজার পণ্য) এটা আর চলবে না; তখন সার্ভারে খোঁজা
 * ফিরবে। সেই দিনের জন্য অনুমানটা এখানে লেখা রইল, যাতে সীমাটা কেউ
 * আবিষ্কার না করে বরং জানতে পারে।
 */
class PosController extends Controller implements HasMiddleware
{
    /** এর বেশি পণ্য হলে পাতার সাথে পাঠানো বন্ধ, সার্ভারে খোঁজা শুরু। */
    private const INLINE_CATALOGUE_LIMIT = 2000;

    /**
     * ⭐ কাউন্টারে সারি বাতিলের কারণ — নমুনার "বাতিল · কারণ" (মালিকের ok করা নমুনা, ৮ ডিসেম্বর ২০২৬)।
     * ⓘ চুরি ঠেকানোর আন্তর্জাতিক চল: বিল থেকে মোছা প্রতিটা সারি কারণসহ খাতায় — কে, কখন, কী, কত।
     */
    public const FAVOURITES = 24;

    public const VOID_REASONS = ['customer_declined', 'wrong_item', 'price_query', 'other'];

    public function __construct(
        private readonly PosService $pos,
        private readonly SettingsService $settings,
        private readonly MenuBuilder $menu,
        private readonly CounterApproval $approvals,
        private readonly RecipeBook $recipes,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales.pos'),
            // ⛔ ফেরত বিক্রির চাবি নয় — কাউন্টারেও ফেরতের নিজের চাবি লাগে (গভীর অডিট, ২৯ সেপ্টেম্বর ২০২৬)
            new Middleware('can:sales.return.create', only: ['takeBack']),
        ];
    }

    /**
     * ⛔ পাতা ভাগ নেই, ইচ্ছাকৃত — এটা কাউন্টার, তালিকার পর্দা নয়।
     *
     * এখানে যা যায় তার কোনোটাই "দেখার তালিকা" নয়: পণ্য, গ্রাহক, গুদাম
     * আর টাকার উপায় — সবগুলোই **বাছার ঘর**, আর কার্টটা একটাই ফর্ম।
     * পাতা ভাগ করলে ক্যাশিয়ার অর্ধেক বিল ভরে পরের পাতায় গেলে কার্ট
     * হারাত, আর তার সামনে লাইনে মানুষ দাঁড়িয়ে থাকত।
     *
     * ⓘ ক্যাটালগের সীমা আগে থেকেই আছে, আর সেটা পাতা ভাগ নয়:
     * `INLINE_CATALOGUE_LIMIT` — পর্দায় যতটা ধরে ততটাই আসে, বাকিটা
     * খোঁজার ঘর দিয়ে। বড় ক্যাটালগের ঠিক উত্তরটা ওটাই, কারণ কাউন্টারে
     * কেউ পণ্য খুঁজতে পাতা ওল্টান না, বারকোড মারেন বা নাম লেখেন।
     *
     * কারণটা `EveryListScreenPaginatesTest`-এর ছাড়ের তালিকাতেও আছে।
     */
    public function index(Request $request): View|RedirectResponse
    {
        $warehouse = $this->warehouse($request);

        /*
         * ⭐ কাউন্টার মোডে নমুনার বিক্রির পর্দা (মালিকের ok, ৮ ডিসেম্বর ২০২৬; নমুনা-২ পর্দা ২)।
         * ⛔ শিফট খোলা না থাকলে বিক্রি নয় — আগে কাউন্টার খোলা ([[CounterOpenController]]), কারণ ড্রয়ারের দায় কারও নামে থাকতেই হবে।
         * ⓘ অফিসের সাধারণ পর্দা (কাউন্টার মোড ছাড়া) আগের মতোই।
         */
        /*
         * ⭐ POS মানেই নতুন কাউন্টার, সব সংস্করণে — অফিসের পুরনো সাদা পর্দা আর কোথাও খোলে না
         *   (মালিক, ১৫ ডিসেম্বর ২০২৬ Managio-তে: "Puraton counter dila keno?"; ২৪ ডিসেম্বর ২০২৬ আদিতেও: "রিটেইল ম্যানেজমেন্ট আলাদা
         *   মডিউল, সেলস আলাদা, ব্যাকএন্ডে ইঞ্জিন একটা")। `?counter=1` ছাড়া এলে সেখানেই ফেরত।
         */
        if (! CounterMode::wanted()) {
            return redirect()->route('sales.pos.index', ['counter' => 1] + $request->query());
        }

        $shift = app(ShiftService::class)->openFor((int) $request->user()->id);

        if ($shift === null) {
            return redirect()->route('sales.pos.open', ['counter' => 1]);
        }

        return view('sales::pos.counter', [
            'shift' => $shift,

            /*
             * ⭐ "সব শাখা" দেখা অবস্থায় কাউন্টার খুললে — লেখা সেখানে থামে ([[RefusesWritesInAllBranchesView]], ইচ্ছাকৃত), তাই বিক্রি,
             *   X, জমা কিছুই হত না আর ক্যাশিয়ার কেবল "X আনা গেল না" দেখতেন (POS gate, demo ১০ ডিসেম্বর ২০২৬: X-এ ৪০৯)।
             *   এখন মাথায় এক লাইন আর শিফটের শাখায় যাওয়ার বোতাম — হেডারের শাখা বাছার একই দরজা (branch.switch)।
             * ⛔ চুপচাপ শাখা বদলানো নয়, পাহারায় ছাড়ও নয় (সমন্বয়ক, ১০ ডিসেম্বর ২০২৬)।
             */
            'allBranchesShift' => $shift->branch_id !== null && app(AllBranchesView::class)->on($request->user())
                ? Branch::query()->find((int) $shift->branch_id)
                : null,

            /*
             * ⭐ Ctrl+T টাকা তোলা — কোন নগদ খাতে (সেফ/মূল ক্যাশ; এই ড্রয়ারটা নিজে নয়), আর কে সাক্ষী (আমি ছাড়া কোম্পানির যে কেউ, তাঁর পিনে)।
             * ⓘ নিয়ম [[ShiftMovements::pickup()]]-এ — এখানে কেবল বাছার তালিকা।
             */
            'pickupTo' => app(ShiftMovements::class)->accountsFor($shift, Account::CASH),
            /*
             * ⭐ Alt+B ব্যাংকে জমা — কোন ব্যাংক খাতে ([[ShiftMovements::bankDeposit()]]); টাকা তোলার তালিকার একই শাখার নিয়ম
             *   (মালিকের ok ১০ ডিসেম্বর ২০২৬, টাকা তোলার ধাঁচ) — তালিকা এক জায়গায়: [[ShiftMovements::accountsFor()]]
             */
            'bankTo' => app(ShiftMovements::class)->accountsFor($shift, Account::BANK),
            'witnesses' => app(ShiftMovements::class)->witnessesFor((int) $request->user()->id),
            // ⛔ গাইডের বেশি দামে কেনা আর হাতে-লেখা কার্ড স্লিপ — কেবল অনুমোদনের চাবিধারী ([[CounterOverride]])
            'overriders' => app(CounterOverride::class)->approversFor((int) $request->user()->id),
            // ⭐ নিজের ঘর (নমুনা s6) — পদ · কর্মী নম্বর, মোবাইল, শেষ প্রবেশ, আজকের বিল
            'me' => $this->meFacts($request->user()),
            /*
             * ⭐ বদল ও পুরনো কেনার পর্দা (মালিক, ১৭ ডিসেম্বর ২০২৬: "বাই এবং এক্সচেঞ্জের নমুনা অনুযায়ী কাউন্টারগুলো করে ফেলো") —
             *   নম্বর-রাখা নতুন মডেল, গ্রেড, মডেল×গ্রেডের দামের গাইড আর পুরনো কেনার নগদ সীমা।
             * ⓘ পর্দা কেবল দেখায় কখন PIN লাগবে; আসল যাচাই সার্ভারেই ([[TradeInService::assertCanTakeIn()]], [[TradeInService::approverFor()]])।
             */
            'trade' => [
                'models' => Product::query()->where('track_serial', true)->whereNull('used_twin_of')->where('is_active', true)
                    ->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn'])
                    ->map(fn (Product $p) => ['id' => (string) $p->id, 'name' => $p->name().' · '.$p->code])->values(),
                'grades' => UsedGrade::query()->active()->orderBy('sort')->get()
                    // ⓘ নমুনা-v2: বদলের কার্ডে "গ্রেড A" (যন্ত্রাংশের গ্রেড D-তে "যন্ত্রাংশ"), পুরনো কেনায় "গ্রেড A — নাম"
                    ->map(fn ($g) => [
                        'id' => (string) $g->id,
                        'code' => (string) $g->code,
                        'name' => $g->name(),
                        'short' => $g->code === 'D' ? __('sales::counter.grade_parts') : __('sales::counter.grade_short', ['code' => $g->code]),
                        'full' => $g->code === 'D' ? $g->name() : __('sales::counter.grade_full', ['code' => $g->code, 'name' => $g->name()]),
                    ])->values(),
                'guides' => TradeInGuide::query()->get(['model_product_id', 'grade_id', 'price'])
                    ->mapWithKeys(fn ($g) => [$g->model_product_id.':'.$g->grade_id => (string) $g->price]),
                'limit' => (string) ($this->settings->get('sales.buyback_cash_limit', 0) ?: '0'),
                // ⭐ নমুনা s4 "এই মানুষ আগে ২ বার বিক্রি করেছেন (শেষ: …)" — বিক্রেতা প্রতি পুরনো কেনার গোনা আর শেষ তারিখ
                'sold_before' => TradeIn::acrossBranches()->where('kind', TradeIn::KIND_BUY_BACK)
                    ->where('status', TradeIn::DONE)
                    ->selectRaw('customer_id, COUNT(*) as n, MAX(trx_date) as last')->groupBy('customer_id')->get()
                    ->mapWithKeys(fn ($r) => [(string) $r->customer_id => ['n' => (int) $r->n, 'last' => $r->last !== null ? Carbon::parse($r->last)->format('d-m-Y') : null]]),
                // ⭐ যাঁদের NID আর ছবি আগের কেনায় রাখা — কেবল শেষ ৪ অঙ্ক; পুরো নম্বর পর্দায় যায় না
                'kept_nid' => TradeIn::keptNids()->map(fn (TradeIn $t) => TradeIn::maskedNid($t->seller_nid)),
            ],
            /*
             * ⭐ F10 ছাপা / F12 আগের বিল — এই শিফট খোলার পরে এই ক্যাশিয়ারের শেষ পোস্ট হওয়া বিল।
             * ⓘ বিলে শিফটের ঘর নেই; শিফট এক জনের এক ড্রয়ারে, তাই "আমার, শিফট খোলার পরে, কাউন্টারের চাবিসহ" = এই শিফটের
             *   (শিফটের বিল-গোনা [[ShiftService::figures()]]-এর একই সংজ্ঞা — অফিসের বিল আসে না)।
             */
            'lastBill' => SalesInvoice::query()->withoutGlobalScope('user-branch')
                ->where('created_by', (int) $request->user()->id)
                ->where('status', '!=', DocumentStatus::DRAFT)
                ->whereNull('parked_at')
                ->whereNotNull('idempotency_key')
                ->where('created_at', '>=', $shift->opened_at)
                ->latest('id')
                ->first(['id', 'document_no']),
            // ⭐ কাউন্টারের যন্ত্র (Ctrl+D ড্রয়ার, Alt+W ওজন) — কোম্পানির সেটিং ([[Pos module.php]] devices)
            'receiptPaper' => $this->receiptPaper(),
            'devices' => [
                'drawer' => (string) $this->settings->get('pos.drawer.port', 'none'),
                'drawerBaud' => (int) $this->settings->get('pos.drawer.baud', 9600),
                'scale' => (string) $this->settings->get('pos.scale.port', 'none'),
                'scaleBaud' => (int) $this->settings->get('pos.scale.baud', 9600),
            ],
            // ⭐ বিক্রয়কর্মী বাছা — সেটিং বন্ধ থাকলে তালিকাই যায় না
            'salespersonMode' => (string) $this->settings->get('sales.pos_salesperson', 'off'),
            'salespeople' => $this->settings->get('sales.pos_salesperson', 'off') === 'off' ? collect() : User::query()
                ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id())->where('company_user.is_active', true))
                ->orderBy('name')->get(['id', 'name']),
            'menu' => $this->menu->forUser($request->user()),
            'products' => $this->catalogue($warehouse),
            'customers' => $customers = Customer::query()->inViewedBranch()->active()->with([...Customer::PLACE, 'partyType'])->orderBy('name_en')->get(['id', 'code', 'name_en', 'name_bn', 'phone', 'address_en', 'address_bn', 'location_id', 'branch_id', 'credit_limit', 'temp_credit_limit', 'temp_credit_limit_until', 'customer_type', 'party_type_id']),
            // ⭐ গ্রাহকের পপআপের সারি — ধরন · পয়েন্ট · বাকি · শেষ কেনা (নমুনা v2 s1c, মালিক ১৮ ডিসেম্বর ২০২৬)
            'customerFacts' => $this->customerFacts($customers),
            'warehouses' => Warehouse::query()->active()->orderBy('code')->get(),
            'warehouse' => $warehouse,
            // ⭐ কাউন্টারের সুবিধার সুইচ — ওষুধেরগুলো কেবল ফার্মেসি-ধরনের কাউন্টারে ([[CounterFeatures]])
            'features' => app(CounterFeatures::class)->for(
                $shift->branch_id !== null ? (int) $shift->branch_id : $this->featureBranch(),
                $shift->cash_till_id !== null ? (int) $shift->cash_till_id : null,
            ),
            'walkinId' => (int) $this->settings->get('sales.walkin_customer_id', 0),
            'todaysTotal' => $this->pos->todaysTotal(),

            // কাউন্টারে ছাড়ের ঘরটা প্রতি-কোম্পানি সুইচে (নিয়ম ৭)
            'discountOn' => $this->settings->enabled('sales.field_line_discount'),

            /* ⭐ কাউন্টারে পয়সা মেলানোর ঘর — ডিফল্টে বন্ধ, কারণটা module.php-তে */
            'roundingOn' => $this->settings->enabled('sales.pos_rounding'),

            /*
             * টাকা নেওয়ার উপায়গুলো।
             *
             * ── কেন এতদিন পর্দায় ছিল না ─────────────────────────────
             * `PosService` বিকাশ/কার্ড আগে থেকেই বুঝত, কিন্তু পর্দায়
             * বাছার কোনো ঘর ছিল না — অর্থাৎ সুবিধাটা কোডে ছিল, কাউন্টারে
             * ছিল না। এক ধরনের স্টাব: কাজটা আছে বলে দেখায়, অথচ যিনি
             * ব্যবহার করবেন তিনি পৌঁছাতে পারেন না।
             */
            'methods' => $methods = PaymentMethod::query()->active()->orderBy('code')->with('account')
                ->get(['id', 'code', 'name_en', 'name_bn', 'needs_reference', 'account_id', 'kind']),
            'tenderMethods' => self::tenderButtons($methods),
            /*
             * ⭐ কার্ড মেশিন ও বাংলা QR (নমুনা v2 s10, মালিকের ok) — কোন পদ্ধতির মেশিন আছে (তার বিলে মেশিনের অনুমোদিত চার্জ লাগে,
             *   [[CardChargeService::requiresCharge()]]) আর কোন পদ্ধতিতে ব্যাংকের বাংলা QR রাখা ([[PaymentMethod::billQr()]])।
             * ⓘ মেশিনের গোপন চাবি যায় না — কেবল নাম আর পদ্ধতি।
             */
            'cardTerminals' => CardTerminal::query()->active()->orderBy('name')->get(['id', 'name', 'payment_method_id', 'driver'])
                ->map(fn ($t) => ['id' => (int) $t->id, 'name' => (string) $t->name, 'method_id' => (string) $t->payment_method_id])->values(),
            'qrMethodIds' => PaymentMethod::query()->active()->whereNotNull('bangla_qr')->pluck('id')->map(fn ($id) => (string) $id)->values(),
            // ⭐ কার্ডে কিস্তি (EMI) — কাউন্টারের বোতাম চালু (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই লেখা যেগুলো, করে ফেলো");
            //   খাতা আগেই তৈরি ([[CounterEmiService]]) — পর্দা কেবল প্ল্যান বেছে `emi_plan_id` পাঠায়
            'emiPlans' => EmiPlan::query()->active()->with('paymentMethod')->orderBy('payment_method_id')->orderBy('months')->get()
                ->map(fn (EmiPlan $plan) => [
                    'id' => (int) $plan->id,
                    'method_id' => (int) $plan->payment_method_id,
                    'months' => (int) $plan->months,
                    // ⓘ abos-64 (fc20) — স্ট্রিং, float নয়; কাউন্টার Number() দিয়ে পড়ে
                    'rate' => str_replace(',', '', Money::quantity((string) $plan->merchant_rate, 2)),
                    'min' => Money::of($plan->min_amount ?? 0),
                    'label' => __('sales::counter.emi_plan', ['bank' => $plan->paymentMethod?->name() ?? '', 'months' => $plan->months]),
                ])->values(),

            /*
             * কাউন্টারে ঝুলে থাকা বিলগুলো — পুরনোটা আগে।
             *
             * যেটা সবচেয়ে বেশিক্ষণ ঝুলে আছে সেটাই সবচেয়ে সম্ভাব্য
             * পরিত্যক্ত, আর দিন শেষে ওটাই আগে সিদ্ধান্ত চায়।
             */
            // ⭐ কাউন্টারে পাঠানো বিল আগে — ক্যাশিয়ারের টাকা নেওয়ার অপেক্ষায় ([[CounterFeatures]] `to_counter`)
            'parked' => $this->pos->parked()->pipe(function ($bills) use (&$senders) {
                $senders = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereIn('id', $bills->pluck('to_counter_by')->filter()->unique())->pluck('name', 'id');

                return $bills;
            })->sortBy(fn (SalesInvoice $bill) => $bill->to_counter_at === null ? 1 : 0)->values()->map(fn (SalesInvoice $bill) => (object) [
                'id' => $bill->id,
                'no' => $bill->document_no,
                'since' => $bill->parked_at?->diffForHumans(),
                'total' => (string) $bill->total,
                'lines' => $bill->lines->count(),
                'to_counter' => $bill->to_counter_at !== null,
                'by' => $bill->to_counter_by !== null ? (string) ($senders[$bill->to_counter_by] ?? '') : '',
            ]),

            /*
             * তোলা বিলের সারিগুলো — পর্দা খোলার সাথেই কার্টে বসে।
             *
             * তোলার পর ভিন্ন পাতায় না পাঠিয়ে একই পর্দায় ফেরানো হয়:
             * ক্যাশিয়ারের কাছে কাউন্টার একটাই জায়গা, আর ওখান থেকে
             * সরালে অভ্যাসটাই ভেঙে যেত।
             */
            'resumed' => $this->resumedCart($request),

            /*
             * তোলা বিলটার নম্বর — "সম্পূর্ণ" চাপলে ওটাই শেষ হবে, নতুন
             * একটা নয়। না থাকলে খালি, আর তখন আচরণ আগের মতোই।
             */
            'resumedId' => $this->resumedInvoice($request)?->id,
            // ⭐ তোলা বিলের খরচ (রেস্টুরেন্টের সার্ভিস চার্জ …) — কাউন্টারের "খরচ" ঘরে বসে, নইলে পরিশোধে ০ হয়ে যেত (গভীর অডিট ২১ ডিসেম্বর ২০২৬)
            'resumedCharge' => (string) ($this->resumedInvoice($request)?->freight_charge ?? '0'),

            // a held bill comes back with its own customer - the screen used to open on the cash customer (or, with none
            // set, the first name in the list), and finishing the sale moved the bill to that person (demo walk, 19 Dec 2026)
            'resumedCustomerId' => (int) ($this->resumedInvoice($request)?->customer_id ?? 0),

            /*
             * ছাড়ের অনুমোদনের ঘরটা কেবল তখনই, যখন সত্যিই অপেক্ষা করছে।
             *
             * সবসময় দেখালে কাউন্টারে রোজ একটা ইমেইল-পাসওয়ার্ডের বাক্স
             * চোখে পড়ত, আর যা রোজ চোখে পড়ে মানুষ তা ভরে ফেলেন — তখন
             * ম্যানেজারের পাসওয়ার্ড ক্যাশিয়ারের মুখস্থ হয়ে যেত।
             */
            'awaitingApproval' => $this->awaitingApproval($request),
            // ⭐ ম্যানেজারের মোবাইলে অনুমোদন — অপেক্ষার ফিতা এই ঠিকানা দেখে ([[approvalState()]], নমুনা v2 অমিল ৯৪)
            'approvalStateUrl' => $this->awaitingApproval($request) ? route('sales.pos.approval_state', (int) $request->query('resume')) : null,
            // ⭐ মোবাইলে পাঠানো পুরনো কেনা — অবস্থা দেখার আর শেষ করার ঠিকানা (ঠিকানায় `buy_wait`, তাই পাতা নতুন করলেও থাকে)
            'buyWaitUrl' => $request->integer('buy_wait') > 0 ? route('sales.pos.buy_approval_state', $request->integer('buy_wait')) : null,
            'buyFinishUrl' => $request->integer('buy_wait') > 0 ? route('sales.pos.buy_finish', ['trade' => $request->integer('buy_wait')] + $this->stay()) : null,
            // ⓘ মোবাইলের পথ খোলা কি না — সচল ছক থাকলে; না থাকলে "অনুমোদন চান" আগের মতো PIN-এর ঘরে নেয়
            'buyPhoneOn' => ApprovalFlow::query()->where('module', 'sales')
                ->where('action', TradeInService::APPROVAL_ACTION)->where('is_active', true)->exists(),
        ]);
    }

    /**
     * ⓘ ফেরার ঠিকানা সবসময় কাউন্টারেই — অফিসের পর্দা আর নেই (মালিক, ২৪ ডিসেম্বর ২০২৬: "ব্যাকএন্ডে ইঞ্জিন একটা"), তাই
     *   `counter=1` ছাড়া ফিরলে [[index()]] আবার কাউন্টারে পাঠাত — দুবার redirect।
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function stay(array $params = []): array
    {
        return [...$params, CounterMode::PARAM => 1];
    }

    /** ঠিকানায় বলা খসড়াটা — থাকলে, আর সেটা এখনো খসড়া হলে। */
    private function resumedInvoice(Request $request): ?SalesInvoice
    {
        $id = $request->integer('resume');

        if ($id <= 0) {
            return null;
        }

        return SalesInvoice::query()
            ->where('status', DocumentStatus::DRAFT)
            ->with('lines.product')
            ->find($id);
    }

    /** তোলা বিলটার ছাড় ম্যানেজারের সিদ্ধান্তের অপেক্ষায় কি না। */
    private function awaitingApproval(Request $request): bool
    {
        $invoice = $this->resumedInvoice($request);

        return $invoice !== null && $this->approvals->pending($invoice, 'discount') !== null;
    }

    public function checkout(Request $request): RedirectResponse|JsonResponse
    {
        $companyId = CompanyContext::id();

        // a held bill priced on another screen (Beauty): a session paid from a package or a member's free session is a line
        // at rate 0 and the bill may total 0 - the money came in when the package was sold. The cashier cannot change
        // those lines ([[PosService::pricedElsewhere()]] refuses any cart that is not the kept one), so the owner's
        // "no sale without a price" rule still holds for every line the counter itself writes (demo walk, 19 Dec 2026).
        $resumedId = $request->integer('resumed_invoice_id');
        $pricedElsewhere = $resumedId > 0
            && SalesInvoice::query()->where('status', DocumentStatus::DRAFT)->whereKey($resumedId)->exists()
            && app(BillPricedElsewhere::class)->owner($resumedId) !== null;

        $data = $request->validate([
            'customer_id' => ['nullable', 'integer',
                Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'warehouse_id' => ['nullable', 'integer',
                Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'paid' => [$pricedElsewhere ? 'nullable' : 'required', 'numeric', 'min:0'],

            /*
             * টিলের চাবি — এক কার্টে একটা, ব্রাউজারে তৈরি।
             *
             * ঐচ্ছিক, কারণ পুরনো টিল বা পরীক্ষার কোড এটা পাঠায় না, আর
             * না পাঠালে আচরণ আগের মতোই। যারা পাঠায়, তাদের দ্বিতীয়বার
             * Enter চাপা দ্বিতীয় বিল বানায় না।
             */
            'idempotency_key' => ['nullable', 'string', 'max:64'],

            // ⭐ দোকানে নেবেন / বাসায় পৌঁছানো — পৌঁছাতে হলে ঠিকানা লাগবেই
            'fulfilment' => ['nullable', Rule::in(['pickup', 'delivery'])],
            'delivery_address' => ['nullable', 'required_if:fulfilment,delivery', 'string', 'max:500'],
            'delivery_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],

            // ⭐ বিক্রয়কর্মী — সেটিং ধরে ([[Sales module.php]] `sales.pos_salesperson`); কেবল এই কোম্পানির চালু সদস্য
            'sales_person_id' => [
                $this->settings->get('sales.pos_salesperson', 'off') === 'required' ? 'required' : 'nullable',
                $this->settings->get('sales.pos_salesperson', 'off') === 'off' ? 'prohibited' : 'integer',
                Rule::exists('company_user', 'user_id')->where('company_id', $companyId)->where('is_active', true),
            ],

            /*
             * ⭐ পয়সা মেলানো — মালিকের নির্দেশ, ২৩ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ `min:0` নেই, আর সেটাই একমাত্র ব্যতিক্রম: রাউন্ডিংয়ের
             * কাজই দুই দিকে মেলানো (৯৯.৬০ → ১০০, আবার ১০০.৪০ → ১০০)।
             *
             * ⛔ সীমাটা এখানেই দেখা হয়, পর্দায় নয়। ⓘ পর্দার বাধা যথেষ্ট
             * নয় — যে কেউ সরাসরি অনুরোধ পাঠাতে পারে, আর তখন "রাউন্ডিং"
             * নাম দিয়ে যেকোনো অঙ্ক মোট থেকে কেটে নেওয়া যেত, যা কোনো
             * ছাড়ের রিপোর্টে ধরা পড়ত না। ⓘ নিয়মটা সরাসরি বিক্রয়ের
             * [[DirectSaleController]]-এ আগে থেকেই আছে, একই সেটিং ধরে।
             *
             * ⓘ সুইচ বন্ধ থাকলে এখানে সীমা দেখার কিছু নেই — অঙ্কটা
             * নিচে শূন্য করে দেওয়া হয়, তাই যাচাইয়ের প্রশ্নই ওঠে না।
             */
            'rounding_amount' => ['nullable', 'numeric', function (string $attr, mixed $value, callable $fail) {
                if (! $this->settings->enabled('sales.pos_rounding')) {
                    return;
                }

                /*
                 * ⚠️ তুলনাটা `bccomp`-এ, float-এ নয়।
                 *
                 * ⓘ সরাসরি বিক্রয়ের একই নিয়মটা float দিয়ে লেখা, আর ঐ
                 * ফাইলটা [[MoneyIsNeverAFloatTest]]-এর ছাড়ের তালিকায় —
                 * ⛔ কিন্তু ছাড়ের কারণ হিসেবে ওখানে লেখা *"ব্রাউজারে
                 * পাঠানো মান"*, যা এই লাইনটার সাথে মেলেই না।
                 *
                 * ⭐ তাই নকল করে আরেকটা ছাড় নেওয়ার বদলে অঙ্কটা ঠিক করে
                 * লেখা — পাহারাটার নিজের কথাই: *"ছাড় না বাড়িয়ে জিনিসটা
                 * সারানোই আসল উত্তর"*।
                 */
                $max = (string) $this->settings->get('sales.rounding_max', '0');

                // ⛔ সীমা বসানো নেই মানে সীমাহীন নয় — ৫০ পয়সা (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬)
                if (bccomp($max, '0', 4) <= 0) {
                    $max = '0.5';
                }

                /* ⓘ পরম মান — ঋণাত্মক রাউন্ডিংও সীমার ভিতরে থাকতে হবে */
                $size = bccomp((string) $value, '0', 4) < 0
                    ? bcmul((string) $value, '-1', 4)
                    : (string) $value;

                if (bccomp($size, $max, 4) > 0) {
                    $fail(__('sales::validation.rounding_over_limit', ['max' => $max]));
                }
            }],

            /*
             * তোলা বিলটার নম্বর — থাকলে ওটাই সম্পূর্ণ হয়।
             *
             * না পাঠালে আগের মতোই নতুন বিল, তাই পুরনো টিল বা পরীক্ষার
             * কোড ভাঙে না।
             */
            'resumed_invoice_id' => ['nullable', 'integer',
                Rule::exists('sal_invoices', 'id')->where('company_id', $companyId)],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer',
                Rule::exists('inv_products', 'id')->where('company_id', $companyId)],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            /*
             * ⛔ দর শূন্য নয় — মালিকের নির্দেশ, ২৩ সেপ্টেম্বর ২০২৬।
             *
             * তাঁর কথা: *"sales price chara entry nibe na"*।
             *
             * ── ⚠️ শূন্য দরে বিক্রির ক্ষতিটা নীরব ─────────────────────
             * ⓘ মাল গুদাম থেকে নামে, খরচ খাতায় বসে, কিন্তু আয় শূন্য —
             * ⛔ অর্থাৎ প্রতিটা শূন্য-দরের সারি খাতায় **সরাসরি লোকসান**
             * লেখে, আর কোনো পর্দা লাল হয় না।
             *
             * ⓘ ফ্রি বা উপহারের মাল এতে আটকায় না: ওগুলোর নিজের ঘর ও
             * নিজের টেবিল আছে (`free_qty`, উপহারের সারি), আর সেখানে দর
             * চাওয়াই হয় না।
             */
            'lines.*.rate' => ['required', 'numeric', $pricedElsewhere ? 'min:0' : 'gt:0'],
            'lines.*.discount' => ['nullable', 'numeric', 'min:0'],
            // ⭐ সারির অফার ("অফারে" চিপ) — খাটে কি না ইঞ্জিন দেখে ([[CounterOffers::quote()]]); এখানে কেবল আকার
            'lines.*.offers' => ['nullable', 'array', 'max:3'],
            'lines.*.offers.*' => ['integer', 'min:1'],
            // ⭐ F7 কুপন — একটা সারিতে; খাটে কি না কুপনের ডেস্ক দেখে ([[CounterOffers::seat()]])
            'lines.*.coupon' => ['nullable', 'string', 'max:40'],
            /*
             * ⭐ সারির পিসগুলোর নম্বর (IMEI বা সিরিয়াল) — নম্বর-রাখা পণ্যে বাধ্যতামূলক, পরিমাণের সমান (মালিক, ১১ ডিসেম্বর ২০২৬;
             * গ্যাজেট কাউন্টার)। ⓘ কোন পিস বেরোল, তার পাহারা সেবায় ([[PosService::assertSerialsCover()]], [[SerialNumberService::issue()]])।
             */
            'lines.*.serials' => ['nullable', 'array', 'max:500'],
            'lines.*.serials.*' => ['string', 'max:80'],
            'lines.*.warranty_months' => ['nullable', 'integer', 'min:0', 'max:600'],
            /*
             * ⭐ কার্টে বদলানো পিস (ভুল IMEI স্ক্যান → সম্পাদনায় অন্য পিস) — বিলের অডিটে, পাকা হওয়ার একই লেনদেনে (মালিক,
             * ১১ ডিসেম্বর ২০২৬; [[PosService::recordCounterEdits()]])। ⓘ বাতিল সারি আগের `voided[]` পথেই ([[self::logVoided()]])।
             */
            'piece_swaps' => ['nullable', 'array', 'max:200'],
            'piece_swaps.*.product_id' => ['required', 'integer'],
            'piece_swaps.*.from' => ['required', 'array', 'min:1', 'max:500'],
            'piece_swaps.*.from.*' => ['string', 'max:80'],
            'piece_swaps.*.to' => ['required', 'array', 'min:1', 'max:500'],
            'piece_swaps.*.to.*' => ['string', 'max:80'],
            'piece_swaps.*.reason' => ['nullable', 'string', 'max:200'],
            // ⭐ বদল — ক্রেতার পুরনো ফোন (১২ ডিসেম্বর ২০২৬; বাকি নিয়ম [[TradeInService::assertCanTakeIn()]]-এ, বাংলা বার্তায়)
            // ⭐ গিফট কার্ড / স্টোর ক্রেডিট — বিলের একটা অংশ ([[GiftCardService::redeem()]])
            'gift_card' => ['nullable', 'array'],
            'gift_card.code' => ['nullable', 'string', 'max:24'],
            'gift_card.pin' => ['nullable', 'string', 'max:12'],
            // ⭐ খরচ — গ্রাহকের বিলে যোগ (ডেলিভারি/সার্ভিস চার্জ), টাকায়; কারণ রসিদের পাশে খাতায় ([[PosService]] `freight_charge`)
            'charge_amount' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'charge_note' => ['nullable', 'string', 'max:80'],
            'gift_card.amount' => ['required_with:gift_card.code', 'nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'trade_in' => ['nullable', 'array'],
            'trade_in.product_id' => ['required_with:trade_in', 'integer'],
            'trade_in.imei' => ['required_with:trade_in', 'string', 'max:80'],
            'trade_in.imei2' => ['nullable', 'string', 'max:80'],
            'trade_in.grade_id' => ['required_with:trade_in', 'integer'],
            'trade_in.price' => ['required_with:trade_in', 'regex:/^\d{1,12}(\.\d{1,4})?$/'],
            'trade_in.nid' => ['required_with:trade_in', 'string', 'max:30'],
            'trade_in.declared' => ['nullable', 'boolean'],
            'trade_in.data_wiped' => ['nullable', 'boolean'],
            'trade_in.neir_checked' => ['nullable', 'boolean'],
            'trade_in.accessories' => ['nullable', 'string', 'max:300'],
            // ⓘ গাইডের বেশি দাম বা গাইড নেই — আরেকজনের PIN ([[TradeInService::approverFor()]])
            'trade_in.approver_id' => ['nullable', 'integer'],
            'trade_in.approver_pin' => ['nullable', 'string', 'max:12'],
            // ⭐ অবস্থার যাচাই (নমুনা s3) — চেনা ঘর সেবায় ছাঁকা ([[TradeInService::CHECKS]])
            'trade_in.checks' => ['nullable', 'array', 'max:10'],
            'trade_in.checks.*' => ['nullable', 'string', 'max:40'],
            // ⭐ ফোন ও NID-র ছবি (নমুনা s3, Alt+K) — বিল বসার পরে বদলের কাগজে সংযুক্তি
            // ⭐ কোম্পানির বিল — যিনি মাল নিলেন ([[CounterFeatures]] `company_bill`, ১৮ ডিসেম্বর ২০২৬)
            // ⭐ ওষুধের বিল — ডাক্তার, রোগী, প্রেসক্রিপশনের ছবি ([[CounterFeatures]] `doctor`)
            'rx' => ['nullable', 'array'],
            'rx.doctor' => ['nullable', 'string', 'max:120'],
            'rx.patient' => ['nullable', 'string', 'max:120'],
            'rx.doctor_id' => ['nullable', 'integer', 'min:1'],
            'rx_photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
            // ⭐ আবার কেনার SMS — কত দিন পরে, কোন নম্বরে ([[RefillReminders]])
            'refill' => ['nullable', 'array'],
            'refill.days' => ['nullable', 'integer', 'min:1', 'max:180'],
            'refill.phone' => ['nullable', 'string', 'max:20'],
            // ⭐ প্রতিটা ওষুধে আলাদা দিন — চাবি = কার্টের সারির ক্রম (`lines[i]`)
            'refill.lines' => ['nullable', 'array'],
            'refill.lines.*' => ['nullable', 'integer', 'min:1', 'max:180'],
            // ⭐ বিল কোথা থেকে, বাকির শোধের তারিখ ([[InvoiceExtra]], ১৮ ডিসেম্বর ২০২৬)
            'extra' => ['nullable', 'array'],
            'extra.source' => ['nullable', 'string', Rule::in(InvoiceExtra::SOURCES)],
            'extra.credit_due_on' => ['nullable', 'date', 'after_or_equal:today'],
            // ⭐ পাইকারি বিক্রি — দাম পণ্যের পাইকারি দরে, দামের পাহারার ভিত্তিও সেটা ([[self::wholesaleLines()]], MRG ২০ ডিসেম্বর ২০২৬)
            'wholesale' => ['nullable', 'boolean'],
            // ⭐ হাতের বিল পরে তোলা — হাতের নম্বর আর আসল তারিখ (সর্বোচ্চ ৭ দিন পেছনে)
            'manual' => ['nullable', 'array'],
            'manual.no' => ['nullable', 'string', 'max:40'],
            'manual.date' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:'.now()->subDays(7)->toDateString()],
            'company_bill' => ['nullable', 'array'],
            'company_bill.name' => ['required_with:company_bill', 'string', 'max:120'],
            'company_bill.phone' => ['nullable', 'string', 'max:20'],
            'company_bill.ref' => ['nullable', 'string', 'max:60'],
            'trade_photos' => ['nullable', 'array', 'max:6'],
            'trade_photos.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            // ⭐ পয়েন্টে দেওয়া — সাধারণ দশমিক মাত্র (`1e3` bcmath-এ ভাঙে); ব্যালান্সের পাহারা পয়েন্টের খাতায়
            'points' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,4})?$/'],
            // ⭐ বান্ডল/কম্বো — বাছা অফারের আইডি; খাটে কি না, কত — সার্ভার নিজে দেখে ([[CounterOffers::bundleQuote()]])
            'bundles' => ['nullable', 'array', 'max:10'],
            'bundles.*' => ['integer', 'min:1'],

            /*
             * ম্যানেজারের নিজের লগইন — ছাড় সীমা ছাড়ালে তবেই লাগে।
             *
             * ঐচ্ছিক, কারণ রোজকার বিক্রিতে এগুলো আসেই না। পাসওয়ার্ডটা
             * কোথাও লেখা হয় না: `AuditEngine` `password` নামের ঘর
             * কোনোদিন লগ করে না, আর ব্যর্থ হলে পুরনো ইনপুট ফেরত
             * পাঠানোর সময়ও এটা বাদ যায় (`$request->except`)।
             */
            'approver_email' => ['nullable', 'string', 'email', 'max:255'],
            'approver_password' => ['nullable', 'string', 'max:255'],

            /*
             * ⭐ ভাগ করে দেওয়ার সারি — পর্দা যা পাঠায় হুবহু সেই নামে (`payments[i][payment_method_id|amount|reference]`, [[pos.js]]
             * `startSplit()`), ২০ নভেম্বর ২০২৬।
             *
             * ⛔ আগে এই ঘরগুলো যাচাইয়ের তালিকায় ছিল না, আর `validate()` কেবল তালিকার ঘরই ফেরায় — তাই সারিগুলো সেবায় পৌঁছাতই না:
             * ২,০০০ বিকাশ + ৩০০ নগদের বিক্রিও পুরো ২,৩০০ নগদে টিলে বসত। দিনশেষে ড্রয়ারে ২,০০০ কম, বিকাশে ২,০০০ বেশি — ঠিক সেই
             * মিথ্যা ঘাটতি যেটা সারাতে ভাগের ঘর বানানো। ⓘ খাত আসে পদ্ধতি থেকে (পর্দায় সারির খাতের ঘর নেই); পদ্ধতি খালি = নগদ।
             * নিষ্ক্রিয় পদ্ধতি, নম্বর, ফেরত নগদের ভাগ থেকে — সেবার নিজের পাহারা ([[PosService::split()]])।
             */
            'payments' => ['nullable', 'array', 'max:10'],
            'payments.*.payment_method_id' => ['nullable', 'integer',
                Rule::exists('mdm_payment_methods', 'id')->where('company_id', $companyId)],
            'payments.*.amount' => ['nullable', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
            // ⭐ কীভাবে এল — পে-বিল, বাংলা QR, ব্যাংক ট্রান্সফার (মালিক, ১২ ডিসেম্বর ২০২৬); ধরন আর নগদের পাহারা সেবায়
            // ⓘ কেবল সারিতে — দরজা উপরের payment_method_id নেয় না (পর্দা এক উপায়েও এক সারি পাঠায়), তাই উপরের পথও নয়
            'payments.*.transfer_mode_id' => ['nullable', 'integer'],
            // ⭐ কার্ড মেশিনের অনুমোদিত চার্জ (ECR) — এই ভাগের ([[CardChargeService::claim()]])
            'payments.*.card_charge_id' => ['nullable', 'integer'],
            // ⭐ কার্ডে কিস্তি (EMI) — প্ল্যান এই কোম্পানির; পদ্ধতি, ব্যাংক আর ন্যূনতম সেবার পাহারা ([[CounterEmiService::planFor()]])
            'payments.*.emi_plan_id' => ['nullable', 'integer',
                Rule::exists('mdm_emi_plans', 'id')->where('company_id', $companyId)],

            // ⭐ কাউন্টারে বাতিল করা সারি, কারণসহ — বিলের অডিটে বসে ([[self::logVoided()]]; নমুনার "বাতিল 11:39 · কারণ")
            'voided' => ['nullable', 'array', 'max:200'],
            'voided.*.product_id' => ['required', 'integer',
                Rule::exists('inv_products', 'id')->where('company_id', $companyId)],
            'voided.*.qty' => ['required', 'numeric', 'gt:0'],
            'voided.*.rate' => ['nullable', 'numeric', 'min:0'],
            'voided.*.reason' => ['required', Rule::in(self::VOID_REASONS)],
            'voided.*.at' => ['nullable', 'date_format:H:i'],
            // ⭐ বাতিল সারির পিসের নম্বর (IMEI) — কোন ফোনটা কার্ট থেকে নামল, অডিটে (১১ ডিসেম্বর ২০২৬)
            'voided.*.serials' => ['nullable', 'array', 'max:500'],
            'voided.*.serials.*' => ['string', 'max:80'],
        ]);

        $this->assertTheSplitAddsUp($data);

        /*
         * ⛔ সুইচ বন্ধ থাকলে অঙ্কটা সত্যিই বাদ, কেবল অযাচাই নয়।
         *
         * ── ⚠️ প্রথম খসড়ায় এটা ছিল না, আর মন্তব্যটা মিথ্যা বলত ────────
         * যাচাইয়ের ভিতরে কেবল `return` লেখা ছিল, অর্থাৎ সুইচ বন্ধ থাকলে
         * **সীমা দেখা হত না** — কিন্তু অঙ্কটা ঠিকই সেবায় চলে যেত। ⓘ ফল
         * হত উল্টো: সুইচ বন্ধ করাই রাউন্ডিংকে **সীমাহীন** করে দিত।
         *
         * ⚠️ পর্দা ঘরটা আঁকে না বলে সাধারণ ব্যবহারে কিছুই ঘটত না, আর
         * ঠিক সেজন্যই ভুলটা নীরব থাকত — ধরা পড়ত কেবল যে সরাসরি অনুরোধ
         * পাঠায় তার হাতে, আর তিনি সেটা বলতে আসতেন না।
         */
        if (! $this->settings->enabled('sales.pos_rounding')) {
            $data['rounding_amount'] = '0';
        }

        $this->guardCompanyBill($data);
        $data = $this->manualBill($data);
        // ⛔ নিয়ন্ত্রিত ওষুধ প্রেসক্রিপশন ছাড়া নয় — ফার্মেসি-ধরনে `batch_guard` চালু থাকলে ([[CounterRx]])
        app(CounterRx::class)->assertPrescribed($data['lines'], $request);
        $this->assertWholesaleHasACustomer($data);
        $data['lines'] = self::wholesaleLines($data);
        try {
            $result = $this->pos->checkout($data, $data['lines']);
        } catch (UniqueConstraintViolationException $e) {
            // ⓘ দুই কাউন্টার একই হাতের বিল নম্বর একসাথে তুললে — ৫০০ নয়, বার্তা
            if (($data['manual_no'] ?? null) === null) {
                throw $e;
            }
            throw ValidationException::withMessages(['manual.no' => __('sales::counter.mb_twice', ['no' => $data['manual_no']])]);
        }
        /*
         * ⛔ একই চাবিতে আবার এলে (দুবার Enter, অফলাইন সারি) বিলটা আগেই বসেছে — পরের অংশগুলো আবার নয় (শেষ অডিট, ২৪ ডিসেম্বর ২০২৬)।
         * ⓘ আগে আবার চলত: কোম্পানির বিল/প্রেসক্রিপশন/রিফিলের সারি প্রতি বিলে একটাই (unique), তাই দ্বিতীয় উত্তরটা ৫০০ — বিক্রি
         *   হয়ে গেছে অথচ ক্যাশিয়ার রসিদের বদলে ভুলের পাতা দেখতেন; প্রেসক্রিপশনের ছবি দুবার জুড়ত। এখন আগের বিলের রসিদই ফেরে।
         */
        if (! ($result['replayed'] ?? false)) {
            $this->keepBilledFor($result['invoice'], $data);
            $this->keepRx($result['invoice'], $data, $request->file('rx_photo'));
            $this->keepRefill($result['invoice'], $data);
            $this->keepExtra($result['invoice'], $data);
            $this->keepTender($result['invoice'], $data, (string) $result['change']);
            $this->logVoided($result['invoice'], $data['voided'] ?? []);
            $this->keepTradePhotos($result['invoice'], $request->file('trade_photos', []));
        }

        /*
         * সোজা রসিদে — কাউন্টারে বিক্রির পরের কাজটা ছাপা, আর কিছু নয়।
         *
         * ৮০mm ডিফল্ট: থার্মাল রোলই কাউন্টারের স্বাভাবিক কাগজ। যিনি A4
         * চান তিনি বিলের পাতা থেকে নিতে পারেন।
         */
        $saved = __('sales::message.pos_done', [
            'no' => $result['invoice']->document_no,
            'change' => Money::format($result['change']),
        ]);
        $printUrl = route('sales.print.invoice', ['invoice' => $result['invoice']->id, 'paper' => $this->receiptPaper()]);
        // ⭐ রসিদ নিজে থেকে ছাপা — ডিফল্টে চালু; বন্ধ থাকলে কেবল হাতে ছাপা, "শেষ বিল আবার ছাপা"-র ঠিকানা থাকে (৩০ ডিসেম্বর ২০২৬)
        $printsItself = (bool) $this->settings->get('pos.receipt.auto', true);
        $paid = $this->displayPaid($result['invoice'], $data, (string) $result['change']);
        $giftSlip = $this->giftSlipUrl($result['invoice']);

        /*
         * ⭐ দ্রুত পথ — কাউন্টার নিজেই খালি হয়, পাতা আবার আসে না (লাইভ মাপ, ২২ ডিসেম্বর ২০২৬: পরিশোধ ২.৮ সে = alive ০.৩৮ + এই POST
         *   ১.০৬ + কাউন্টারের GET ০.৮৮ + ব্রাউজার ০.৩)। ⓘ কেবল কাউন্টার মোডের সফল বিক্রিতে, আর কেবল যখন পাতা নিজে চায়
         *   (`X-Counter-Fast`, [[pos.js]] sendBill) — ভুল, সইয়ের অপেক্ষা, আগেই জমা সব আগের মতো ফেরত-পাঠানো (redirect) পথে;
         *   JS না চললে বা পুরনো ট্যাবে এই হেডারই যায় না, তখনও আগের পথ।
         * ⓘ নতুন `_once` — পাতা আবার আঁকা হয় না, তাই পরের বিলের এককালীন চিহ্ন এখান থেকে ([[FormIsNotSubmittedTwice]]);
         *   `X-Form-Result` — এই চিহ্ন আবার এলে (অফলাইন সারি থেকে) উত্তর কাউন্টারেই ([[OneSubmitPerForm]])।
         */
        if (CounterMode::wanted() && $request->header('X-Counter-Fast') === '1') {
            $invoice = $result['invoice'];
            // ⓘ এই বিলেরই ক্রেতা, বিলের সম্পর্ক দিয়ে — তালিকা বা পিকার নয়; বাছাই হয়েছিল কাউন্টারের পিকারে, সেটা দেখা শাখা মানে ([[EveryPartyListFollowsTheViewedBranchTest]])
            $customer = $invoice->customer_id !== null ? $invoice->customer()->with('partyType')->get() : collect();

            return response()->json([
                'ok' => true,
                'saved' => $saved,
                'print_url' => $printsItself ? $printUrl : null,
                'display_paid' => $paid,
                'gift_slip_url' => $giftSlip,
                'last' => ['no' => (string) $invoice->document_no, 'print' => $printUrl, 'show' => route('sales.invoice.show', $invoice)],
                'customer' => $customer->isEmpty() ? null : ['id' => (int) $invoice->customer_id] + ($this->customerFacts($customer)[(string) $invoice->customer_id] ?? []),
                'once' => app(FormIsNotSubmittedTwice::class)->newToken(),
            ])->header('X-Form-Result', route('sales.pos.index', $this->stay()));
        }

        // ⭐ ছাপা নতুন ট্যাবে, POS খালি হয়ে পরের ক্রেতার জন্য (মালিক, ২৩ নভেম্বর ২০২৬; [[print-tab.js]], [[x-ui.print-ready]])
        return redirect()
            ->route('sales.pos.index', $this->stay())
            ->with('saved', $saved)
            ->with('print_url', $printsItself ? $printUrl : null)
            ->with('display_paid', $paid)
            ->with('gift_slip_url', $giftSlip);
    }

    /**
     * ⭐ বিলে গিফট কার্ড বেচা হলে তার স্লিপের ঠিকানা — কাউন্টারে "গিফট কার্ড ছাপুন" (CO/মালিক, ২০ ডিসেম্বর ২০২৬); রসিদের যে নকশায়
     * কার্ডের অংশ নেই সেখানেও কোডটা একবার ছাপা যায়। ⓘ POS মডিউল বন্ধ থাকলে রুটই নেই — তখন null।
     */
    private function giftSlipUrl(SalesInvoice $invoice): ?string
    {
        $cards = app(CounterGiftCards::class);
        if (! Route::has('pos.gift_cards.bill_slip')
            || ! $invoice->lines()->pluck('product_id')->contains(fn ($id) => $cards->isCardProduct((int) $id))) {
            return null;
        }

        return route('pos.gift_cards.bill_slip', $invoice->public_id);
    }

    /**
     * ⭐ ক্রেতার ডিসপ্লের "পরিশোধ" পর্দা — বিল নম্বর, মোট, কোন পথে কত, ফেরত ([[pos-display.js]] `paidState`)।
     *
     * @param  array<string, mixed>  $data
     * @return array{bill_no: string, customer: string, pieces: string, payable: string, parts: list<array{label: string, amount: string}>, change: string}
     */
    /**
     * ⭐ বদলের ফোন ও NID-র ছবি — বিল বসার পরে, বদলের কাগজে সংযুক্তি (নমুনা s3 "ছবি — ফোন ও NID")।
     * ⓘ ধরন আর মাপ আগেই যাচাই হয়েছে; বদল না থাকলে কিছুই নয়।
     *
     * @param  array<int, UploadedFile>|UploadedFile|null  $photos
     */
    /**
     * ⭐ হাতের বিল — নম্বর থাকলে আসল তারিখে বিল, হাতের নম্বরসহ। ⛔ সুইচ বন্ধে বা একই নম্বর আগে তোলা থাকলে ফেরায়।
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function manualBill(array $data): array
    {
        $no = trim((string) ($data['manual']['no'] ?? ''));
        if ($no === '') {
            return $data;
        }

        if (! app(CounterFeatures::class)->on('manual_bill', $this->featureBranch())) {
            throw ValidationException::withMessages(['manual.no' => __('sales::counter.mb_off')]);
        }

        // ⓘ মোছা বিলও গোনা — ইউনিক ইনডেক্স মোছা সারিও ধরে; না গুনলে ভুলের বার্তার বদলে ৫০০ (Apollo রিভিউ, ১৮ ডিসেম্বর ২০২৬)
        if (SalesInvoice::acrossBranches()->withTrashed()->where('manual_no', $no)->exists()) {
            throw ValidationException::withMessages(['manual.no' => __('sales::counter.mb_twice', ['no' => $no])]);
        }

        $data['manual_no'] = $no;
        $data['trx_date'] = filled($data['manual']['date'] ?? null) ? (string) $data['manual']['date'] : now()->toDateString();

        return $data;
    }

    /**
     * হাতে লেখা বিলের তালিকা — পরে তোলা বিলগুলো, নতুনটা আগে (অ্যাপোলোর Manual Bill List)।
     */
    public function manualBills(Request $request): \Illuminate\Contracts\View\View
    {
        $bills = SalesInvoice::query()->whereNotNull('manual_no')->with(['customer', 'creator', ...Customer::placeVia('customer')])
            ->tap(Standard::on(dates: 'trx_date', of: ['customer_id'], by: 'created_by'))
            ->latest('id')->limit(300)->get();

        return view('sales::pos.manual-bills', ['bills' => $bills, 'menu' => $this->menu->forUser($request->user())]);
    }

    /**
     * ⛔ কোম্পানির বিল কেবল সুইচ চালু থাকলে, আর গ্রাহক কোম্পানি হলে — হাঁটা খদ্দেরের নামে নয় (বাকিটা কার কাছে পাওনা, বলা যেত না)।
     *
     * @param  array<string, mixed>  $data
     */
    private function guardCompanyBill(array $data): void
    {
        if (empty($data['company_bill'])) {
            return;
        }

        $walkin = (int) $this->settings->get('sales.walkin_customer_id', 0);
        $customer = (int) ($data['customer_id'] ?? 0);

        if (! app(CounterFeatures::class)->on('company_bill', $this->featureBranch())) {
            throw ValidationException::withMessages(['company_bill' => __('sales::counter.cb_off')]);
        }

        if ($customer === 0 || $customer === $walkin) {
            throw ValidationException::withMessages(['company_bill' => __('sales::counter.cb_pick_company')]);
        }
    }

    /**
     * কোম্পানির ভাগ = বিলের মোট − ক্রেতা যা দিলেন (বাকিটা কোম্পানির হিসাবে বাকি; ক্রেডিট-সীমার পাহারা বিলেই হয়ে গেছে)।
     *
     * @param  array<string, mixed>  $data
     */
    /**
     * ⭐ কোম্পানির ভাগ = মোট − বিলে যা শোধ হল: টাকা (`paid`; ভাগে দিলে ভাগগুলোর যোগ — [[PosService::paidTotal()]] মিলিয়ে নেয়)
     *   **আর** বদলের পুরনো ফোনের দাম আর গিফট কার্ড — [[PosService]] বিল পাকায় ঠিক এই যোগফলেই (`paid + credit`)।
     * ⛔ আগে কেবল `paid` বাদ যেত: গিফট কার্ড বা পুরনো ফোনে শোধ হওয়া অংশও কোম্পানির ভাগে উঠত — কোম্পানিকে বেশি বিল
     *   (Apollo রিভিউ, ১৮ ডিসেম্বর ২০২৬)। শোধ মোটের বেশি হলে (ফেরত টাকা) ভাগ শূন্য।
     *
     * @param  array<string, mixed>  $data
     */
    public static function companyShare(string $total, array $data): string
    {
        $num = fn (mixed $v): string => is_numeric($v) ? bcadd((string) $v, '0', 4) : '0';
        $settled = $num($data['paid'] ?? '0');

        if (filled($data['trade_in'] ?? null)) {
            $settled = bcadd($settled, $num($data['trade_in']['price'] ?? '0'), 4);
        }

        if (filled($data['gift_card']['code'] ?? null)) {
            $settled = bcadd($settled, $num($data['gift_card']['amount'] ?? '0'), 4);
        }

        return bccomp($settled, $total, 4) >= 0 ? '0' : bcsub($total, $settled, 4);
    }

    private function keepBilledFor(SalesInvoice $invoice, array $data): void
    {
        if (empty($data['company_bill'])) {
            return;
        }

        $share = self::companyShare((string) $invoice->total, $data);

        InvoiceBilledFor::query()->create([
            'company_id' => $invoice->company_id,
            'invoice_id' => $invoice->id,
            'name' => trim((string) $data['company_bill']['name']),
            'phone' => trim((string) ($data['company_bill']['phone'] ?? '')) ?: null,
            'ref' => trim((string) ($data['company_bill']['ref'] ?? '')) ?: null,
            'company_share' => $share,
        ]);
    }

    /**
     * ডাক্তার/রোগী আর প্রেসক্রিপশনের ছবি — কিছু না থাকলে সারিই হয় না; ছবি বিলের সংযুক্তি।
     *
     * @param  array<string, mixed>  $data
     */
    private function keepRx(SalesInvoice $invoice, array $data, mixed $photo): void
    {
        $doctor = trim((string) ($data['rx']['doctor'] ?? ''));
        $patient = trim((string) ($data['rx']['patient'] ?? ''));
        // ⭐ তালিকার ডাক্তার — কেবল এই কোম্পানির চালু সারি ([[BelongsToCompany]]-এর দেয়াল); নাম না এলে তালিকার "নাম, পদবি"
        $doc = ! empty($data['rx']['doctor_id'])
            ? Doctor::query()->where('is_active', true)->find((int) $data['rx']['doctor_id'])
            : null;
        if ($doc !== null && $doctor === '') {
            $doctor = $doc->label();
        }
        $photo = $photo instanceof UploadedFile ? $photo : null;

        if ($doctor === '' && $patient === '' && $photo === null) {
            return;
        }

        if ($photo !== null) {
            app(AttachmentEngine::class)->store($photo, 'sales', 'sales_invoice', (int) $invoice->id, userId: (int) auth()->id());
        }

        InvoiceRx::query()->create([
            'company_id' => $invoice->company_id,
            'invoice_id' => $invoice->id,
            'doctor' => $doctor !== '' ? mb_substr($doctor, 0, 120) : null,
            'doctor_id' => $doc?->id,
            'patient' => $patient !== '' ? $patient : null,
            'has_photo' => $photo !== null,
        ]);
    }

    /**
     * ⭐ আবার কেনার SMS-এর সারি — দিন আর নম্বর থাকলে, সুইচ চালু থাকলে। নম্বর না দিলে গ্রাহকের নিজের নম্বর।
     *
     * @param  array<string, mixed>  $data
     */
    private function keepRefill(SalesInvoice $invoice, array $data): void
    {
        // ⭐ প্রতিটা ওষুধের নিজের দিন (সারির ক্রম → পণ্য); সাথে পুরো বিলের একটা দিন থাকলে সেটা পণ্য ছাড়া
        $want = [];
        foreach ((array) ($data['refill']['lines'] ?? []) as $i => $d) {
            $productId = (int) ($data['lines'][$i]['product_id'] ?? 0);
            if ((int) $d >= 1 && $productId > 0) {
                $want[$productId] = (int) $d;
            }
        }
        if ((int) ($data['refill']['days'] ?? 0) >= 1) {
            $want[0] = (int) $data['refill']['days'];
        }
        // ⛔ একই দিনে একটাই SMS — দুই ওষুধের দিন সমান হলে হুবহু দুটো বার্তা যেত (abos-64 রিভিউ)
        $want = array_unique($want);

        if ($want === [] || ! app(CounterFeatures::class)->on('refill', $invoice->branch_id !== null ? (int) $invoice->branch_id : $this->featureBranch())) {
            return;
        }

        $customer = $invoice->customer;
        // ⛔ খুচরা (walk-in) গ্রাহকের ফোন সবার — তাঁর নম্বরে কারো ওষুধের SMS নয়; নম্বর না লিখলে মনে করানো নেই (Apollo রিভিউ)
        $own = (int) $invoice->customer_id !== (int) $this->settings->get('sales.walkin_customer_id', 0) ? ($customer?->phone ?? '') : '';
        $phone = (string) preg_replace('/[^\d+]/', '', (string) (($data['refill']['phone'] ?? '') ?: $own));
        if ($phone === '') {
            return;
        }

        foreach ($want as $productId => $days) {
            RefillReminder::query()->create([
                'company_id' => $invoice->company_id,
                'branch_id' => $invoice->branch_id,
                'invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'product_id' => $productId > 0 ? $productId : null,
                'name' => trim((string) ($data['rx']['patient'] ?? '')) ?: ($customer?->name_bn ?: $customer?->name_en),
                'phone' => mb_substr($phone, 0, 20),
                'due_on' => now()->addDays($days)->toDateString(),
                'status' => RefillReminder::WAITING,
            ]);
        }
    }

    /**
     * ⭐ বিল কোথা থেকে (দোকানে ছাড়া কিছু হলে) আর বাকির শোধের তারিখ — কিছু না থাকলে সারিই নয়।
     * ⓘ হোম ডেলিভারির ঠিকানা আগের মতোই `delivery_address`-এ।
     *
     * @param  array<string, mixed>  $data
     */
    private function keepExtra(SalesInvoice $invoice, array $data): void
    {
        $x = (array) ($data['extra'] ?? []);
        $source = in_array($x['source'] ?? '', InvoiceExtra::SOURCES, true) ? (string) $x['source'] : 'walkin';
        $due = trim((string) ($x['credit_due_on'] ?? ''));
        // ⛔ শোধের তারিখ কেবল বিলে সত্যিই বাকি থাকলে — পুরো শোধের বিলে নয়
        //   (টাকা + পুরনো ফোন + গিফট কার্ড মিলে মোট ছুঁলে বাকি নেই — [[companyShare()]]-এর একই যোগ)
        if ($due !== '' && bccomp(self::companyShare((string) $invoice->total, $data), '0', 4) <= 0) {
            $due = '';
        }

        $kind = (bool) ($data['wholesale'] ?? false) ? InvoiceExtra::WHOLESALE : null;
        // ⓘ রাখা বিল ফিরে এলে রাখার সময়ের সারিটা আগেই আছে ([[self::keepSaleKind()]]) — একই সারি বদলায়, বিলে একটাই
        $row = InvoiceExtra::query()->where('invoice_id', $invoice->id)->first();

        if ($source === 'walkin' && $due === '' && $kind === null) {
            $row?->update(['source' => 'walkin', 'credit_due_on' => null, 'sale_kind' => null]);

            return;
        }

        $values = ['source' => $source, 'credit_due_on' => $due !== '' ? $due : null, 'sale_kind' => $kind];

        if ($row !== null) {
            $row->update($values);

            return;
        }

        InvoiceExtra::query()->create(['company_id' => $invoice->company_id, 'invoice_id' => $invoice->id] + $values);
    }

    /**
     * ⭐ জমা ও ফেরত বিলের সাথে (MRG, ২১ ডিসেম্বর ২০২৬) — ক্রেতা কোন পথে কত দিলেন আর কত ফেরত পেলেন; রসিদ, বিল আর বিলের
     *   পাতা এটাই লেখে ([[InvoiceExtra::tenderLine()]])। ভাগগুলো ডিসপ্লের একই হিসাব ([[displayPaid()]])।
     * ⛔ খাতায় কিছু যায় না — আদায় বিলের টাকাই, ফেরত কাগজের কথা। ⓘ ফেরত না থাকলে ঘরগুলো খালি (লাইনই নেই); সারি না থাকলে
     *   নতুন সারিও নয়।
     *
     * @param  array<string, mixed>  $data
     */
    private function keepTender(SalesInvoice $invoice, array $data, string $change): void
    {
        $row = InvoiceExtra::query()->where('invoice_id', $invoice->id)->first();

        if (bccomp($change, '0', 4) <= 0) {
            $row?->update(['tendered' => null, 'change_given' => null, 'tender_parts' => null]);

            return;
        }

        $parts = array_map(fn (array $p) => ['method_id' => $p['method_id'], 'amount' => $p['amount']], $this->handedParts($data));
        $values = [
            'tendered' => array_reduce($parts, fn (string $sum, array $p) => bcadd($sum, $p['amount'], 4), '0'),
            'change_given' => $change,
            'tender_parts' => $parts,
        ];

        if ($row !== null) {
            $row->update($values);

            return;
        }

        InvoiceExtra::query()->create(['company_id' => $invoice->company_id, 'invoice_id' => $invoice->id, 'source' => 'walkin'] + $values);
    }

    /**
     * ⓘ ক্রেতা যা হাতে দিলেন — শূন্যের বেশি প্রতিটা ভাগ; ভাগ না এলে পুরোটা নগদ (`paid`)। [[displayPaid()]] আর [[keepTender()]] এক হিসাব।
     *
     * @param  array<string, mixed>  $data
     * @return list<array{method_id: int|null, amount: string}>
     */
    private function handedParts(array $data): array
    {
        $rows = array_values(array_filter((array) ($data['payments'] ?? []), fn ($r) => is_array($r) && bccomp((string) ($r['amount'] ?? '0'), '0', 4) > 0));

        if ($rows === []) {
            return [['method_id' => null, 'amount' => (string) ($data['paid'] ?? '0')]];
        }

        return array_map(fn (array $r) => [
            'method_id' => ((int) ($r['payment_method_id'] ?? 0)) ?: null,
            'amount' => (string) $r['amount'],
        ], $rows);
    }

    /**
     * ⭐ পাইকারি বিক্রি (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — প্রতিটা সারিতে দামের ভিত্তি "পাইকারি"; বিলের সেবা তখন পাহারার
     *   মান-দাম ধরে পণ্যের পাইকারি দর ([[SalesInvoiceService]] `price_basis`)। ⛔ পাহারা ঢিলা হয় না — কেবল ভিত্তি-দর বদলায়;
     *   পাইকারি দর না থাকলে আগের মতোই সাধারণ দাম। ⓘ ঘরটা কেবল এখানে বসে — ফর্মের সারি থেকে আসে না (`validate()` ছেঁটে দেয়)।
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private static function wholesaleLines(array $data): array
    {
        $lines = (array) $data['lines'];

        if (! (bool) ($data['wholesale'] ?? false)) {
            return $lines;
        }

        foreach ($lines as $k => $line) {
            $lines[$k]['price_basis'] = InvoiceExtra::WHOLESALE;
        }

        return $lines;
    }

    /**
     * ⛔ পাইকারি দাম কেবল নামের গ্রাহকে — হাঁটা খদ্দেরে নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬; সুইচ `sales.wholesale_needs_customer`, ডিফল্ট চালু)।
     *
     * ⓘ আগে যেকোনো ক্যাশিয়ার যে কাউকে পাইকারি দামে বেচতে পারতেন — পাইকারি আর খুচরার ফারাক কার কাছে গেল, খাতায় তার কোনো নাম থাকত না।
     *   আন্তর্জাতিক নিয়মে পাইকারি দর বাঁধা থাকে গ্রাহকের সাথে; নামের গ্রাহক থাকলে বিল, বাকি আর ফেরত সবই তার নামে।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertWholesaleHasACustomer(array $data): void
    {
        if (! (bool) ($data['wholesale'] ?? false) || ! (bool) $this->settings->get('sales.wholesale_needs_customer', true)) {
            return;
        }

        $walkIn = (int) $this->settings->get('sales.walkin_customer_id', 0);
        $customer = (int) ($data['customer_id'] ?? 0);

        if ($customer === 0 || $customer === $walkIn) {
            throw ValidationException::withMessages(['customer_id' => __('sales::counter.wholesale_needs_customer')]);
        }
    }

    /** ⭐ রাখা বিলও মনে রাখে সে পাইকারি ছিল কি না — ফিরলে কাউন্টার পাইকারিতেই খোলে */
    private function keepSaleKind(SalesInvoice $invoice, bool $wholesale): void
    {
        $row = InvoiceExtra::query()->where('invoice_id', $invoice->id)->first();
        $kind = $wholesale ? InvoiceExtra::WHOLESALE : null;

        if ($row !== null) {
            $row->update(['sale_kind' => $kind]);
        } elseif ($kind !== null) {
            InvoiceExtra::query()->create([
                'company_id' => $invoice->company_id,
                'invoice_id' => $invoice->id,
                'sale_kind' => $kind,
            ]);
        }
    }

    /** ⭐ বিলটা পাইকারি বিক্রি কি না — রসিদ, বিল আর ফেরা রাখা বিলের জন্য */
    public static function isWholesale(SalesInvoice $invoice): bool
    {
        return InvoiceExtra::query()
            ->where('invoice_id', $invoice->id)
            ->where('sale_kind', InvoiceExtra::WHOLESALE)
            ->exists();
    }

    private function keepTradePhotos(SalesInvoice $invoice, mixed $photos): void
    {
        $photos = array_filter(is_array($photos) ? $photos : [$photos]);
        if ($photos === []) {
            return;
        }
        $trade = TradeIn::acrossBranches()->where('sales_invoice_id', $invoice->id)->first();
        if ($trade === null) {
            return;
        }
        $engine = app(AttachmentEngine::class);
        foreach ($photos as $photo) {
            $engine->store($photo, 'sales', 'trade_in', (int) $trade->id, userId: (int) auth()->id());
        }
    }

    private function displayPaid(SalesInvoice $invoice, array $data, string $change): array
    {
        $handed = $this->handedParts($data);
        $names = PaymentMethod::query()->whereKey(array_filter(array_column($handed, 'method_id')))->get()->keyBy('id');

        $parts = array_map(fn (array $p) => [
            'label' => $this->methodLabel($p['method_id'] === null ? null : $names->get($p['method_id'])),
            'amount' => $p['amount'],
        ], $handed);

        $walkin = (int) $this->settings->get('sales.walkin_customer_id', 0);

        return [
            'bill_no' => (string) $invoice->document_no,
            'customer' => (int) $invoice->customer_id === $walkin ? '' : (string) ($invoice->customer?->name() ?? ''),
            'pieces' => (string) $invoice->lines->reduce(fn (string $sum, $l) => bcadd($sum, (string) $l->qty, 4), '0'), // ⓘ লেখা অঙ্ক, float নয় — ডিসপ্লে Number() দিয়ে পড়ে
            'payable' => (string) $invoice->total, // ⛔ ঘরের নাম `total` — `total_amount` নেই, ডিসপ্লে "দেনা ০" দেখাত (Mac run of 85a7905c8)
            'parts' => $parts,
            'change' => $change,
        ];
    }

    private function methodLabel(?PaymentMethod $method): string
    {
        if ($method === null) {
            return (string) __('sales::field.cash');
        }

        return (string) (app()->getLocale() === 'bn' && filled($method->name_bn) ? $method->name_bn : $method->name_en);
    }

    /**
     * ⭐ রসিদের কাগজ — রিটেইল সেটিং থেকে (১২ ডিসেম্বর ২০২৬, `pos.receipt.paper`; ডিফল্ট 80mm, আগের মতোই)।
     * ⛔ অচেনা মান এলে 80mm — ছাপা কখনো ভাঙা ঠিকানায় যায় না।
     */
    private function receiptPaper(): string
    {
        $paper = (string) $this->settings->get('pos.receipt.paper', PaperSize::THERMAL_80);

        return in_array($paper, [...PaperSize::receiptRolls(), PaperSize::A5, PaperSize::A4], true) ? $paper : PaperSize::THERMAL_80;
    }

    /**
     * ⛔ ভাগগুলোর যোগফল = "যা দিলেন" — না মিললে বিক্রয় নয় (২০ নভেম্বর ২০২৬)।
     *
     * ⓘ পর্দা যোগফল লাল দেখায়, কিন্তু চাপ দিলে তবু পাঠায়। ⚠️ সারি খোলা রেখে কেবল "যা দিলেন" বদলালে (৫০০ → ২০০০) সেবা ভাগগুলোকেই
     * টাকা ধরত আর বাকিটা নীরবে বাকি বা বাড়তি হত। তাই দরজাতেই, সারির ঘরে কারণসহ — কার্ট পর্দায় থাকে, ক্যাশিয়ার ঠিক করে আবার চাপেন।
     * ⓘ সারি না এলে (কেবল নগদ) কিছুই দেখা হয় না — আগের মতোই।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertTheSplitAddsUp(array $data): void
    {
        $rows = $data['payments'] ?? null;

        if (! is_array($rows) || $rows === []) {
            return;
        }

        $sum = '0';

        foreach ($rows as $row) {
            $amount = trim((string) ($row['amount'] ?? ''));
            $sum = bcadd($sum, $amount === '' ? '0' : $amount, 4);
        }

        $paid = bcadd(trim((string) ($data['paid'] ?? '')) ?: '0', '0', 4);

        if (bccomp($sum, $paid, 4) !== 0) {
            throw ValidationException::withMessages([
                'payments' => __('sales::validation.split_does_not_add_up', [
                    'sum' => Money::format($sum),
                    'paid' => Money::format($paid),
                ]),
            ]);
        }
    }

    /**
     * তোলা বিলটার সারি — কার্টে বসানোর মতো করে।
     *
     * খালি অ্যারে ফেরে যদি কিছু তোলা না হয়ে থাকে, বা যে বিলটার কথা
     * বলা হয়েছে সেটা এই কোম্পানির না হয়। খসড়া নয় এমন বিলও বাদ:
     * নিশ্চিত হওয়া বিল কার্টে তুললে ক্যাশিয়ার দ্বিতীয়বার টাকা নিতেন।
     *
     * @return list<array<string, mixed>>
     */
    private function resumedCart(Request $request): array
    {
        $invoice = $this->resumedInvoice($request);

        if ($invoice === null) {
            return [];
        }

        // ⭐ দাম অন্য পর্দার (বিউটি) — পর্দা অফারের চিপ দেখায় না ([[PosService::pricedElsewhere()]])
        $locked = app(BillPricedElsewhere::class)->owner((int) $invoice->id) !== null;
        $wholesale = self::isWholesale($invoice);

        return $invoice->lines->map(fn ($line) => [
            'locked' => $locked,
            // ⭐ রাখা বিল পাইকারি ছিল — কাউন্টার পাইকারিতে খোলে
            'wholesale' => $wholesale,
            'product_id' => $line->product_id,
            'name' => $line->product?->name() ?? '',
            'qty' => (string) $line->qty,
            'rate' => (string) $line->rate,
            'discount' => (string) $line->discount,
            'serial' => (bool) $line->product?->track_serial,
            'vat' => $line->product !== null ? $this->vatOutside($line->product) : '0',
        ])->values()->all();
    }

    /**
     * কার্টটা ধরে রাখা — ক্রেতা টাকা আনতে গেছেন, পেছনে লাইন।
     *
     * ── কেন বাতিল নয় ────────────────────────────────────────────────
     * এটা না থাকলে ক্যাশিয়ার যা করেন সেটাই সমস্যা: বিলটা বাতিল করেন,
     * আর ক্রেতা ফিরলে আবার গোড়া থেকে টাইপ করেন। তখন বাতিলের সংখ্যা
     * দিয়ে আর কিছু বোঝা যায় না — দিনে ত্রিশটা বাতিল দেখে বলার উপায়
     * থাকে না কোনটা ভুল, কোনটা চুরির চেষ্টা, আর কোনটা কেবল একজন
     * ক্রেতা টাকা আনতে গিয়েছিলেন।
     */
    public function park(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();

        $data = $request->validate([
            'customer_id' => ['nullable', 'integer',
                Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'warehouse_id' => ['nullable', 'integer',
                Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'narration' => ['nullable', 'string', 'max:120'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer',
                Rule::exists('inv_products', 'id')->where('company_id', $companyId)],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            /*
             * ⛔ দর শূন্য নয় — মালিকের নির্দেশ, ২৩ সেপ্টেম্বর ২০২৬।
             *
             * তাঁর কথা: *"sales price chara entry nibe na"*।
             *
             * ── ⚠️ শূন্য দরে বিক্রির ক্ষতিটা নীরব ─────────────────────
             * ⓘ মাল গুদাম থেকে নামে, খরচ খাতায় বসে, কিন্তু আয় শূন্য —
             * ⛔ অর্থাৎ প্রতিটা শূন্য-দরের সারি খাতায় **সরাসরি লোকসান**
             * লেখে, আর কোনো পর্দা লাল হয় না।
             *
             * ⓘ ফ্রি বা উপহারের মাল এতে আটকায় না: ওগুলোর নিজের ঘর ও
             * নিজের টেবিল আছে (`free_qty`, উপহারের সারি), আর সেখানে দর
             * চাওয়াই হয় না।
             */
            'lines.*.rate' => ['required', 'numeric', 'gt:0'],
            'lines.*.discount' => ['nullable', 'numeric', 'min:0'],
            // ⭐ বাছা পিস — রাখা বিল মনে রাখে, অন্য কাউন্টারে "অন্য বিলে রাখা" ([[PosService::heldOn()]], নমুনা v2 অমিল ৩৬)
            'lines.*.serials' => ['nullable', 'array', 'max:500'],
            'lines.*.serials.*' => ['string', 'max:64'],
            // ⭐ কাউন্টারে পাঠান — রাখা বিলই, কেবল কে আর কখন পাঠালেন ([[CounterFeatures]] `to_counter`, ১৮ ডিসেম্বর ২০২৬)
            'to_counter' => ['nullable', 'boolean'],
            // ⭐ পাইকারি বিক্রি — রাখা বিলেও একই দামের ভিত্তি ([[self::wholesaleLines()]])
            'wholesale' => ['nullable', 'boolean'],
        ]);

        $toCounter = (bool) ($data['to_counter'] ?? false)
            && app(CounterFeatures::class)->on('to_counter', $this->featureBranch());

        $data['lines'] = self::wholesaleLines($data);
        $invoice = $this->pos->park($data, $data['lines']);
        $this->keepSaleKind($invoice, (bool) ($data['wholesale'] ?? false));

        if ($toCounter) {
            $invoice->forceFill(['to_counter_at' => now(), 'to_counter_by' => $request->user()?->id])->save();
        }

        return redirect()
            ->route('sales.pos.index', $this->stay())
            ->with('saved', __($toCounter ? 'sales::counter.tc_sent' : 'sales::message.pos_parked', ['no' => $invoice->document_no]));
    }

    /**
     * ধরে রাখা বিলটা আবার কাউন্টারে তোলা।
     *
     * তোলার পর ওটা আর অপেক্ষমাণ তালিকায় থাকে না — নাহলে একই বিল দুই
     * কাউন্টারে একসাথে তোলা যেত, আর একজন নিশ্চিত করার পর অন্যজন খালি
     * পর্দা নিয়ে বসে থাকতেন।
     */
    public function resume(Request $request, SalesInvoice $invoice): RedirectResponse
    {
        /*
         * অন্য কোম্পানির বিল এখানে পৌঁছায়ই না — SalesInvoice-এ কোম্পানির
         * গ্লোবাল স্কোপ আছে, তাই রুট-বাইন্ডিংই ৪০৪ দেয়। তবু ধরে নেওয়া
         * হয় না; স্কোপটা কোনোদিন সরলে এই লাইনটাই শেষ পাহারা।
         */
        abort_unless((int) $invoice->company_id === CompanyContext::id(), 404);

        $resumed = $this->pos->resume($invoice);

        return redirect()
            ->route('sales.pos.index', $this->stay(['resume' => $resumed->id]))
            ->with('saved', __('sales::message.pos_resumed', ['no' => $resumed->document_no]));
    }

    /**
     * বারকোড দিয়ে একটা পণ্য — স্ক্যানার এখানেই আসে।
     *
     * পাতার সাথে পাঠানো তালিকায় না পেলে তখনই কেবল সার্ভারে আসা হয়, তাই
     * স্বাভাবিক অবস্থায় এই রুটটা কখনো ডাকা হয় না।
     */
    /**
     * নম্বর ধরে বিলটা — কাউন্টারে ফেরত নেওয়ার জন্য।
     *
     * সারিগুলোর সাথে "আগে কত ফেরত গেছে" পাঠানো হয়, কারণ একই বিল থেকে
     * দ্বিতীয়বার ফেরত নিতে গেলে ক্যাশিয়ারকে জানতে হয় আর কতটুকু বাকি।
     * না জানালে তিনি পুরোটা টাইপ করতেন, আর সেবাটা আটকে দিত — ক্রেতার
     * সামনে দাঁড়িয়ে।
     */
    /**
     * ⭐ অনুমোদনের অপেক্ষায় ঝোলা বিল — এখন কী অবস্থা (নমুনা v2 অমিল ৯৪, মালিক ১৭ ডিসেম্বর ২০২৬)।
     *
     * ⓘ কাউন্টার কয়েক সেকেন্ড পরপর দেখে: `waiting` (কার কাছে), `rejected` (ফেরত), `done` (শেষ সইয়ের পর বিল নিজেই পাকা —
     *   [[FinishTheHeldSaleOnTheLastSignature]]), `ready` (সই পূর্ণ, পাকা হওয়ার অপেক্ষা), `none` (অপেক্ষার কিছু নেই)।
     * ⛔ কেবল পড়া — কিছু বদলায় না। বিল কোম্পানি আর শাখার দেয়ালের ভিতরে না হলে রুট-বাইন্ডিংই ৪০৪।
     */
    public function approvalState(SalesInvoice $invoice): JsonResponse
    {
        abort_unless((int) $invoice->company_id === CompanyContext::id(), 404);

        if ($invoice->status !== DocumentStatus::DRAFT) {
            return response()->json(['state' => 'done', 'no' => $invoice->document_no, 'text' => __('sales::counter.approval_done', ['no' => $invoice->document_no])]);
        }

        $finisher = app(HeldCounterSaleFinisher::class);
        $ready = $finisher->readiness($invoice);

        /*
         * ⛔ ছাড়ের সইয়ে ঝোলা বিলে চালানই হয়নি (ছাড়ের পাহারা নিশ্চিতের আগে, [[PosService::checkout()]]), আর `readiness()` কেবল
         *   চালান-খসড়া থাকা বিল দেখে — তাই অপেক্ষা আর ফেরত দুটোই "none" পড়ত (Mac fa20)। চালান না থাকলে অবস্থা সরাসরি সই থেকে।
         */
        if ($ready['state'] === HeldCounterSaleFinisher::NOT_HELD) {
            $latest = collect($finisher->latestApprovals($invoice));
            if ($latest->contains(fn ($a) => $a->status === Approval::PENDING)) {
                $ready = ['state' => HeldCounterSaleFinisher::WAITING, 'reason' => __('sales::auto_finish.waiting')];
            } elseif ($latest->contains(fn ($a) => $a->status !== Approval::APPROVED)) {
                $ready = ['state' => HeldCounterSaleFinisher::REJECTED, 'reason' => __('sales::auto_finish.rejected')];
            } elseif ($latest->isNotEmpty()) {
                $ready = ['state' => HeldCounterSaleFinisher::FINISHED, 'reason' => ''];
            }
        }

        $state = match ($ready['state']) {
            HeldCounterSaleFinisher::WAITING => 'waiting',
            HeldCounterSaleFinisher::REJECTED => 'rejected',
            HeldCounterSaleFinisher::FINISHED => 'ready',
            default => 'none',
        };

        // ⓘ কার কাছে আছে — নাম কেবল; ফোন নম্বর বা ইমেইল কাউন্টারে যায় না
        $signers = [];
        if ($state === 'waiting') {
            $engine = app(ApprovalEngine::class);
            $ids = collect($finisher->latestApprovals($invoice))->where('status', Approval::PENDING)
                ->flatMap(fn ($a) => $engine->signersNow($a))->unique()->values()->all();
            $signers = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereKey($ids)->orderBy('name')->pluck('name')->all();
        }

        return response()->json(['state' => $state, 'no' => $invoice->document_no, 'text' => $ready['reason'], 'signers' => $signers]);
    }

    public function bill(Request $request): JsonResponse
    {
        try {
            $invoice = $this->pos->soldOn(PhoneInput::text($request, 'no'));
        } catch (ValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 404);
        }

        return response()->json([
            'id' => $invoice->id,
            'no' => $invoice->document_no,
            'customer' => $invoice->customer?->name(),
            'date' => $invoice->trx_date->toDateString(),
            'lines' => $invoice->lines->map(fn ($line) => [
                'id' => $line->id,
                'product_id' => $line->product_id,
                'name' => $line->product?->name(),
                /*
                 * দুইটাই একই ছাঁচে।
                 *
                 * `qty` কাঁচা ঢাললে "১ / ১.০০০০" দেখাত, আর পাশের
                 * সংখ্যাটা "১" — একই পর্দায় একই জিনিস দুই চেহারায়।
                 */
                'qty' => Money::quantity((string) $line->qty),
                'returned' => $this->pos->alreadyReturned($line),
                'rate' => Money::format((string) $line->rate, 2),
            ])->all(),
            // ⭐ টাকা কোন পথে এসেছিল আর কত ফেরত যেতে পারে; পিন দিতে পারেন যে মালিকেরা ([[CounterRefunds]])
            'ways' => array_map(fn (array $w) => [
                'method_id' => $w['method_id'],
                'label' => $w['label'],
                'room' => Money::format($w['room'], 2),
                'amount' => '',
                'reference' => '',
            ], app(CounterRefunds::class)->waysOf($invoice)),
            'approvers' => $request->user() !== null ? app(CounterRefunds::class)->approversFor($request->user()) : [],
        ]);
    }

    /**
     * ফেরতটা নেওয়া।
     *
     * ── কেন পুরো পাতা ফেরে, JSON নয় ─────────────────────────────────
     * ফেরতের পর ক্যাশিয়ারের একটা কাগজ লাগে — ক্রেতা ওটা চাইবেনই। পাতা
     * ফিরলে ছাপার লিংকটা সাথেই আসে, আর দ্বিতীয় একটা অনুরোধ লাগে না।
     */
    /**
     * ⭐ পুরনো কেনা (BB-…) — ক্রেতার ফোন কিনে টাকা ড্রয়ার থেকে (মালিক, ১১ ডিসেম্বর ২০২৬; বাকি নিয়ম [[TradeInService]]-এ)।
     */
    public function buyBack(Request $request): RedirectResponse
    {
        $companyId = CompanyContext::id();

        $data = $request->validate([
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'trade_in' => ['required', 'array'],
            'trade_in.product_id' => ['required', 'integer'],
            'trade_in.imei' => ['required', 'string', 'max:80'],
            'trade_in.imei2' => ['nullable', 'string', 'max:80'],
            'trade_in.grade_id' => ['required', 'integer'],
            'trade_in.price' => ['required', 'regex:/^\d{1,12}(\.\d{1,4})?$/'],
            // ⭐ আগে বেচে যাওয়া মানুষের রাখা NID — ঘর খালি, নম্বর সার্ভার বসায় ([[TradeInService::withKeptNid()]])
            'trade_in.nid' => ['nullable', 'required_unless:trade_in.nid_kept,1', 'string', 'max:30'],
            'trade_in.nid_kept' => ['nullable', 'boolean'],
            'trade_in.declared' => ['nullable', 'boolean'],
            'trade_in.data_wiped' => ['nullable', 'boolean'],
            'trade_in.neir_checked' => ['nullable', 'boolean'],
            'trade_in.accessories' => ['nullable', 'string', 'max:300'],
            'trade_in.approver_id' => ['nullable', 'integer'],
            'trade_in.approver_pin' => ['nullable', 'string', 'max:12'],
            // ⭐ PIN-এর বদলে ম্যানেজারের মোবাইলে ([[TradeInService::waitForThePhone()]])
            'trade_in.ask_phone' => ['nullable', 'boolean'],
            // ⭐ নমুনা s4 (১৮ ডিসেম্বর ২০২৬) — এখানে শুধু আকার; কোনটা লাগবেই, তা পরিচয়ের নিয়মের পরে
            //   [[TradeInService::assertBuyBackEvidence()]]-এ, যাতে আগের ভুলগুলো (খুচরা ক্রেতা, NID, PIN) আগের মতোই আগে ধরা পড়ে
            'trade_in.asked_price' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,4})?$/'],
            'trade_in.checks' => ['nullable', 'array'],
            'trade_in.checks.*' => ['nullable', 'string', 'max:10'],
            'trade_in.pay_by' => ['nullable', Rule::in(TradeIn::PAY_WAYS)],
            'trade_in.pay_method_id' => ['nullable', 'integer'],
            'trade_in.pay_ref' => ['nullable', 'string', 'max:60'],
            'photos' => ['nullable', 'array'],
            'photos.*' => ['nullable', 'file', 'max:10240'],
        ]);

        $photos = array_intersect_key((array) $request->file('photos', []), array_flip(TradeIn::PHOTOS));
        $trade = $this->pos->buyBack($data, $photos);

        if ($trade->status === TradeIn::WAITING) {
            return redirect()
                ->route('sales.pos.index', $this->stay(['mode' => 'buy', 'buy_wait' => (int) $trade->id]))
                ->with('status', __('sales::trade_in.waiting_sent', ['no' => $trade->document_no]));
        }

        return $this->bought($trade);
    }

    /**
     * ⭐ ম্যানেজারের মোবাইলে পাঠানো পুরনো কেনা — এখন কী অবস্থা (বিলের [[approvalState()]]-এর একই আকার)।
     * ⛔ কেবল পড়া — কিছু বদলায় না। কাগজ কোম্পানি আর শাখার দেয়ালের ভিতরে না হলে ৪০৪।
     */
    public function buyApprovalState(int $trade): JsonResponse
    {
        $trade = TradeIn::query()->where('kind', TradeIn::KIND_BUY_BACK)->findOrFail($trade);
        abort_unless((int) $trade->company_id === CompanyContext::id(), 404);

        if ($trade->status !== TradeIn::WAITING) {
            return response()->json([
                'state' => $trade->status === TradeIn::DONE ? 'done' : 'rejected',
                'no' => $trade->document_no,
                'text' => $trade->status === TradeIn::DONE
                    ? __('sales::counter.approval_done', ['no' => $trade->document_no])
                    : __('sales::trade_in.refused', ['no' => $trade->document_no]),
                'signers' => [],
            ]);
        }

        $engine = app(ApprovalEngine::class);
        $approval = $engine->latestFor($trade, TradeInService::APPROVAL_ACTION);
        $state = match ($approval?->status) {
            Approval::APPROVED => 'ready',
            Approval::REJECTED, Approval::CANCELLED, Approval::RETURNED => 'rejected',
            Approval::PENDING => 'waiting',
            default => 'none',
        };

        // ⓘ কার কাছে আছে — নাম কেবল; ফোন নম্বর বা ইমেইল কাউন্টারে যায় না
        $signers = $state === 'waiting' && $approval !== null
            ? User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereKey($engine->signersNow($approval))->orderBy('name')->pluck('name')->all()
            : [];

        return response()->json([
            'state' => $state,
            'no' => $trade->document_no,
            'text' => $state === 'rejected' ? __('sales::trade_in.refused', ['no' => $trade->document_no]) : '',
            'signers' => $signers,
        ]);
    }

    /**
     * ⭐ সই এল — কাউন্টার শেষ করে: পিস QC-তে, খাতা, বিক্রেতাকে টাকা ([[TradeInService::finishWaiting()]]); ফেরানো হলে বাতিল।
     */
    public function buyFinish(int $trade): RedirectResponse
    {
        $trade = TradeIn::query()->where('kind', TradeIn::KIND_BUY_BACK)->findOrFail($trade);
        abort_unless((int) $trade->company_id === CompanyContext::id(), 404);

        $trade = app(TradeInService::class)->finishWaiting($trade);

        if ($trade->status === TradeIn::CANCELLED) {
            return redirect()->route('sales.pos.index', $this->stay())
                ->with('status', __('sales::trade_in.refused', ['no' => $trade->document_no]));
        }

        return $this->bought($trade);
    }

    private function bought(TradeIn $trade): RedirectResponse
    {
        return redirect()
            ->route('sales.pos.index', $this->stay())
            ->with('status', in_array($trade->pay_by, [null, 'cash'], true)
                ? __('sales::trade_in.bought', ['no' => $trade->document_no, 'amount' => Money::format((string) $trade->price, 2)])
                : __('sales::trade_in.bought_by', [
                    'no' => $trade->document_no,
                    'amount' => Money::format((string) $trade->price, 2),
                    'way' => __('sales::trade_in.pay_way.'.$trade->pay_by),
                ]));
    }

    public function takeBack(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'document_no' => ['required', 'string'],
            'warehouse_id' => ['nullable', 'integer'],
            'reason_code_id' => ['nullable', 'integer'],
            'refund' => ['nullable', 'boolean'],
            // ⭐ টাকার পথ আর অনুমোদন (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬; [[CounterRefunds]])
            'refund_mode' => ['nullable', 'string', 'in:way,credit,none'],
            'refund_parts' => ['nullable', 'array', 'max:10'],
            'refund_parts.*.method_id' => ['nullable', 'integer'],
            'refund_parts.*.amount' => ['nullable', 'numeric', 'min:0'],
            'refund_parts.*.reference' => ['nullable', 'string', 'max:100'],
            'approver_id' => ['nullable', 'integer'],
            'approver_pin' => ['nullable', 'string', 'regex:/^[0-9]{4,8}$/'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'min:0.0001'],
            'lines.*.sales_invoice_line_id' => ['nullable', 'integer'],
            // ⭐ কোন পিস ফিরল — বিলে পিস বেরোলে বাধ্যতামূলক ([[ReturnedPieces]])
            'lines.*.serials' => ['nullable', 'array', 'max:200'],
            'lines.*.serials.*' => ['string', 'max:80'],
        ]);

        $result = $this->pos->takeBack($data, $data['lines']);

        // ⓘ টাকা মালিকের অনুমোদনের অপেক্ষায় থাকলে সেটাও বলা — ক্যাশিয়ার জানেন এখনই ড্রয়ার খুলবেন না
        $waiting = $result['counter_refund']?->isWaiting() ?? false;

        return redirect()
            ->route('sales.pos.index', $this->stay())
            ->with('status', __('sales::message.pos_returned', [
                'no' => $result['return']->document_no,
                'amount' => Money::format((string) $result['return']->total, 2),
            ]).($waiting ? ' · '.__('sales::refund.waiting_note', ['amount' => Money::format((string) $result['counter_refund']->amount)]) : ''));
    }

    /**
     * ⭐ কার্টের সারিতে কোন অফার খাটে — পর্দার "অফারে" চিপ (কেবল দেখানো; বসে বিল পাকা হওয়ার সময়, [[CounterOffers]])।
     */
    public function offers(Request $request, CounterOffers $offers): JsonResponse
    {
        $companyId = CompanyContext::id();

        $data = $request->validate([
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'lines' => ['required', 'array', 'max:200'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.rate' => ['required', 'numeric', 'gt:0'],
            'lines.*.discount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $customer = filled($data['customer_id'] ?? null) ? Customer::query()->inViewedBranch()->find((int) $data['customer_id']) : null;
        $lines = array_map(fn (array $l) => [
            'product_id' => (int) $l['product_id'],
            'qty' => Money::of($l['qty']),
            'rate' => Money::of($l['rate']),
            'discount' => Money::of($l['discount'] ?? '0'),
        ], array_values($data['lines']));

        $warehouseId = filled($data['warehouse_id'] ?? null) ? (int) $data['warehouse_id'] : null;

        return response()->json([
            'lines' => $offers->forScreen($customer, CompanyContext::branchId(), $warehouseId, $lines),
            // ⭐ নমুনার "1,240 পয়েন্ট = ৳124" আর "এই বিলে পয়েন্ট জমবে +164" — নামের ক্রেতার; খুচরায় null
            'points' => $offers->pointsForScreen($customer, CompanyContext::branchId(), $warehouseId, $lines),
            // ⭐ বান্ডল/কম্বো — এই কার্টে কোনগুলো খাটে ([[CounterOffers::bundlesForScreen()]])
            'bundles' => $offers->bundlesForScreen($customer, CompanyContext::branchId(), $warehouseId, $lines),
        ]);
    }

    /**
     * ⭐ F7 — কুপনের কোড কোন সারিতে কত খাটে (কেবল দেখানো; খাটে বিল পাকা হওয়ার সময়, [[CounterOffers]])।
     */
    public function coupon(Request $request, CounterOffers $offers): JsonResponse
    {
        $companyId = CompanyContext::id();

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('inv_warehouses', 'id')->where('company_id', $companyId)],
            'lines' => ['required', 'array', 'max:200'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'gt:0'],
            'lines.*.rate' => ['required', 'numeric', 'gt:0'],
        ]);

        $customer = filled($data['customer_id'] ?? null) ? Customer::query()->inViewedBranch()->find((int) $data['customer_id']) : null;
        $lines = array_map(fn (array $l) => [
            'product_id' => (int) $l['product_id'],
            'qty' => Money::of($l['qty']),
            'rate' => Money::of($l['rate']),
        ], array_values($data['lines']));

        $found = $offers->couponForScreen($data['code'], $customer, CompanyContext::branchId(), filled($data['warehouse_id'] ?? null) ? (int) $data['warehouse_id'] : null, $lines);

        if ($found === null) {
            return response()->json(['message' => __('sales::offers.coupon_unknown', ['code' => $data['code']])], 422);
        }

        return response()->json($found);
    }

    /**
     * ⭐ এই বিলের বাংলা QR (ধাপ খ) — পদ্ধতিতে রাখা ব্যাংকের স্থির QR-এ অঙ্ক আর বিল নম্বর বসিয়ে; গ্রাহক স্ক্যান করলে অঙ্ক
     *   আর বিল নম্বর নিজেই বসে থাকে, হাতে টাইপ করতে হয় না।
     *
     * ⓘ কিছু লেখে না, তাই GET। টাকা নেওয়া হয় পরে, আগের মতো — পদ্ধতি + reference (ব্যাংকের লেনদেন নম্বর) দিয়ে।
     */
    public function billQr(Request $request): JsonResponse
    {
        $data = $request->validate([
            'payment_method_id' => ['required', 'integer'],
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'bill_no' => ['required', 'string', 'max:25'],
        ]);

        $method = PaymentMethod::query()->active()->find((int) $data['payment_method_id']);

        if ($method === null) {
            return response()->json(['message' => __('sales::bangla_qr.unknown_method')], 422);
        }

        try {
            $payload = $method->billQr($data['amount'], $data['bill_no']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => __('sales::'.$e->getMessage())], 422);
        }

        return response()->json([
            'payload' => $payload,
            // ⓘ সার্ভারে আঁকা SVG, <img>-এর data: ঠিকানা ([[CustomerDisplayController::state()]]-এর একই পথ) — x-html নয়, বাইরের লাইব্রেরি নয়
            'src' => 'data:image/svg+xml;base64,'.base64_encode(QrCode::svg($payload, 6, 4)),
            'amount' => BanglaQr::amountOf($payload),
            'bill_no' => BanglaQr::billNoOf($payload),
        ]);
    }

    /** ⭐ কাউন্টারে কার্ডের নম্বরে ব্যালান্স — কেবল পড়ে ([[GiftCardService]]) */
    public function giftCard(Request $request): JsonResponse
    {
        // ⛔ গোপন কোড না মিললে ব্যালান্সও নয়; ৫ বার ভুলে ১৫ মিনিট তালা — Pos-এর ভিতরে ([[CounterGiftCards]], fc20)
        return response()->json(app(CounterGiftCards::class)->counterBalance(PhoneInput::posted($request, 'code', ''), PhoneInput::posted($request, 'pin', '')));
    }

    /** ⓘ এক দরজা, দুই কাজ: গ্রাহকের পয়েন্ট ভাঙানো ([[PointsOtp]]) বা পুরনো ফোনের বিক্রেতা ([[SellerOtp]]) — কোডের চাবি আলাদা */
    private function counterCode(Request $request): CounterCode
    {
        return PhoneInput::posted($request, 'purpose', '') === 'seller' ? app(SellerOtp::class) : app(PointsOtp::class);
    }

    /** ⭐ কোড পাঠানো — গ্রাহকের খাতার নম্বরে ([[CounterCode]]) */
    public function pointsOtp(Request $request): JsonResponse
    {
        $data = $request->validate(['customer_id' => ['required', 'integer'], 'phone' => ['required', 'string', 'max:20']]);
        // ⛔ কেবল এই শাখার গ্রাহক — অন্য শাখার খাতার নম্বরে কোড যায় না (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬)
        $customer = Customer::query()->inViewedBranch()->findOrFail((int) $data['customer_id']);
        $code = $this->counterCode($request);
        $code->send($customer, (int) $request->user()->id, (string) $data['phone']);

        return response()->json(['ok' => true, 'message' => __($code instanceof SellerOtp ? 'sales::counter.buy_otp_sent' : 'sales::counter.pts_otp_sent')]);
    }

    /** ⭐ কোড মেলানো — মিললে ৩০ মিনিট এই ক্যাশিয়ার এই গ্রাহকের কাজটা করতে পারেন */
    public function pointsVerify(Request $request): JsonResponse
    {
        $data = $request->validate(['customer_id' => ['required', 'integer'], 'code' => ['required', 'string', 'max:6']]);
        $customer = Customer::query()->inViewedBranch()->findOrFail((int) $data['customer_id']);
        $code = $this->counterCode($request);
        $ok = $code->verify($customer, (int) $request->user()->id, (string) $data['code']);
        $good = $code instanceof SellerOtp ? 'sales::counter.buy_otp_ok' : 'sales::counter.pts_otp_ok';

        return response()->json(['ok' => $ok, 'message' => __($ok ? $good : 'sales::counter.pts_otp_bad')]);
    }

    /**
     * ⭐ কাউন্টারের "আছি" — সেশন জাগিয়ে রাখে আর এখনকার CSRF চাবি দেয় (পর্দা সারাদিন খোলা থাকে, সেশন ১২০ মিনিটে ফুরায়)।
     */
    /**
     * ⭐ পাতা খোলার পরে বানানো, বদলানো বা নতুন মজুদ আসা পণ্য — কাউন্টারের তালিকায় জুড়তে (মালিক, ২১ ডিসেম্বর ২০২৬: অন্য ট্যাবে বানানো
     *   পণ্য রিফ্রেশ ছাড়া খোঁজায় আসত না)। সারির গড়ন হুবহু [[catalogue()]]-এর; শূন্য মজুদের পণ্য আগের মতোই আসে না।
     */
    public function fresh(Request $request): JsonResponse
    {
        $since = Carbon::createFromTimestamp(max(0, (int) $request->query('since', 0)))->subMinute();
        $ids = Product::query()->soldInViewedBranch()->where('updated_at', '>=', $since)->limit(500)->pluck('id')
            ->merge(DB::table('inv_stock_movements')->where('company_id', CompanyContext::id())->where('created_at', '>=', $since)
                ->distinct()->limit(500)->pluck('product_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();

        return response()->json([
            'catalogue' => $ids === [] ? [] : collect($this->catalogue($this->warehouse($request), $ids))->values()->all(),
            'now' => now()->getTimestamp(),
        ]);
    }

    /** ⓘ দোকানের কম্পিউটারে পরিশোধের পরের অপেক্ষা — কেবল মিলিসেকেন্ডের সংখ্যা লগে, কিছু জমা হয় না ([[pos.js]] reportPayTiming) */
    public function timing(Request $request): JsonResponse
    {
        $ms = ['nullable', 'integer', 'min:0', 'max:600000'];
        $data = $request->validate(['total' => $ms, 'alive' => $ms, 'ttfb' => $ms, 'download' => $ms, 'dom' => $ms, 'load' => $ms, 'redirect' => $ms]);
        Log::channel('timing')->info('counter.timing', $data + ['company' => CompanyContext::id(), 'user' => $request->user()?->id]);

        return response()->json(['ok' => true]);
    }

    public function alive(Request $request): JsonResponse
    {
        return response()->json(['csrf' => $request->session()->token()]);
    }

    public function lookup(Request $request, PackBarcode $barcodes): JsonResponse
    {
        $raw = trim(PhoneInput::text($request, 'code'));

        if ($raw === '') {
            return response()->json(null, 404);
        }

        /*
         * ২ডি বারকোড হলে আগে ভেঙে নেওয়া।
         *
         * ── এটা না থাকলে যা হত ──────────────────────────────────────
         * ওষুধের কার্টনের GS1 DataMatrix স্ক্যান করলে স্ক্যানার পাঠায়
         * পুরো element string — GTIN, মেয়াদ আর লট একসাথে, মাঝে
         * বিভাজক। ওই গোটা স্ট্রিংটা `barcode` কলামে খুঁজলে কোনোদিন
         * কিছু মিলত না, আর ক্যাশিয়ার ভাবতেন পণ্যটা তালিকায় নেই —
         * অথচ ওটা সামনেই আছে।
         *
         * সাধারণ ১ডি বারকোড (EAN-১৩) হুবহু আগের মতোই চলে: read()
         * ওটাকে GS1 নয় বলে চেনায়, আর কোডটা যেমন ছিল তেমনই থাকে।
         */
        /*
         * পড়া না গেলে কাঁচা কোডটাই খোঁজা হয় — অনুরোধ ভাঙা হয় না।
         *
         * read() অচেনা AI পেলে ব্যতিক্রম ছোঁড়ে, আর সেটা ঠিক: মজুদের
         * পর্দায় কেউ হাতে বারকোড বসালে তাঁকে জানানো দরকার লেখাটা
         * বেঠিক। কিন্তু কাউন্টারে প্রশ্নটা আলাদা — "এই কোডে কোনো পণ্য
         * আছে?" — আর সেখানে অপাঠ্য কোডের সৎ উত্তর "নেই", ৪২২ নয়।
         *
         * ব্যতিক্রম যেতে দিলে আরো খারাপ হত: এই রুটটা `api/*`-এ নয়, তাই
         * Laravel JSON নয়, রিডাইরেক্ট বানাতে যেত — আর ক্যাশিয়ারের
         * পর্দায় স্ক্যানারের একটা এলোমেলো পাঠানো লেখা গোটা কাউন্টার
         * ভেঙে দিত।
         */
        try {
            $parsed = $barcodes->read($raw);
        } catch (ValidationException) {
            $parsed = ['gtin' => null, 'batch_no' => null, 'expiry_date' => null];
        }

        $code = $parsed['gtin'] ?? $raw;

        $product = Product::query()
            ->active()
            ->where(fn ($q) => $q->where('barcode', $code)->orWhere('code', $code))
            // ⛔ মডেলের কোড স্ক্যান করলে "নেই" — বাক্সের (রঙের) বারকোড স্ক্যান করতে হয় ([[Product::scopeNotAColourModel()]])
            ->notAColourModel()
            ->with('unit')
            ->first();

        /*
         * ⭐ ওজনের মেশিনের বারকোড ([[ScaleBarcode]]) — পণ্যের নিজের বারকোডে না মিললে তবেই। পণ্য PLU দিয়ে (`code`, সামনের
         * শূন্যসহ বা ছাড়া), পরিমাণ বারকোডের ওজন — বা দাম ÷ দর। ⓘ দর আসে আগের মতোই দর তালিকা থেকে; বারকোড দর ঠিক করে না।
         */
        /*
         * ⭐ মডেলের কোড স্ক্যান হলে "নেই" নয় — "কোন রং?" (CO, ১২ ডিসেম্বর ২০২৬)। ⛔ "নেই" দেখলে দোকানদার ভাবতেন পণ্যটাই
         *   নেই, অথচ রংগুলো তাকে। ⓘ ৪০৯ আর রঙের সারি (নাম, ফিতার রং, বিক্রয়যোগ্য মজুদ); বাছলে পর্দা রঙের কোডেই আবার খোঁজে।
         */
        if ($product === null) {
            $model = Product::query()->active()
                ->where(fn ($q) => $q->where('barcode', $code)->orWhere('code', $code))
                ->whereHas('variants')
                ->first();

            if ($model !== null) {
                return $this->askForColour($model, $this->warehouse($request));
            }
        }

        $weighed = null;

        if ($product === null && ($weighed = app(ScaleBarcode::class)->read($raw)) !== null) {
            $plu = $weighed['plu'];
            $product = Product::query()
                ->active()
                ->where(fn ($q) => $q->where('code', $plu)->orWhere('code', ltrim($plu, '0')))
                ->notAColourModel()
                ->with('unit')
                ->first();
        }

        /*
         * ⭐ পিসের নম্বর — IMEI-১, IMEI-২ বা সিরিয়াল স্ক্যান হলে সেই পিসের পণ্য, পিসটা সাথে (গ্যাজেট কাউন্টার, মালিকের ok
         *   ১১ ডিসেম্বর ২০২৬)। ⓘ পণ্যের বারকোড আর ওজনের বারকোডের পরে — আগের স্ক্যান যেমন ছিল তেমন। বিক্রিযোগ্য কি না
         *   পর্দা দেখায়; আটকায় বিল পাকার সময় [[SerialNumberService::issue()]]।
         */
        $piece = null;

        if ($product === null) {
            $piece = SerialNumber::query()->inReach()->numbered($raw)->with(['identifiers', 'product.unit'])->first();
            $product = $piece?->product?->is_active ? $piece->product : null;
        }

        if ($product === null) {
            return response()->json(null, 404);
        }

        /*
         * স্ক্যান করা লটটা এই পণ্যের কি না — মিলিয়ে দেখা হয়।
         *
         * না মিললে লটটা পাঠানোই হয় না। ভুল লট কার্টে বসলে FEFO-র
         * সিদ্ধান্ত ছাপিয়ে ভুল বাক্স থেকে মাল বেরোত, আর রিকলের খাতা
         * মিথ্যা হত। মিলল না মানে সাধারণত পণ্যটা এখনো ওই লটে গুদামে
         * ওঠেনি — তখন FEFO নিজের কাজ করবে।
         */
        $batch = $parsed['batch_no'] === null ? null : Batch::query()
            ->where('product_id', $product->id)
            ->where('batch_no', $parsed['batch_no'])
            ->first();

        // ⭐ বাছা গ্রাহকের (`?customer=`, নাহলে হাঁটা খদ্দেরের) দর তালিকার দাম ([[SalesPrice]], ৫ অক্টোবর ২০২৬)
        $rate = (string) app(SalesPrice::class)->for(
            Customer::query()->inViewedBranch()->find((int) ($request->query('customer') ?: $this->settings->get('sales.walkin_customer_id', 0))),
            $product,
        )->price;

        return response()->json([
            'id' => $product->id,
            'code' => $product->code,
            'name' => $product->name(),
            'unit' => $product->unit?->name(),
            'rate' => $rate,

            // ⓘ ওজনের বারকোডে পরিমাণ — ওজন সোজা, দাম হলে দাম ÷ দর (3 দশমিক); সাধারণ স্ক্যানে null (এক পিস)
            'qty' => $weighed === null ? null : ($weighed['kind'] === 'weight'
                ? $weighed['value']
                : (bccomp($rate, '0', 4) > 0 ? bcdiv($weighed['value'], $rate, 3) : null)),
            'barcode' => $product->barcode,

            /*
             * স্ক্যান থেকে পাওয়া লট ও মেয়াদ — পর্দায় দেখানোর জন্য।
             *
             * কার্টে লট বসানো হয় না: কোন লট বেরোবে সেটা FEFO ঠিক করে
             * মাল বেরোনোর মুহূর্তে, আর সেটাই ঠিক। এখানে সংখ্যাগুলো
             * থাকে যাতে ক্যাশিয়ার হাতের প্যাকেটটার সাথে মিলিয়ে নিতে
             * পারেন — বিশেষত মেয়াদটা।
             */
            'scanned_batch' => $batch?->batch_no,

            // মাস/বছর — প্যাকেটের গায়ে যেভাবে ছাপা থাকে, দিন ছাড়া
            'scanned_expiry' => $parsed['expiry_date']?->format('m/Y'),
            'batch_known' => $parsed['batch_no'] !== null && $batch !== null,

            // ⭐ নম্বর-রাখা পণ্য, আর স্ক্যানটা কোনো পিসের নম্বর হলে সেই পিস ([[pieceFacts()]])
            'serial' => (bool) $product->track_serial,
            'piece' => $piece === null ? null : $this->pieceFacts($piece),
            'vat' => $this->vatOutside($product),

            // ⭐ মজুদের বেশি বিলে উঠবে না (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — কাউন্টার-গুদামের বিক্রয়যোগ্য মজুদ; সেবা পণ্যে সীমা নেই
            'available' => $product->isService() ? null : $this->recipes->sellableQty(
                (int) $product->id,
                app(StockService::class)->availableQty($product, $this->warehouse($request)),
                $this->warehouse($request)?->id,
            ),
            'service' => $product->isService(),
            // ⭐ পাইকারি দর (MRG ২০ ডিসেম্বর ২০২৬) — খালি হলে null, পাইকারি বিক্রিতে তখন সাধারণ দাম
            'wsale' => self::wholesaleOf($product),
        ]);
    }

    /**
     * ⭐ Alt+I "পিস বাছুন" — এই পণ্যের এই গুদামের পিসগুলো, পুরনোটা আগে (FIFO; মালিকের ok করা নমুনা, ১১ ডিসেম্বর ২০২৬)।
     *   বিক্রিযোগ্য কেবল মজুদে থাকা পিস; QC বাকি বা মেরামতের পিস তালিকায় থাকে, ধূসর — ক্যাশিয়ার যেন জানেন ওটা কেন নয়।
     *   ⓘ কেবল পড়া; কোন পিস বেরোবে তার পাহারা বিল পাকার সময় [[SerialNumberService::issue()]]-এ, তালাসহ।
     */
    public function pieces(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'warehouse_id' => ['nullable', 'integer'],
        ]);

        $pieces = SerialNumber::query()->inReach()
            ->where('product_id', (int) $data['product_id'])
            ->whereIn('status', [SerialNumber::IN_STOCK, SerialNumber::IN_QC, SerialNumber::IN_REPAIR])
            ->when(filled($data['warehouse_id'] ?? null), fn ($q) => $q->where(fn ($w) => $w
                ->where('warehouse_id', (int) $data['warehouse_id'])->orWhereNull('warehouse_id')))
            ->with('identifiers')
            ->orderByRaw('received_on IS NULL')->orderBy('received_on')->orderBy('id')
            ->limit(200)
            ->get();

        // ⭐ রাখা বিলের পিস — হলুদ "অন্য বিলে রাখা (#বিল)", বেচা যায় না (নমুনা v2 অমিল ৩৬)
        $held = $this->pos->heldOn($pieces->map(fn (SerialNumber $p) => (string) $p->serial_no)->all());

        return response()->json($pieces->map(fn (SerialNumber $piece) => $this->pieceFacts($piece, $held[mb_strtoupper((string) $piece->serial_no)] ?? null))->values());
    }

    /**
     * ⭐ টাকার ছয় বোতাম (মালিক, ১১ ডিসেম্বর ২০২৬ রাত): নগদ · কার্ড · MFS · ব্যাংক ট্রান্সফার · বাকি · EMI।
     *
     * ⓘ উপায়গুলো কোম্পানির নিজের সারি ([[PaymentMethod]]) — কোন সারি কোন বোতামে, তা এখানে একবার:
     *   MFS = ধরন mfs (বিকাশ/নগদ/রকেট — বোতাম চাপার পরে বাছা); কার্ড = ধরন bank যার কোড/নামে "card"/"কার্ড";
     *   ব্যাংক ট্রান্সফার = বাকি bank। ⛔ নগদ-ধরন বাদ ([[PaymentMethod::isCashKind()]]) — "নগদ" বোতাম একবারই।
     *   চেক কাউন্টারের ছয়ে নেই। যে বোতামের সারি নেই সে চাপা যায় না ("শীঘ্রই"/সেটিংসে যোগ করুন)।
     *
     * @param  Collection<int, PaymentMethod>  $methods
     * @return Collection<int, array{id: int, needs_reference: bool, label: string, group: string}>
     */
    public static function tenderButtons(Collection $methods): Collection
    {
        return $methods->reject(fn (PaymentMethod $m) => $m->isCashKind())->map(fn (PaymentMethod $m) => [
            'id' => (int) $m->id,
            'needs_reference' => (bool) $m->needs_reference,
            'label' => $m->name(),
            'group' => match (true) {
                $m->kind === 'mfs' => 'mfs',
                $m->kind === 'bank' && preg_match('/card|কার্ড/iu', $m->code.' '.$m->name_en.' '.$m->name_bn) === 1 => 'card',
                $m->kind === 'bank' => 'bank',
                default => 'other',
            },
        ])->values();
    }

    /**
     * ⭐ অন্য শাখার মজুদ — সারির ⋮ → "অন্য শাখার মজুদ" / Alt+S (মালিকের ok করা নমুনা s2b, ১১ ডিসেম্বর ২০২৬)।
     *
     * ⓘ কেবল দেখা, কিছু লেখে না। এই কোম্পানির চালু গুদামগুলো ([[BelongsToCompany]]-এর দেয়াল), প্রতিটায় বিক্রয়যোগ্য মজুদ
     *   ([[StockService::availableSql()]] — মেয়াদ পেরোনো লট বাদ); শূন্য গুদাম বাদ। ⛔ অন্য কোম্পানির মজুদ কখনো আসে না।
     */
    public function elsewhere(Request $request): JsonResponse
    {
        $data = $request->validate(['product_id' => ['required', 'integer']]);
        $product = Product::query()->find((int) $data['product_id']);

        if ($product === null) {
            return response()->json([], 404);
        }

        $here = $this->warehouse($request)?->id;
        $company = CompanyContext::id();

        // ⓘ শাখার দেয়াল তুলে ([[ScopedToUserWarehouse::acrossWarehouses()]]) — কোম্পানির দেয়াল থাকে
        $rows = Warehouse::acrossWarehouses()->active()
            ->with('branch')
            ->select('inv_warehouses.*')
            ->selectSub(DB::table('inv_stock_movements')
                ->selectRaw('COALESCE(SUM('.StockService::availableSql().'), 0)')
                ->whereColumn('warehouse_id', 'inv_warehouses.id')
                ->where('product_id', $product->id)
                ->where('company_id', $company), 'sellable_qty')
            ->orderBy('name_en')
            ->get()
            ->filter(fn (Warehouse $w) => bccomp((string) $w->sellable_qty, '0', 4) > 0)
            ->map(fn (Warehouse $w) => [
                'warehouse_id' => $w->id,
                'warehouse' => $w->name(),
                'branch' => $w->branch?->name() ?? '—',
                'qty' => (string) $w->sellable_qty,
                'here' => $here !== null && (int) $w->id === (int) $here,
            ])
            ->values();

        return response()->json($rows);
    }

    /**
     * ⭐ খুঁজে না-পাওয়া পণ্য — এই শাখায় মজুদ শূন্য, তবু আমাদের তালিকায় আছে (অ্যাপোলোর "OOS", মালিক ১৮ ডিসেম্বর ২০২৬)।
     *
     * ⓘ কাউন্টারের তালিকায় শূন্য-মজুদ পণ্য আসে না (মালিক, ২১ সেপ্টেম্বর) — সেটা থাকে। এটা কেবল তখন, যখন
     *   খোঁজায় কিছু মেলেনি: ক্যাশিয়ার জানেন পণ্যটা আছে কিন্তু "স্টকে নেই", আর কোন শাখায় পাওয়া যাবে।
     * ⛔ বিলে যায় না — কেবল দেখায়। সুইচ বন্ধ থাকলে খালি উত্তর ([[CounterFeatures]] `oos`)।
     */
    public function outOfStock(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);

        if (! app(CounterFeatures::class)->on('oos', $this->featureBranch())) {
            return response()->json([]);
        }

        $term = trim($data['q']);
        $like = '%'.addcslashes($term, '%_\\').'%';
        $warehouse = $this->warehouse($request);
        $company = CompanyContext::id();

        $products = Product::query()->soldInViewedBranch()->active()->notAColourModel()
            ->where(fn ($q) => $q->where('code', $term)->orWhere('barcode', $term)
                ->orWhere('name_en', 'like', $like)->orWhere('name_bn', 'like', $like))
            ->select('inv_products.*')
            ->selectSub(DB::table('inv_stock_movements')
                ->selectRaw('COALESCE(SUM('.StockService::availableSql().'), 0)')
                ->whereColumn('product_id', 'inv_products.id')
                ->where('company_id', $company)
                ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id)), 'available_total')
            ->orderBy('name_en')
            ->limit(20)
            ->get()
            ->filter(fn (Product $p) => bccomp($this->sellable($p, $warehouse), '0', 4) <= 0)
            ->take(6)
            ->values();

        if ($products->isEmpty()) {
            return response()->json([]);
        }

        // ⓘ অন্য গুদামের মজুদ — শাখার দেয়াল তুলে, কোম্পানির দেয়াল থাকে ([[elsewhere()]] যেমন)
        $stock = DB::table('inv_stock_movements')
            ->join('inv_warehouses', 'inv_warehouses.id', '=', 'inv_stock_movements.warehouse_id')
            ->where('inv_stock_movements.company_id', $company)
            ->where('inv_warehouses.is_active', true)
            ->whereIn('inv_stock_movements.product_id', $products->pluck('id'))
            ->when($warehouse, fn ($q) => $q->where('inv_stock_movements.warehouse_id', '<>', $warehouse->id))
            ->groupBy('inv_stock_movements.product_id', 'inv_warehouses.branch_id')
            ->selectRaw('inv_stock_movements.product_id, inv_warehouses.branch_id, SUM('.StockService::availableSql('inv_stock_movements.').') as qty')
            ->get()
            ->filter(fn ($r) => bccomp((string) $r->qty, '0', 4) > 0)
            ->groupBy('product_id');

        $branches = Branch::query()->withoutGlobalScopes()->where('company_id', $company)
            ->get()->keyBy('id');

        return response()->json($products->map(fn (Product $p) => [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name(),
            'elsewhere' => ($stock[$p->id] ?? collect())
                ->sort(fn ($a, $b) => bccomp((string) $b->qty, (string) $a->qty, 4))
                ->take(3)
                ->map(fn ($r) => [
                    'branch' => $r->branch_id !== null ? ($branches[$r->branch_id]?->name() ?? '—') : '—',
                    'qty' => str_replace(',', '', Money::quantity((string) $r->qty, 3)),
                ])->values(),
        ]));
    }

    /**
     * একটা পিস পর্দার জন্য — বিলে যায় `number` (খাতার সিরিয়াল; সার্ভার যেকোনো নম্বরেই মেলায়), দেখায় IMEI-১/২।
     *
     * @param  string|null  $heldOn  যে রাখা বিলে পিসটা আছে ([[PosService::heldOn()]])
     * @return array{number: string, imei1: ?string, imei2: ?string, received: ?string, days: ?int, status: string, sellable: bool, label: string, used: bool, grade: ?string, price: ?string, warranty_days: ?int, held_on: ?string}
     */
    private function pieceFacts(SerialNumber $piece, ?string $heldOn = null): array
    {
        $ids = $piece->identifiers->pluck('value', 'kind');

        return [
            'number' => (string) $piece->serial_no,
            'imei1' => $ids[SerialIdentifier::IMEI1] ?? null,
            'imei2' => $ids[SerialIdentifier::IMEI2] ?? null,
            'received' => $piece->received_on?->format('d-m-Y'),
            'days' => $piece->received_on === null ? null : (int) $piece->received_on->diffInDays(now()->startOfDay()),
            'status' => (string) $piece->status,
            'sellable' => $piece->status === SerialNumber::IN_STOCK && $heldOn === null,
            // ⓘ নমুনা-v2 s2: বিক্রি করা যায় এমন পিস "বিক্রিযোগ্য" — মজুদের তালিকার "গুদামে" কাউন্টারে বলা হয় না
            'label' => match (true) {
                $heldOn !== null => __('sales::counter.piece_held_on', ['no' => $heldOn]),
                $piece->status === SerialNumber::IN_STOCK => __('sales::counter.piece_sellable'),
                default => __('inventory::status.serial_'.$piece->status),
            },
            'held_on' => $heldOn,
            // ⭐ পুরনো যন্ত্র — গ্রেড, নিজের দাম, দোকানের ওয়ারেন্টি (দিন); কাউন্টার ঐ দামেই আলাদা সারিতে বসায় (POS তালিকার ৬)
            'used' => $piece->item_condition === SerialNumber::USED,
            'grade' => $piece->item_condition === SerialNumber::USED ? $piece->grade?->name() : null,
            'price' => $piece->item_condition === SerialNumber::USED && $piece->sale_price !== null ? (string) $piece->sale_price : null,
            'warranty_days' => $piece->item_condition === SerialNumber::USED ? $piece->shop_warranty_days : null,
            // ⭐ নমুনা v2 s2 — রং আর পিসের উৎস (কেনা কবে, সরবরাহকারী, GRN/বিল নং) সবুজ নোটে (মালিক, ১৮ ডিসেম্বর ২০২৬)
            'color' => filled($piece->color) ? (string) $piece->color : null,
            'from' => $this->pieceSource($piece),
        ];
    }

    /**
     * পিসটা কোন কেনার কাগজে এসেছিল — সরবরাহকারী আর কাগজের নম্বর; অন্য পথে এলে null।
     *
     * @return array{supplier: string, doc: string}|null
     */
    private function pieceSource(SerialNumber $piece): ?array
    {
        if ($piece->in_source_type === null || $piece->in_source_id === null) {
            return null;
        }
        // ⓘ এক কাগজে অনেক পিস — একবারই খোঁজা; কেনার কাগজ Purchase-এর, চুক্তির ভিতর দিয়ে ([[PieceSources]], fc20)
        $key = $piece->in_source_type.':'.$piece->in_source_id;
        if (! array_key_exists($key, $this->pieceSources)) {
            $this->pieceSources[$key] = app(PieceSources::class)->sourceOf((string) $piece->in_source_type, (int) $piece->in_source_id);
        }

        return $this->pieceSources[$key];
    }

    /** @var array<string, array{supplier: string, doc: string}|null> */
    private array $pieceSources = [];

    /**
     * ⭐ মডেলের রংগুলো — কাউন্টারের "কোন রং?" বাছাইয়ের জন্য ([[Product::scopeNotAColourModel()]])।
     */
    private function askForColour(Product $model, ?Warehouse $warehouse): JsonResponse
    {
        $colours = $model->variants()->active()->get();
        $stock = app(StockService::class);

        return response()->json([
            'message' => ProductVariants::pickAColour($model->setRelation('variants', $colours)),
            'model' => ['id' => $model->id, 'name' => $model->name()],
            'colours' => $colours->map(fn (Product $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'label' => (string) $c->variant_label,
                'swatch' => $c->variant_swatch,
                'available' => self::plainQty($stock->availableQty($c, $warehouse)),
            ])->values()->all(),
        ], 409);
    }

    /** ⓘ "3.0000" → "3", "2.5000" → "2.5" — বাছাইয়ের বোতামে পড়ার মতো */
    private static function plainQty(string $qty): string
    {
        return str_contains($qty, '.') ? rtrim(rtrim($qty, '0'), '.') : $qty;
    }

    /**
     * পর্দার সাথে যাওয়া পণ্যতালিকা — বিক্রয়যোগ্য সংখ্যা সহ।
     *
     * সংখ্যাটা সাব-সিলেক্টে, সারি প্রতি কোয়েরিতে নয় — মজুদের পর্দায় এই
     * ভুলটা একবার করে শোধরানো হয়েছে।
     *
     * @return Collection<int, object>
     */
    /**
     * ⭐ কাউন্টারের গ্রাহক-পপআপের তথ্য, এক ঝাঁকে (প্রতি গ্রাহকে আলাদা প্রশ্ন নয়)।
     *
     * ⓘ পয়েন্ট = খাতার সারির যোগফল (রাতের মেয়াদ-শেষের সারি বাদ দিয়েই আসে); বাকি = খোলা বিলের নিজের বাকি
     *   ([[SalesPartyOpenBills]]-এর একই সূত্র `ownDue()`); শেষ কেনা = পাকা বিলের শেষ তারিখ।
     *
     * @param  Collection<int, Customer>  $customers
     * @return array<string, array{code: string, type: string, points: string, due: string, last: ?string}>
     */
    private function customerFacts($customers): array
    {
        $ids = $customers->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        // ⓘ লয়্যালটির খাতা Promotion-এর — চুক্তির ভিতর দিয়ে ([[SalesOffers::pointsOfMany()]], fc20)
        $points = app(SalesOffers::class)->pointsOfMany(array_map('intval', $ids));
        $last = SalesInvoice::acrossBranches()->whereIn('customer_id', $ids)->whereIn('status', DocumentStatus::POSTED)->whereNull('cancelled_at')
            ->groupBy('customer_id')->selectRaw('customer_id, MAX(trx_date) as last_on')->pluck('last_on', 'customer_id')->all();
        $due = [];
        foreach (SalesInvoice::acrossBranches()->withCollected()->whereIn('customer_id', $ids)->where('status', DocumentStatus::CONFIRMED)->cursor() as $invoice) {
            $own = $invoice->ownDue();
            if (bccomp($own, '0', 4) > 0) {
                $key = (int) $invoice->customer_id;
                $due[$key] = bcadd($due[$key] ?? '0', $own, 4);
            }
        }

        $facts = [];
        foreach ($customers as $c) {
            $facts[(string) $c->id] = [
                'code' => (string) $c->code,
                'type' => (string) ($c->typeName() ?? ''),
                'points' => (string) ($points[$c->id] ?? '0'),
                'due' => $due[$c->id] ?? '0',
                'last' => isset($last[$c->id]) ? Carbon::parse($last[$c->id])->toDateString() : null,
            ];
        }

        return $facts;
    }

    /**
     * ⭐ নম্বর-রাখা পণ্যের নম্বরের ধরন — পিসগুলোর নম্বর দেখে: IMEI-২ আছে = imei2, কেবল IMEI-১ = imei1, নইলে serial।
     * ⓘ এক কোয়েরিতে সব পণ্যের; পণ্যে আলাদা ঘর নেই, তাই পিস থেকেই (নমুনা s1b-র "IMEI ×2 / সিরিয়াল" ট্যাগ)।
     *
     * @return array<int, string>
     */
    /**
     * ⭐ কাউন্টারের "নিজের ঘর" (নমুনা s6): পদ ও কর্মী নম্বর (HR থাকলে), মোবাইল, শেষ প্রবেশ, আর আজ এই ক্যাশিয়ারের কয়টা বিল কত টাকার।
     * ⓘ কেবল দেখানো — নিজের বিলই গোনে (তৈরি করেছেন যিনি), খসড়া আর রাখা বিল বাদ।
     *
     * @return array{role: string, code: string, mobile: string, login: string, bills: int, total: string}
     */
    private function meFacts(User $user): array
    {
        // ⓘ পদ আর কর্মী নম্বর HR-এর — চুক্তির ভিতর দিয়ে; HR বন্ধ থাকলে ফাঁকা ([[KnowsAUsersEmployee::badgeOf()]], fc20)
        $badge = app(KnowsAUsersEmployee::class)->badgeOf((int) $user->id);
        $today = SalesInvoice::query()->where('created_by', $user->id)
            // ⓘ বাতিল বিল আজকের হিসাব আর ABV-র গড়ে ঢোকে না (abos-64-এর পর্যালোচনা, ১৮ ডিসেম্বর ২০২৬)
            ->whereIn('status', DocumentStatus::POSTED)->whereNull('cancelled_at')->whereNull('parked_at')
            ->where('trx_date', now()->toDateString())
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(total), 0) as t')->first();

        return [
            'role' => $badge['role'],
            'code' => $badge['code'],
            'mobile' => (string) ($user->mobile ?? ''),
            'login' => $user->last_login_at?->format('H:i') ?? '',
            'bills' => (int) ($today->n ?? 0),
            'total' => (string) ($today->t ?? '0'),
        ];
    }

    /**
     * ⭐ পুরনো-জোড়া পণ্যের মজুদে থাকা পিসগুলোর গ্রেড-কোড (A, B …), ক্রম ধরে — পপআপের "পুরনো · গ্রেড B" (নমুনা v2 s1b)।
     * ⓘ গ্রেড পিসের, পণ্যের নয় ([[SerialNumber::grade()]]); একাধিক হলে "A/B"।
     *
     * @param  Collection<int, Product>  $rows
     * @return array<int, list<string>>
     */
    private function usedGrades(Collection $rows, ?Warehouse $warehouse): array
    {
        $ids = $rows->filter(fn ($p) => $p->used_twin_of !== null)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return [];
        }

        $grades = [];
        DB::table('inv_serial_numbers as s')
            ->join('inv_used_grades as g', 'g.id', '=', 's.grade_id')
            ->where('s.company_id', CompanyContext::id())
            ->whereIn('s.product_id', $ids)
            ->where('s.status', SerialNumber::IN_STOCK)
            ->where('s.item_condition', SerialNumber::USED)
            ->when($warehouse, fn ($q) => $q->where(fn ($w) => $w->whereNull('s.warehouse_id')->orWhere('s.warehouse_id', $warehouse->id)))
            ->select('s.product_id', 'g.code', 'g.sort')->distinct()
            ->orderBy('g.sort')
            ->get()
            ->each(function ($r) use (&$grades): void {
                $grades[(int) $r->product_id][] = (string) $r->code;
            });

        return $grades;
    }

    private function serialKinds(Collection $rows): array
    {
        $ids = $rows->filter(fn ($p) => (bool) $p->track_serial)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return [];
        }

        return DB::table('inv_serial_identifiers as i')
            ->join('inv_serial_numbers as s', 's.id', '=', 'i.serial_number_id')
            ->where('s.company_id', CompanyContext::id())
            ->whereIn('s.product_id', $ids)
            ->groupBy('s.product_id')
            ->selectRaw("s.product_id, MAX(CASE WHEN i.kind = 'IMEI2' THEN 1 ELSE 0 END) AS i2, MAX(CASE WHEN i.kind = 'IMEI1' THEN 1 ELSE 0 END) AS i1")
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->product_id => (int) $r->i2 === 1 ? 'imei2' : ((int) $r->i1 === 1 ? 'imei1' : 'serial')])
            ->all();
    }

    private function catalogue(?Warehouse $warehouse, ?array $onlyIds = null)
    {
        $sum = fn (string $column) => DB::table('inv_stock_movements')
            ->selectRaw("COALESCE(SUM({$column}), 0)")
            ->whereColumn('product_id', 'inv_products.id')
            ->where('company_id', CompanyContext::id())
            ->when($warehouse, fn ($q) => $q->where('warehouse_id', $warehouse->id));

        $favourites = $this->favourites();

        /** @var Collection<int, object> $rows */
        $rows = Product::query()->soldInViewedBranch()
            ->active()
            // ⛔ রঙ-আছে মডেল নয়, রঙগুলো আসে ([[Product::scopeNotAColourModel()]])
            ->notAColourModel()
            // ⓘ নতুন/বদলানো কয়েকটা — [[fresh()]]
            ->when($onlyIds !== null, fn ($q) => $q->whereIn('inv_products.id', $onlyIds === [] ? [0] : $onlyIds))
            ->with(['unit', 'categoryRow'])
            ->with(['unit', 'categoryRow', 'brandRow', 'tax'])
            ->select('inv_products.*')
            // ⓘ বিক্রয়যোগ্য মজুদের একটাই সূত্রে — মেয়াদ পেরোনো লট বাদ ([[StockService::availableSql()]], মজুদ M27)
            ->selectSub($sum(StockService::availableSql()), 'available_total')
            // ⭐ কারও জন্য ধরা — "স্টক ১০ · ধরা ২" (মালিক, MRG, ২০ ডিসেম্বর ২০২৬; [[CustomerHolds]]); বিক্রয়যোগ্যের বাইরেই
            ->selectSub($sum("CASE WHEN source_type = '".StockService::CUSTOMER_HOLD."' THEN hold_change ELSE 0 END"), 'kept_total')
            /*
             * ⭐ মজুদ আছে বা রান্না করা যায় — SQL-এই (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)। ⛔ আগে ২,০০০ পণ্য PHP-তে বানিয়ে নিচে ছাঁকত:
             *   MGC-র ৩৯টা মজুদ-আছে পণ্যের জন্য ৬৩০ ms। ⓘ রেসিপির খাবার রাখা হয় (উপকরণে কতটা হয় নিচে কষে, ছাঁকনি আগের মতোই নিচে);
             *   নতুন/বদলানো কয়েকটার ডাকে ([[fresh()]]) ছাঁকনি নেই — শূন্য হয়ে যাওয়াটাও কাউন্টারকে জানাতে হয়।
             */
            ->when($onlyIds === null, function ($q) {
                $cookable = array_map('intval', $this->recipes->productsWithRecipes());
                $q->havingRaw('available_total > 0'.($cookable !== [] ? ' OR inv_products.id IN ('.implode(',', $cookable).')' : ''));
            })
            ->orderBy('name_en')
            ->limit(self::INLINE_CATALOGUE_LIMIT)
            ->get()
            // ⭐ হাঁটা খদ্দেরের দর তালিকার দাম, নাহলে পণ্যের ([[SalesPrice]], ৫ অক্টোবর ২০২৬) — বিলের পাহারা একই গ্রাহক ধরে মাপে
            ->tap(function ($rows) use (&$prices, &$snKinds, &$usedGrades, $warehouse) {
                // ⭐ রেসিপির পণ্য একবারে — বাকিদের বেচার মতো স্টক = নিজের স্টক ([[sellable()]], গভীর অডিট ২১ ডিসেম্বর ২০২৬)
                $this->cookable = $this->recipes->withRecipes($rows->pluck('id')->map(fn ($id) => (int) $id)->all());
                $snKinds = $this->serialKinds($rows);
                $usedGrades = $this->usedGrades($rows, $warehouse);
                $prices = app(SalesPrice::class)->forMany(
                    Customer::query()->inViewedBranch()->find((int) $this->settings->get('sales.walkin_customer_id', 0)),
                    $rows,
                );
            })
            ->map(fn (Product $p) => (object) [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name(),
                'unit' => $p->unit?->name() ?? '',
                // ⓘ নমুনার ভাগের বোতাম (মুদি, পানীয়…) — কাউন্টারের পর্দা ভাগ ধরে ছাঁকে
                'category' => $p->categoryRow?->name() ?? '',
                // ⓘ পণ্যের পপআপের ছাঁকনিতে ব্র্যান্ড (নমুনা s7)
                'brand' => $p->brandRow?->name() ?? '',
                'rate' => $prices[(int) $p->id]->price,
                'barcode' => (string) $p->barcode,
                // ⓘ রং-পণ্য হলে রঙের নাম আর ফিতা — ক্রেতার ডিসপ্লেতে ([[pos-display.js]])
                'colour' => $p->variant_of_id === null ? null : ['name' => (string) $p->variant_label, 'swatch' => $p->variant_swatch],
                // ⭐ প্রতিটা পিসের নিজের নম্বর লাগে (IMEI/সিরিয়াল) — পর্দা পিস বাছতে বলে, নম্বর বাকি থাকলে পরিশোধ বন্ধ
                'serial' => (bool) $p->track_serial,
                // ⭐ পপআপের ধরন-ট্যাগ (নমুনা s1b): IMEI ×2 · IMEI ×1 · সিরিয়াল — পিসের নম্বরের ধরন থেকে; পুরনো-জোড়া পণ্য = "পুরনো"
                'snkind' => $p->track_serial ? ($p->serial_kind === 'serial' ? 'serial' : ($snKinds[(int) $p->id] ?? 'serial')) : null,
                'used' => $p->used_twin_of !== null,
                // ⭐ পুরনো মালের মজুদে থাকা পিসের গ্রেড — পপআপের ট্যাগ "পুরনো · গ্রেড B" (নমুনা v2 s1b/s7)
                'grade' => $p->used_twin_of !== null ? implode('/', $usedGrades[(int) $p->id] ?? []) : '',
                'available' => $this->sellable($p, $warehouse),
                'kept' => $p->isService() || bccomp((string) ($p->kept_total ?? '0'), '0', 4) <= 0 ? null : self::plainQty((string) $p->kept_total),
                'service' => $p->isService(),
                'wsale' => self::wholesaleOf($p),
                'fav' => isset($favourites[(int) $p->id]),
                // ⭐ ওষুধের তথ্য (অ্যাপোলো, ১৮ ডিসেম্বর ২০২৬) — জেনেরিক (১৩), MRP আর ৯০ দিনের মধ্যে বদলালে পুরনোটা (১৫), নিয়ন্ত্রিত (১৪), পাতার মাপ (১৬)
                'generic' => filled($p->generic_name) ? trim($p->generic_name.' '.(string) $p->strength) : '',
                'mrp' => $p->mrp !== null ? (string) $p->mrp : null,
                'old_mrp' => $p->old_mrp !== null && $p->mrp_changed_on !== null && $p->mrp_changed_on->gte(now()->subDays(90)) ? (string) $p->old_mrp : null,
                'rx' => (bool) $p->rx_required,
                'pack' => $p->pack_size !== null ? (int) $p->pack_size : null,
                'vat' => $this->vatOutside($p),
            ])
            /*
             * ⛔ মজুদ শূন্য হলে খোঁজার তালিকায় আসে না — মালিকের নির্দেশ,
             * ২১ সেপ্টেম্বর ২০২৬: *"0 stock products ekhane asbe na"*।
             *
             * ⓘ কাউন্টারে তালিকাটা বেচার জন্য, দেখার জন্য নয়। যে মাল নেই
             * তার সারি বিক্রেতাকে কেবল পেরোতে হয় — আর ডিপোতে শূন্য মজুদের
             * পণ্যই বেশি, তাই শুরুর তিরিশটা সারির পুরোটাই শূন্য দিয়ে ভরা থাকত।
             *
             * ⚠️ ছাঁকনিটা মানচিত্রের **পরে**, SQL-এ নয়। ⓘ কারণ অর্ডারে-রান্না
             * খাবারের নিজের মজুদ শূন্যই থাকে, অথচ উপকরণ দিয়ে চল্লিশ প্লেট
             * হয় ([[RecipeService::sellableQty()]])। ⛔ SQL-এ ছাঁকলে বিরিয়ানি তালিকা
             * থেকেই হারাত, আর সেটা শূন্য দেখানোর চেয়েও খারাপ।
             */
            ->filter(fn (object $p) => bccomp((string) $p->available, '0', 4) > 0)
            ->values();

        return $rows;
    }

    /**
     * এই পণ্যের আর কয়টা বেচা যাবে।
     *
     * ── কেন খাবারের উত্তরটা আলাদা, ২৯ আগস্ট ২০২৬ ─────────────────────
     * অর্ডারে-রান্না খাবারের **নিজের কোনো মজুদ নেই** — বিরিয়ানি রান্না
     * হয় অর্ডার পাওয়ার পর। মেঝে − ধরা − আটকানো কষলে উত্তর সবসময় শূন্য,
     * তাই কাউন্টারে বিরিয়ানির পাশে "০" বসে থাকত যদিও চাল, মাংস ও তেল
     * দিয়ে চল্লিশ প্লেট হয়।
     *
     * ক্যাশিয়ার তখন হয় বেচেন না, নয় সন্দেহ নিয়ে বেচেন — আর দুইটাই
     * খারাপ। উত্তরটা উপকরণ থেকেই আসে ([[RecipeService::portionsPossible()]])।
     *
     * ── কেন হাঁড়ির খাবারে নয় ────────────────────────────────────────
     * সকালে হাঁড়ি চড়ানো হয়েছে, বারো প্লেট হয়েছে, আর সারাদিন ওই বারোটাই
     * বিক্রি হয়। উপকরণ তখন আর প্রশ্ন নয় — ওগুলো সকালেই খরচ হয়ে গেছে।
     * উপকরণ ধরে গুনলে যা রান্নাই হয়নি তা বেচা যেত।
     *
     * ── কেন বিস্কুটের হিসাব ছোঁয়া হয়নি ─────────────────────────────
     * রেসিপির প্রশ্নটা সবার জন্য করলে চারশো পণ্যে চারশোটা কোয়েরি হত,
     * আর যাদের রেসিপি নেই তাদের উত্তরও পাল্টাত না। `consumesOnSale()`
     * একবারেই বলে দেয় প্রশ্নটা প্রাসঙ্গিক কি না।
     */
    /**
     * ⭐ দামের বাইরের ভ্যাটের হার (%) — কাউন্টার মোটে যোগ করে, যাতে পর্দার মোট আর চালানের মোট এক আর রাউন্ডিং সঠিক
     * (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬)। ⓘ দামের ভিতরের ভ্যাট বা ভ্যাট বন্ধ = '0' — মোটে কিছু যোগ হয় না।
     *   হিসাবের নিয়ম বিলেরটাই ([[CalculatesSalesLines::lineFigures()]]): পণ্যের ভ্যাট, সারির নিট দামের ওপর, পয়সায় গোল।
     */
    private function vatOutside(Product $product): string
    {
        $this->vatOn ??= (bool) $this->settings->get('sales.vat_enabled', false);
        $tax = $this->vatOn ? $product->tax : null;

        return $tax !== null && ! $tax->is_inclusive ? (string) $tax->rate : '0';
    }

    private ?bool $vatOn = null;

    /** ⭐ পণ্যের পাইকারি দর — শূন্য বা খালি হলে null ("পাইকারি দর নেই") */
    public static function wholesaleOf(Product $product): ?string
    {
        $price = (string) ($product->wholesale_price ?? '');

        return $price !== '' && bccomp($price, '0', 4) > 0 ? $price : null;
    }

    /** @var array<int, true>|null রেসিপি-আছে পণ্য, কাউন্টারের তালিকা বানানোর সময় একবারে ([[catalogue()]]) */
    private ?array $cookable = null;

    private function sellable(Product $product, ?Warehouse $warehouse): string
    {
        // ⓘ রেসিপি নেই = নিজের স্টক — আলাদা কোয়েরি নয় ([[RecipeBook::withRecipes()]])
        if ($this->cookable !== null && ! isset($this->cookable[(int) $product->id])) {
            return (string) $product->available_total;
        }

        return $this->recipes->sellableQty(
            (int) $product->id,
            (string) $product->available_total,
            $warehouse?->id,
        );
    }

    /**
     * কাউন্টারের সুবিধার সুইচ কোন শাখার ([[CounterFeatures]]) — দেখার একটা শাখা, নইলে কাজের শাখা।
     * ⛔ আগে কেবল দেখার শাখা: সব শাখা দেখেন এমন মালিক বা ম্যানেজারের কাছে সেটা null, তাই শাখায় বন্ধ করা সুইচ
     * (যেমন "স্টক নেই" খোঁজা) কোম্পানির ডিফল্টে চালু থেকে যেত (ম্যাক tg18b, ১৮ ডিসেম্বর ২০২৬)।
     */
    private function featureBranch(): ?int
    {
        return ViewedBranch::one() ?? CompanyContext::branchId();
    }

    private function warehouse(Request $request): ?Warehouse
    {
        $id = $request->integer('warehouse_id');

        return $id > 0
            ? Warehouse::query()->find($id)
            // ⭐ প্রধান না থাকলে শাখার একমাত্র চালু গুদাম ([[Warehouse::defaultInView()]], ৬ অক্টোবর ২০২৬)
            : Warehouse::defaultInView();
    }

    /**
     * বাতিল সারিগুলো বিলের অডিটে — প্রতিটা আলাদা লেখা ("চা 400 গ্রাম × 2 @ ৳230 · 11:39 · গ্রাহক নিলেন না")।
     *
     * ⓘ একই চাবিতে দ্বিতীয়বার জমা ([[PosService::checkout()]] আগের বিলই ফেরায়) — তখন আবার লেখা হয় না।
     *
     * @param  array<int, array<string, mixed>>  $voided
     */
    private function logVoided(SalesInvoice $invoice, array $voided): void
    {
        if ($voided === [] || AuditTrail::query()
            ->forRecord(SalesInvoice::class, (int) $invoice->id)
            ->where('action', 'pos_line_voided')
            ->exists()) {
            return;
        }

        $names = Product::query()
            ->whereIn('id', array_map(fn (array $v): int => (int) $v['product_id'], $voided))
            ->get(['id', 'name_en', 'name_bn'])
            ->mapWithKeys(fn (Product $p): array => [(int) $p->id => $p->name()]);

        foreach ($voided as $v) {
            $invoice->auditAction('pos_line_voided', __('sales::counter.void_log', [
                'product' => $names[(int) $v['product_id']] ?? '#'.$v['product_id'],
                'qty' => rtrim(rtrim(bcadd((string) $v['qty'], '0', 3), '0'), '.'),
                'rate' => Money::format((string) ($v['rate'] ?? '0')),
                'at' => (string) ($v['at'] ?? now()->format('H:i')),
                'reason' => __('sales::counter.void_'.$v['reason']),
            ]).$this->numbersOf($v['serials'] ?? []));
        }
    }

    /**
     * ⭐ বাতিল সারির পিসের নম্বর, লগের শেষে (" · নম্বর: 3569…, 8601…") — নম্বর না থাকলে কিছু নয়।
     */
    private function numbersOf(mixed $serials): string
    {
        $list = array_values(array_filter(array_map(fn ($s): string => trim((string) $s), (array) $serials), fn (string $s): bool => $s !== ''));

        return $list === [] ? '' : __('sales::counter.void_log_numbers', ['serials' => implode(', ', $list)]);
    }

    /**
     * ⭐ নমুনার "প্রিয়" — কাউন্টারের বিলে (চাবিসহ, পোস্ট হওয়া) গত ৩০ দিনে পরিমাণে সবচেয়ে বেশি বিক্রি হওয়া ২৪টা পণ্য।
     * ⓘ নতুন তথ্য লাগে না, কেউ হাতে বাছেন না — বিক্রিই তালিকা বানায়; কোম্পানির ছাঁকনি লাইনের মডেলেই ([[BelongsToCompanyThroughParent]])।
     *
     * @return array<int, true>
     */
    private function favourites(): array
    {
        $ids = SalesInvoiceLine::query()
            ->whereHas('invoice', fn ($q) => $q
                ->whereNotNull('idempotency_key')
                ->whereNull('parked_at')
                ->where('status', '!=', DocumentStatus::DRAFT)
                ->where('created_at', '>=', now()->subDays(30)))
            ->groupBy('product_id')
            ->orderByRaw('SUM(qty) DESC')
            ->limit(self::FAVOURITES)
            ->pluck('product_id');

        return array_fill_keys(array_map('intval', $ids->all()), true);
    }
}
