<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Services\DataScope;
use App\Core\Services\PhoneModules;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Core\Support\UnchangedAnswer;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Accounts\Dashboard\AccountsWidgets;
use App\Modules\Accounts\Services\AccountsFacts;
use App\Modules\Customer\Services\CustomerMetrics;
use App\Modules\Finance\Services\HandLoanService;
use App\Modules\Finance\Services\WorkingCapital;
use App\Modules\Inventory\Services\StockFacts;
use App\Modules\Sales\Metrics\SalesMetrics;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Supplier\Services\PrincipalCommissionFigures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * "আজ কেমন গেল" — এক পাতায়, ফোনে। চুক্তি §৮।
 *
 * ⭐ প্রতিটা টাকার সংখ্যা ওয়েবের হোম পর্দার একই উৎস থেকে — [[SalesMetrics]],
 * [[AccountsWidgets::cashInHand()]], [[CustomerMetrics]], [[ApprovalEngine]]।
 * ⛔ নিজে গুনলে একদিন ফোন আর ওয়েব একই মানুষকে দুই অঙ্ক বলত।
 *
 * ── ⛔ চাবি নেই মানে ঘরটাই নেই (চুক্তির নিয়ম ক) ──────────────────────
 * `null` বা `"0"` নয় — "আজ নগদ শূন্য" আর "আপনি নগদ দেখতে পারেন না" দুই কথা।
 * রুটে কোনো `can:` নেই; প্রতিটা ঘর নিজের চাবি দেখে।
 *
 * ── চাবিগুলো, আর চুক্তি থেকে যেখানে সরে আসা ─────────────────────────
 *   sales        sales.invoice.view  ⭐ amount নিট (বিল − ফেরত, VAT বাদে) + billed, returned, vat, label (২০ অক্টোবর ২০২৬) ⚠️ চুক্তিতে sales.order.view; কিন্তু সংখ্যাটা
 *                                    বিলের, আর ওয়েবের কার্ডও এই চাবি চায় —
 *                                    ফোন ওয়েবের চেয়ে বেশি দেখাবে না
 *   salesByBranch sales.invoice.view  ⭐ ২০ অক্টোবর ২০২৬ (০.৪.৪১, মালিকের হোম): শাখা ধরে আজকের বিক্রি,
 *                                    `sales`-এর একই উৎস আর দেয়াল; সারির যোগফল = salesByBranchTotal = sales.amount
 *   collections  sales.collection.view
 *   cashInHand   accounts.till.view  ⚠️ কেবল নগদ টিল; ওয়েবের কার্ড নগদ+ব্যাংক
 *                                    মিলিয়ে দেখায়, চুক্তির নাম "হাতে নগদ"
 *   dues         customer.report     ⚠️ চুক্তিতে customer.view; সমন্বয়কের
 *                                    সিদ্ধান্ত ২৬ সেপ্টেম্বর — বকেয়ার তালিকার
 *                                    সমান চাবি, বিক্রয়কর্মীর দোকান-বাঁধন হলে আবার দেখা
 *   approvals    approval.decide
 *   money        accounts.till.view  ⭐ ওয়েবের "হাতে ও ব্যাংকে মোট" — নগদ · MFS · ব্যাংক · পথে (৬ অক্টোবর ২০২৬)
 *   inflow       accounts.view       ⭐ আজ যত টাকা ঢুকল, স্থানান্তর বাদ
 *   outflow      accounts.view       ⭐ আজ যত টাকা গেল, স্থানান্তর বাদ (২০ অক্টোবর ২০২৬)
 *   payable      accounts.view       ⭐ সব দায় + হাতধারে আমাদের দেনা (হাতধারের ভাগ কেবল finance.hand_loan.view-এ)
 *   principals   supplier.report     ⭐ প্রিন্সিপালের কমিশন — শতাংশ, দেওয়া, বাকি
 *   principalsTotal supplier.report  ⭐ একই সারির মোট — ওয়েবের বাক্সের সর্বমোট (২০ অক্টোবর ২০২৬)
 *   stockValue   inventory.cost.view ⭐ মজুদের দাম, কেনা দরে, খাতা থেকে — ওয়েবের বাক্সের একই ঘর (২১ অক্টোবর ২০২৬)
 *
 * ── শাখা ─────────────────────────────────────────────────────────────
 * ⓘ বাছাই-করা শাখা নয় — ব্যবহারকারীর শাখা-সীমা ([[ScopedToUserBranch]]),
 * ওয়েবের মতোই। `branch` null মানে সীমা নেই, সব শাখা মিলিয়ে।
 */
class DashboardTodayController extends Controller
{
    public function __construct(
        private readonly DataScope $scope,
        private readonly CustomerMetrics $customers,
        private readonly ApprovalEngine $approvals,
    ) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user();

        // ⚠️ "আজ" সার্ভারের দিন, ফোনের নয় (চুক্তির নিয়ম গ)
        $today = Carbon::today()->toDateString();

        $body = [
            'date' => $today,
            'company' => Company::query()->find(CompanyContext::id())?->name(),
            'branch' => $this->branchLabel($user),
            'asOf' => now()->toIso8601String(),
        ];

        /*
         * ⛔ প্রতিটা ভাগ তার মডিউলের ফোন-সুইচও মানে (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, ফোন ⚠️১০: আজকের পাতা সুইচই দেখত না —
         * কোম্পানি ফোনে হিসাব বন্ধ রাখলেও হাতের নগদ আর দেনা ফোনে যেত)। ⓘ চাবি আগের মতোই দেখা হয়।
         */
        $phone = app(PhoneModules::class);
        $on = fn (string $module): bool => $phone->isOn($module);

        if ($on('sales') && $user->can('sales.invoice.view')) {
            /*
             * ⭐ নিট বিক্রি — IFRS 15 (fe, ২০ অক্টোবর ২০২৬): `amount` = আজকের বিল − আজকের ফেরত, ওয়েবের কার্ডের হুবহু
             * ([[SalesMetrics::salesToday()]])। `billed` আর `returned` আলাদা, `label` সার্ভারের বাংলা নাম (অ্যাপ ০.৪.৪১ দেখায়)।
             * ⓘ পুরনো অ্যাপ কেবল `amount` পড়ে — সেটাই এখন নিট। `count` আগের মতো আজকের পাকা বিলের সংখ্যা।
             */
            // ⭐ সব ভ্যাট বাদে (IFRS 15.47); ভ্যাট আলাদা `vat`-এ (বিলের ভ্যাট − ফেরতের ভ্যাট)
            $parts = SalesMetrics::netParts($today, $today);
            $body['sales'] = [
                'count' => SalesInvoice::query()->posted()->whereBetween('trx_date', [$today, $today])->count(),
                'amount' => self::money(SalesMetrics::salesToday()->value()),
                'billed' => self::money($parts['billed']),
                'returned' => self::money($parts['returned']),
                'vat' => self::money($parts['vat']),
                'label' => __('sales::dashboard.sales_today'),
            ];

            /*
             * ⭐ শাখা ধরে আজকের বিক্রি — মালিকের হোমের "আজকের বিক্রি" কার্ড (অ্যাপ ০.৪.৪১, ২০ অক্টোবর ২০২৬)। ⓘ পুরনো অ্যাপ চাবিটা চেনে না।
             * ⛔ উপরের মোটের একই ভিত ([[SalesMetrics::netByBranch()]] — নিট), তাই সারির যোগ = `sales.amount`, পয়সায়।
             */
            [$body['salesByBranch'], $body['salesByBranchTotal']] = $this->salesByBranch($user, $today);
        }

        if ($on('sales') && $user->can('sales.collection.view')) {
            /* ⓘ গোনা আর টাকা একই দুই উৎসে — আদায়ের কাগজ আর গ্রাহকের রসিদ ভাউচার
               ([[SalesMetrics::collectionTotal()]]) */
            $body['collections'] = [
                // ⛔ ডিলার-দেয়ালসহ, অঙ্কের একই জায়গা থেকে ([[SalesMetrics::collectionCount()]]; অডিট ফোন ⚠️৯)
                'count' => SalesMetrics::collectionCount($today, $today),
                'amount' => self::money(SalesMetrics::collectionTotal($today, $today)),
            ];
        }

        if ($on('accounts') && $user->can('accounts.till.view')) {
            $body['cashInHand'] = ['amount' => self::money(AccountsWidgets::cashInHand())];

            /*
             * ⭐ হাতে ও ব্যাংকে মোট — ওয়েবের হোমের ডান-উপরের ঘরটাই, হুবহু একই সংখ্যা (মালিক, ৬ অক্টোবর ২০২৬, ফোনের
             * ছবিতে: "হাতে ও ব্যাংকে মোট · নগদ · MFS · BANK · পথে")। মোট = নগদ + MFS + ব্যাংক, যেমন ওয়েবে; পথে আলাদা ভাগ।
             */
            $cash = self::money(AccountsWidgets::cashInHand());
            $mfs = self::money(AccountsWidgets::mfsBalance());
            $bank = self::money(AccountsWidgets::bankBalance());
            $body['money'] = [
                'amount' => bcadd(bcadd($cash, $mfs, 4), $bank, 4),
                'cash' => $cash,
                'mfs' => $mfs,
                'bank' => $bank,
                'transit' => self::money(AccountsWidgets::inTransit()),
                // ⭐ MFS-এ চাপলে প্রতিটা খাত (বিকাশ, নগদ …) আর তার জের — যোগফল ঠিক `mfs` (২০ অক্টোবর ২০২৬)
                'mfsAccounts' => array_map(
                    fn (array $row) => ['name' => $row['name'], 'balance' => self::money($row['balance'])],
                    AccountsWidgets::mfsAccounts(),
                ),
            ];
        }

        if ($on('accounts') && $user->can('accounts.view')) {
            $facts = app(AccountsFacts::class);

            // ⭐ আজকের ইনফ্লো — আজ যত টাকা ঢুকল, নগদ-ব্যাংক-MFS মিলিয়ে, নিজের মধ্যে স্থানান্তর বাদ (মালিক, ৬ অক্টোবর ২০২৬)
            $flow = $facts->moneyFlowBetween($today, $today);
            $body['inflow'] = ['amount' => self::money($flow['in'])];
            // ⭐ আজ যত টাকা গেল — একই খাত, একই নিয়ম, নিজের মধ্যে স্থানান্তর বাদ (মালিক, ২০ অক্টোবর ২০২৬: হোমে "আজ গেছে")
            $body['outflow'] = ['amount' => self::money($flow['out'])];

            /*
             * ⭐ Payable — "যাকেই আমার পেমেন্ট করতে হবে" (মালিক, ৬ অক্টোবর ২০২৬): দায়ের গোটা দল (সরবরাহকারী, ভাড়া, ভ্যাট,
             * বেতন, ঋণ — [[AccountsFacts::liabilities()]]) আর হাতধারে আমাদের দেনা (হাতধারের পাতার "আমরা দেব")।
             */
            $owed = self::money($facts->liabilities());
            $handLoans = $user->can('finance.hand_loan.view') && class_exists(HandLoanService::class)
                ? self::money(app(HandLoanService::class)->standing()['we_owe'])
                : '0.0000';
            $body['payable'] = ['amount' => bcadd($owed, $handLoans, 4), 'books' => $owed, 'handLoans' => $handLoans];
        }

        /*
         * ⭐ প্রিন্সিপালের কমিশন — রিপোর্টের পুরো ফল (মালিক, ৬ অক্টোবর ২০২৬: "ডিলাররা যে টাকা দেয়, এখান থেকে আমি কত
         * পার্সেন্টেজ পাব, কত দেওয়া হয়েছে, কত ব্যালেন্স")। নিজে গোনা নয় — [[PrincipalCommissionReport]], শাখার দেয়ালসহ।
         * ⭐ সারি আর মোট এক নির্মাতা থেকে ([[PrincipalCommissionFigures]]) — অ্যাপের পর্দা আর উইজেটও সেটাই নেয়, তাই তিন
         * জায়গা কখনো আলাদা হয় না (মালিক, fe-র মারফত, ২০ অক্টোবর ২০২৬: *"app e dekhate hobe"*; চুক্তি সংশোধন ১)।
         * ⓘ `principals`-এর ঘরের নাম আগের মতোই (০.৪.৪০-এর অ্যাপ পড়ে); নতুন কেবল `supplierId`, `branch`। পাশে
         * `principalsTotal` — একই সারির bcmath যোগফল, ওয়েবের বাক্সের সর্বমোটের একই নিয়ম ও লেখা।
         */
        if ($on('purchase') && $user->can('supplier.report') && class_exists(PrincipalCommissionFigures::class)) {
            ['rows' => $body['principals'], 'total' => $body['principalsTotal']] = app(PrincipalCommissionFigures::class)->figures();
        }

        if ($on('customer') && $user->can('customer.report')) {
            $body['dues'] = $this->customers->dues($user, $today);
        }

        /*
         * ⭐ মজুদের দাম — ওয়েবের হোমের টাকার বাক্সের "মজুদের মূল্য" ঘরের একই সংখ্যা, একই উৎস ([[StockFacts::value()]]: মজুদের
         * খাত ১১২০-এর জের, কেনা দরে, হেডারে বাছা শাখা মেনে) — মালিক, fe-র মারফত, ২১ অক্টোবর ২০২৬; a4-এর সাথে চুক্তি:
         * `stockValue: {amount, basis: "cost"}`, অ্যাপ ০.৪.৪৩-এ মালিকের হোমে।
         * ⛔ চাবি (inventory.cost.view) না থাকলে ঘরটাই নেই — `null` বা `"0"` নয় (চুক্তির নিয়ম ক); বিক্রয়কর্মীর ফোনে মজুদের দাম নয়।
         */
        if ($on('inventory') && $user->can('inventory.cost.view')) {
            $stock = app(StockFacts::class)->value();

            if ($stock !== null) {
                $body['stockValue'] = ['amount' => self::money($stock), 'basis' => 'cost'];
            }
        }

        /*
         * ⭐ চলতি মূলধন — ফোনের হোমে নগদ/MFS/ব্যাংকের কার্ডের ঠিক নিচে (মালিক, ৯ নভেম্বর ২০২৬: "mobile app e za ekhon zemon ache tai
         * thakbe sudu working capital er card ti bosabe")। ওয়েবের অর্থের ড্যাশবোর্ডের একই অঙ্ক ([[WorkingCapital]]); তারিখ `wcDate`
         * (না দিলে, ভুল হলে বা আগামী দিনের হলে আজ), গড় `wcSpan` ৬ বা ১২ মাস।
         * ⛔ চলতি মূলধনের নিজের চাবি (finance.working_capital.view — কেবল মালিক; মালিক, 10 নভেম্বর 2026 সন্ধ্যা: "sobar switch off
         * defolt, malik kauke dibe mone korle nijer hate anumoti dibe") না থাকলে ঘরটাই নেই — চুক্তির নিয়ম ক; পুরনো অ্যাপ ঘরটা পড়ে না।
         */
        if ($on('finance') && $user->can('finance.working_capital.view') && class_exists(WorkingCapital::class)) {
            $asked = PhoneInput::day($request->query('wcDate'));
            $date = $asked !== null ? Carbon::parse($asked)->startOfDay() : Carbon::today();
            $wc = app(WorkingCapital::class)->on($date->greaterThan(Carbon::today()) ? Carbon::today() : $date, (int) $request->query('wcSpan', '6'));
            $body['workingCapital'] = [
                'date' => $wc['date'],
                'receivable' => self::money($wc['receivable']),
                'stock' => self::money($wc['stock']),
                'money' => self::money($wc['money']),
                'payable' => self::money($wc['payable']),
                'other' => self::money($wc['other']),
                'capital' => self::money($wc['capital']),
                'ratio' => $wc['ratio'],
                'previous' => ['date' => $wc['previous']['date'], 'capital' => self::money($wc['previous']['capital'])],
                'changePct' => $wc['change_pct'],
                'span' => $wc['span'],
                'avgSales' => self::money($wc['avg_sales']),
                'salesPct' => $wc['sales_pct'],
            ];
        }

        if ($on('approval') && $user->can('approval.decide')) {
            /* ⛔ ফোনের ইনবক্সের একই ছাঁকনি — বেতন ডেস্কে সই হয়, ফোনে আসে না;
               গুনলে পাতা "৩টা অপেক্ষায়" বলত আর ইনবক্সে থাকত ২টা (§৫-এর এজেন্টের ধরা) */
            $body['approvals'] = ['pending' => ApprovalApiController::forThePhone(
                $this->approvals->pendingQueryFor($user),
            )->count()];
        }

        /*
         * ⛔ উত্তরে হাতের নগদ, দেনা আর কমিশন — কোনো ক্যাশে নয়; ⭐ তবু ETag আর ৩০৪, উইজেটের দরজার একই সহায়কে (cb, ২০ অক্টোবর
         * ২০২৬; [[UnchangedAnswer]])। ⓘ hash-এ `asOf` নেই — সময়ের ছাপ থাকলে কখনো ৩০৪ আসত না।
         */
        return UnchangedAnswer::json($request, array_diff_key($body, ['asOf' => true]), $body);
    }

    /**
     * শাখার সারি আর তাদের যোগ।
     *
     * ⭐ মানুষটার দেখার শাখার **প্রতিটা** সচল শাখা, আজ বিক্রি না হলেও "0.0000" — ওয়েবের "আজ" ছকের মতো ([[Board]]-এর সারি
     * = [[CompanyLens::branches()]]), যাতে মালিক সব শাখা দেখেন। ⓘ দেখার শাখা = মোটের দেয়ালের একই শাখা
     * ([[DataScope::viewBranchIds()]]): হেডারে একটা বাছা থাকলে কেবল সেটা, নইলে নাগাল; সীমা নেই মানে কোম্পানির সব।
     * ⚠️ বিক্রি হয়েছে এমন বন্ধ শাখা, আর শাখাহীন বিল (কেবল "সব শাখা"-তে মোটে ঢোকে) নিজের সারিতে — নইলে যোগ মোটের সাথে মিলত না।
     * ক্রম: টাকা বড় থেকে ছোট, সমান হলে নাম।
     *
     * ⭐ `amount` নিট (বিল − ফেরত), পাশে `billed` আর `returned` (IFRS 15, ২০ অক্টোবর ২০২৬)।
     *
     * @return array{0: list<array{branch_id: ?int, branch: string, amount: string, billed: string, returned: string}>, 1: string}
     */
    private function salesByBranch(User $user, string $today): array
    {
        // ⭐ নিট, শাখা ধরে — বিল আর ফেরত দুই GROUP BY ([[SalesMetrics::netByBranch()]]); সারির যোগ = `sales.amount`
        $sold = SalesMetrics::netByBranch($today, $today);
        $reach = $this->scope->viewBranchIds($user);

        $branches = Branch::query()->withoutGlobalScopes()
            ->where('company_id', CompanyContext::id())
            ->when($reach !== null, fn ($q) => $q->whereIn('id', $reach ?: [0]))
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', array_keys($sold) ?: [0]))
            ->get();

        $rows = [];

        foreach ($branches as $branch) {
            $rows[] = ['branch_id' => (int) $branch->id, 'branch' => $branch->name(), ...self::netRow($sold[(int) $branch->id] ?? null)];
        }

        if (isset($sold[0])) {
            $rows[] = ['branch_id' => null, 'branch' => __('sales::overview.no_branch'), ...self::netRow($sold[0])];
        }

        usort($rows, fn (array $a, array $b): int => bccomp($b['amount'], $a['amount'], 4) ?: strcmp($a['branch'], $b['branch']));

        $total = '0.0000';

        foreach ($rows as $row) {
            $total = bcadd($total, $row['amount'], 4);
        }

        return [$rows, $total];
    }

    /**
     * এক শাখার নিট সারি — বিক্রি-ফেরত কিছু না থাকলে তিনটাই "0.0000"।
     *
     * @param  array{billed: string, returned: string, net: string}|null  $part
     * @return array{amount: string, billed: string, returned: string}
     */
    private static function netRow(?array $part): array
    {
        return [
            'amount' => self::money($part['net'] ?? '0'),
            'billed' => self::money($part['billed'] ?? '0'),
            'returned' => self::money($part['returned'] ?? '0'),
        ];
    }

    /** সীমা নেই → null; এক বা একাধিক শাখা → নামগুলো ", " দিয়ে। */
    private function branchLabel(User $user): ?string
    {
        $ids = $this->scope->idsFor($user, UserDataScope::BRANCH);

        if ($ids === null) {
            return null;
        }

        return Branch::query()->withoutGlobalScopes()->whereIn('id', $ids)->orderBy('id')->get()
            ->map(fn (Branch $branch): string => $branch->name())
            ->implode(', ');
    }

    /** টাকা স্ট্রিং, চার ঘর — দশমিক হারানো চলে না। */
    private static function money(string $value): string
    {
        return bcadd($value === '' ? '0' : $value, '0', 4);
    }
}
