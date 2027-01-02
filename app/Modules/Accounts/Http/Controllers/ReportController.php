<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Http\Controllers;

use App\Core\Engines\Report\ReportChoices;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Engines\Report\ReportResult;
use App\Core\ListFilter\Facets;
use App\Core\Services\MenuBuilder;
use App\Core\Support\AbosHead;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CostCenter;
use App\Modules\Accounts\Reports\BranchesSideBySideReport;
use App\Modules\Accounts\Reports\ChequeReports;
use App\Modules\Accounts\Reports\CoreReports;
use App\Modules\Accounts\Reports\ExpenseAnalysisReport;
use App\Modules\Accounts\Reports\Filters\MoneyAccountFilter;
use App\Modules\Accounts\Reports\FixedAssetReports;
use App\Modules\Accounts\Reports\MonthlyCashReport;
use App\Modules\Accounts\Reports\OwnerSelfApprovedReport;
use App\Modules\Accounts\Reports\PartyLedgerReports;
use App\Modules\Accounts\Services\FinancialStatements;
use App\Modules\Accounts\Services\TrialBalancePaper;
use App\Modules\Accounts\Services\TrialBalanceStatement;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * আটটা রিপোর্ট, একটা স্ক্রিন।
 *
 * প্রতিটা রিপোর্টের নিজের কন্ট্রোলার ও ভিউ লিখলে আটবার একই কাজ হত —
 * ফিল্টার পড়া, পাতা ভাগ, যোগফল, ছাপা, রপ্তানি — আর নবমটা যোগ করার
 * সময় কেউ একটা ধাপ ভুলে যেত। Report engine ঠিক এই পুনরাবৃত্তিটার
 * জন্যই আছে (সেকশন ২.২): রিপোর্ট শুধু বলে সে কী চায়, বাকিটা engine-এর।
 *
 * ফলে নতুন রিপোর্ট যোগ করতে এই ফাইলটা ছুঁতে হয় না — শুধু CoreReports-এ
 * একটা সংজ্ঞা আর module.php-তে একটা মেনু সারি।
 */
class ReportController extends Controller implements HasMiddleware
{
    /**
     * URL-বান্ধব নাম থেকে রিপোর্টের কী।
     *
     * /accounts/reports/day-book — ঠিকানায় engine-এর ভেতরের কী
     * (accounts.day_book) না দেখানোই ভালো: ওটা বদলালে বুকমার্ক ভাঙত।
     *
     * @var array<string, string>
     */
    private const SLUGS = [
        'day-book' => 'accounts.day_book',

        /*
         * কোন কেন্দ্রে কত — রুট ধরে খরচ ও আয়।
         *
         * সারিটা এখানেই বসানো হলো, মেনুতে যোগ করার একই মুহূর্তে। উপরে
         * ঠিক এই ভুলটার ইতিহাস লেখা আছে, আর গতকাল সরবরাহকারীর দুইটা
         * রিপোর্টেও একই জিনিস ঘটেছিল।
         */
        'by-cost-centre' => 'accounts.by_cost_centre',

        /*
         * ⭐ প্রকল্পভিত্তিক খতিয়ান — মানচিত্র §১৮, ২০ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ উপরেরটা যোগফল, এটা সারি — "প্রকল্পে মোট কত" আর "টাকাটা
         * কোথায় গেল" দুইটা আলাদা প্রশ্ন, আর দ্বিতীয়টার উত্তর যোগফলে নেই।
         */
        'project-ledger' => 'accounts.project_ledger',

        'expense-by-head' => 'accounts.expense_by_head',
        // ⭐ খাতভিত্তিক আয় — সেতুটা মেনুর সারির সাথেই, উপরের ইতিহাস দেখুন
        'income-by-head' => 'accounts.income_by_head',
        'cash-book' => 'accounts.cash_book',
        'bank-book' => 'accounts.bank_book',

        /*
         * আদায়ের তালিকা — "আজ কত টাকা ঢুকল, কোন কাগজে"।
         *
         * ── কেন এটা এখানে ছিল না ────────────────────────────────────
         * রিপোর্টটা লেখা হয়েছিল, ইঞ্জিনে নিবন্ধিতও হয়েছিল
         * (`CoreReports::inflow()`), মেনুতে সারিও বসেছিল — কেবল
         * ঠিকানা থেকে ওই কী-তে পৌঁছানোর এই সেতুটা কেউ বসায়নি। ফলে
         * সাইডবারে লিংক দেখা যেত, ক্লিক করলে ৪০৪।
         *
         * `ModuleMenuTest` ধরেনি কারণ সে দেখে রুটের **নাম** আছে কি না
         * (`accounts.report.show` ছিলই), প্যারামিটারটা কাজ করে কি না
         * তা নয়। পাহারাটা এখন সেটাও দেখে।
         *
         * ধরা পড়েছে HP-র পরীক্ষকের ২২টা মেনু ধরে ধরে খোলায়, ১৪ আগস্ট।
         */
        'inflow' => 'accounts.inflow',
        // ⭐ টাকা আসার ভাগ — দিন, শাখা, মাধ্যম; পাতার ট্যাব ([[CoreReports::inflowBreakdowns()]]; মালিক, ২৩ নভেম্বর ২০২৬)
        'inflow-day' => CoreReports::INFLOW_DAY,
        'inflow-branch' => CoreReports::INFLOW_BRANCH,
        'inflow-channel' => CoreReports::INFLOW_CHANNEL,
        'ledger' => 'accounts.ledger',
        // ⭐ কাস্টমার ও সাপ্লায়ার লেজার — মালিক, ৩ অক্টোবর ২০২৬
        'customer-ledger' => PartyLedgerReports::CUSTOMER,
        'supplier-ledger' => PartyLedgerReports::SUPPLIER,
        // ⭐ ব্যক্তির লেজার — মালিক, ৫ অক্টোবর ২০২৬ ([[PartyLedgerReports::PERSON]])
        'person-ledger' => PartyLedgerReports::PERSON,
        'trial-balance' => 'accounts.trial_balance',
        // ⭐ খাতা মেলানো — রিপোর্ট সেন্টার ধাপ ৬ (মালিক, ১ অক্টোবর ২০২৬)
        'branch-dues' => 'accounts.branch_dues',
        'profit-loss' => 'accounts.profit_loss',
        'balance-sheet' => 'accounts.balance_sheet',
        'cash-flow' => 'accounts.cash_flow',
        // ⭐ মাসওয়ারি টাকা আসা-যাওয়া (১ অক্টোবর ২০২৬)
        'monthly-cash' => MonthlyCashReport::KEY,
        // ⭐ চেকের খাতা — আগামী তারিখের, আজ জমার, ফেরত (২ অক্টোবর ২০২৬)
        'cheque-register' => ChequeReports::KEY,
        // ⭐ মালিকের নিজে পাকা করা কাগজ — সেতুটা মেনুর সারির সাথেই (মালিক, ২০ নভেম্বর ২০২৬)
        'owner-self-approved' => OwnerSelfApprovedReport::KEY,
        /*
         * ⭐ পক্ষভিত্তিক লক্ষ্য বনাম আদায় — মালিক, ১৪ অক্টোবর ২০২৬: "Accounts → রিপোর্ট"। ⓘ রিপোর্টটা Sales-এর (লক্ষ্য সেখানে),
         * তাই চাবিটা লেখা হিসেবে — Accounts Sales-এর উপর নির্ভর করে না ([[BoundariesTest]]); Sales বন্ধ থাকলে চাবিটা নেই, দরজা ৪০৪।
         */
        'party-target' => 'sales.party_target',
        'party-target-areas' => 'sales.party_target_areas',
        // ⭐ খরচের বিশ্লেষণ — কোন খাতে হঠাৎ বাড়ল (২ অক্টোবর ২০২৬)
        'expense-analysis' => ExpenseAnalysisReport::KEY,
        // ⭐ ভ্যাট সারাংশ — মাস ধরে বিক্রির ভ্যাট, রেয়াত, জমা আর বাকি
        'vat-summary' => \App\Modules\Accounts\Reports\VatSummaryReport::KEY,
        // ⭐ শাখা পাশাপাশি — বিক্রি, লাভ, টাকা, পাওনা, দেনা, মজুদ (২ অক্টোবর ২০২৬)
        'branches' => BranchesSideBySideReport::KEY,
        // ⭐ কোন কাগজ কোন খাতে বসে (২ জানুয়ারি ২০২৭)
        'posting-map' => \App\Modules\Accounts\Reports\PostingMapReport::KEY,

        // ⭐ স্থায়ী সম্পদের দশটা কাগজ — স্থায়ী সম্পদ ধাপ ৫ ([[FixedAssetReports]])
        'asset-register' => FixedAssetReports::REGISTER,
        'asset-depreciation' => FixedAssetReports::SCHEDULE,
        'asset-movement' => FixedAssetReports::MOVEMENT,
        'asset-nbv' => FixedAssetReports::NBV,
        'asset-disposals' => FixedAssetReports::DISPOSALS,
        'asset-fully-depreciated' => FixedAssetReports::FULLY_DEPRECIATED,
        'asset-expiring' => FixedAssetReports::EXPIRING,
        'asset-variance' => FixedAssetReports::VARIANCE,
        'asset-book-vs-tax' => FixedAssetReports::BOOK_VS_TAX,
        'asset-maintenance' => FixedAssetReports::MAINTENANCE,
    ];

    /** যেগুলোতে চূড়ান্ত হিসাবের অনুমতি লাগে। */
    /*
     * ⛔ রেওয়ামিল আর খাত-ধরে আয়-খরচও — অডিট ম১৩/ম১৮ (১০ অক্টোবর ২০২৬): এগুলোর যোগফলই লাভ-ক্ষতি, তাই লাভ-ক্ষতির চাবি ছাড়া
     * খোলা থাকলে মুনাফার প্রশ্নটা পাশের দরজা দিয়ে উত্তর পেত। ⓘ সংজ্ঞার `permission`-ও একই (রিপোর্ট-কেন্দ্র আর ফোন সেটা পড়ে)।
     */
    private const FINAL_ACCOUNTS = ['profit-loss', 'balance-sheet', 'cash-flow', 'branches', 'trial-balance', 'expense-by-head', 'income-by-head'];

    public function __construct(
        private readonly ReportEngine $reports,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        // ⓘ চাবির প্রশ্ন পদ্ধতির ভিতরে ([[authorizeReport()]]) — রিপোর্ট ভেদে উত্তর আলাদা
        return [];
    }

    /**
     * দরজার চাবি `accounts.report` — কেবল যে রিপোর্ট নিজে "যেকোনো একটা চাবি" বলে ([[ReportDefinition::$anyKey]]), তাতে রিপোর্টের
     * নিজের উত্তর (লক্ষ্য বনাম আদায়: হিসাব বা বিক্রয়ের চাবি, মালিক, ১৪ অক্টোবর ২০২৬)। ⛔ সবার আগে — বন্ধ রিপোর্টও ৪০৩, ৪০৪-এর আগে।
     */
    private function authorizeReport(Request $request, string $slug): void
    {
        // ⓘ লাভ-ক্ষতি আর নগদ প্রবাহের নিজের দরজা ([[FinalAccountsReportController]], `accounts.report.final`) চাবি দেখে তবে এখানে
        // পাঠায়; ঠিকানাটা আগে ঐ রুটেই মেলে — আবার `accounts.report` চাইলে কেবল চূড়ান্ত হিসাবের চাবিওয়ালা আটকাতেন
        /*
         * ⭐ চূড়ান্ত হিসাবের সব পাতা (লাভ-ক্ষতি, নগদ প্রবাহ, রেওয়ামিল, খাতওয়ারি আয়-খরচ, শাখা পাশাপাশি) কেবল চূড়ান্ত হিসাবের চাবি
         * দেখে — মেনু ঐ চাবিতেই সারি দেখায় (fe hotfix, ১৯ অক্টোবর ২০২৬)। ⛔ আগে রেওয়ামিল, খাতওয়ারি আয়-খরচ আর শাখা পাশাপাশি
         * এখানে `accounts.report`-ও চাইত: কেবল `.final` থাকলে মেনুতে সারি, খুললে ৪০৩। ⓘ এই অঙ্কগুলো লাভ-ক্ষতিতেও আছে, যা আগে
         * থেকেই কেবল `.final`-এ খোলে — তাই নতুন কিছু খোলে না।
         */
        if (in_array($slug, FinalAccountsReportController::SLUGS, true) || in_array($slug, self::FINAL_ACCOUNTS, true)) {
            abort_unless((bool) $request->user()?->can('accounts.report.final'), 403);

            return;
        }

        $key = self::SLUGS[$slug] ?? null;
        $definition = is_string($key) && in_array($key, $this->reports->keys(), true) ? $this->reports->get($key) : null;

        abort_unless($definition !== null && $definition->anyKey
            ? $definition->allows($request->user())
            : (bool) $request->user()?->can('accounts.report'), 403);
    }

    /**
     * ⭐ টাকা আসার রূপগুলো — পাতার মাথায় ট্যাব (মালিকের অনুমোদিত নমুনা, ২৩ নভেম্বর ২০২৬): স্লাগ → ট্যাবের নামের চাবি।
     *
     * @var array<string, string>
     */
    private const INFLOW_TABS = [
        'inflow-day' => 'accounts::inflow.tab_day',
        'inflow-branch' => 'accounts::inflow.tab_branch',
        'inflow-channel' => 'accounts::inflow.tab_channel',
        'inflow' => 'accounts::inflow.tab_papers',
    ];

    /**
     * ⭐ লাভ-ক্ষতি ABOS-এর তিন রূপে দুই ট্যাবে — "বিবরণী" (IAS 1, কাগজের অনুমোদিত ছক) আর "খাত ধরে" (আগের ডেবিট-ক্রেডিটের তালিকা); অডিট,
     *   ২৫ নভেম্বর ২০২৬। ⓘ খোঁজা, তুলনা বা "Top" চাইলে তালিকাই — ওগুলো সারির কাজ। ⛔ অন্য রূপে কিছু বদলায় না।
     *
     * @return array<string, mixed>
     */
    private function profitLossForm(Request $request, string $key, ReportResult $result): array
    {
        if ($key !== 'accounts.profit_loss' || ! AbosHead::on($request->user())) {
            return [];
        }

        $list = $request->query('form') === 'accounts' || $request->filled('q') || $request->filled('compare') || $request->filled('top');
        $carry = $request->except(['page', 'q', 'top', 'compare', 'export', 'print', 'hide', 'sort', 'dir', 'form']);
        $tabs = [
            ['key' => 'statement', 'label' => (string) __('accounts::fs.pl.tab_statement'), 'url' => $request->url().($carry === [] ? '' : '?'.http_build_query($carry)), 'active' => ! $list],
            ['key' => 'accounts', 'label' => (string) __('accounts::fs.pl.tab_accounts'), 'url' => $request->url().'?'.http_build_query([...$carry, 'form' => 'accounts']), 'active' => $list],
        ];

        return ['reportTabs' => $tabs] + ($list ? [] : [
            'pl' => app(FinancialStatements::class)->profitOrLoss(
                (string) $result->filters['from'], (string) $result->filters['to'],
                ($result->filters['branch_id'] ?? null) === null ? null : (int) $result->filters['branch_id'],
            ),
            'statementTable' => 'accounts::report.partials.profit-loss',
        ]);
    }

    /**
     * টাকা আসার পাতায় ট্যাব — অন্য রিপোর্টে কিছুই নয়। ⓘ ঠিকানায় সময় আর ছাঁকনি থেকে যায়; পাতা, খোঁজা আর "Top" নয়।
     *
     * @return array{reportTabs?: list<array{key: string, label: string, url: string, active: bool}>}
     */
    private function inflowTabs(Request $request, string $slug): array
    {
        if (! isset(self::INFLOW_TABS[$slug])) {
            return [];
        }

        $carry = $request->except(['page', 'q', 'top', 'compare', 'export', 'print', 'hide', 'sort', 'dir']);
        $tabs = [];

        foreach (self::INFLOW_TABS as $tab => $label) {
            $tabs[] = ['key' => $tab, 'label' => (string) __($label), 'url' => route('accounts.report.show', ['slug' => $tab, ...$carry]), 'active' => $tab === $slug];
        }

        return ['reportTabs' => $tabs];
    }

    public function show(Request $request, string $slug): View|Response
    {
        $this->authorizeReport($request, $slug);

        /*
         * ⭐ রেওয়ামিলের কাগজ নিজের ছকে — দল, উপমোট, "মিলেছে" সনদ, তিন সই (মালিক, ১৭ নভেম্বর ২০২৬; [[TrialBalancePaper]])।
         * ⓘ CSV/Excel আগের মতো ইঞ্জিনের সারি থেকে; কেবল ছাপা আর PDF এখানে। "তালিকা নামানো" চাবির দরজা একই ([[ExportListing]])।
         */
        if ($slug === 'trial-balance' && in_array($request->query('export'), ['print', 'pdf'], true)) {
            return app(TrialBalancePaper::class)->response($request);
        }

        return $this->page($request, $slug);
    }

    /**
     * ⭐ রেওয়ামিলের অঙ্ক থেকে ঐ হিসাবের খতিয়ান — `accounts.report.final`-এর দরজায় (রুটের চাবি; ১৭ নভেম্বর ২০২৬)।
     *
     * ⓘ রেওয়ামিল দেখে `.final`, সাধারণ খতিয়ান `accounts.report` — কেবল `.final` থাকলে অঙ্কে চাপলে ৪০৩ পেতেন
     *   ([[EveryReportFigureOpensItsSourceTest]])। ⭐ নতুন কিছু খোলে না: যে হিসাবের শুরু, লেনদেন আর শেষ জের রেওয়ামিলেই দেখা যায়,
     *   এখানে কেবল তার লাইনগুলো — একই খাতা, একই শাখার দেয়াল ([[CoreReports::ledger()]])।
     */
    public function ledgerFromTrialBalance(Request $request): View
    {
        return $this->page($request, 'ledger');
    }

    private function page(Request $request, string $slug): View
    {
        abort_unless(isset(self::SLUGS[$slug]), 404);

        /*
         * লাভ-লোকসান, ব্যালেন্স শিট ও ক্যাশ ফ্লো আলাদা অনুমতি চায়।
         *
         * ইচ্ছাকৃত: হিসাবরক্ষককে ডে বুক ও লেজার দেখতে হয় রোজ, কিন্তু
         * প্রতিষ্ঠানের মুনাফা কত সেটা সবার জানার কথা নয়।
         */
        if (in_array($slug, self::FINAL_ACCOUNTS, true)) {
            abort_unless($request->user()->can('accounts.report.final'), 403);
        }

        $key = self::SLUGS[$slug];
        $definition = $this->reports->get($key);

        // ⓘ মাসওয়ারি হিসাব এক মাসে অর্থহীন — ডিফল্ট চলতি অর্থবছর (মালিকের চাওয়া, ১ অক্টোবর ২০২৬)
        /*
         * ⭐ লাভ-ক্ষতিও চলতি অর্থবছর থেকে — পাতা-ঝাড়ু ধাপ ০ (১০ অক্টোবর ২০২৬)। ⛔ আগে এই মাসের শুরু থেকে: স্থিতিপত্রে
         * "চলতি বছরের লাভ ৩৬৫" অথচ লাভ-ক্ষতিতে নিট ০ — দুটো পাতা দুই সময় দেখত। ⓘ স্থিতিপত্রের একই বছর ([[MonthlyCashReport::yearStart()]])।
         */
        // ⓘ শুরু না দিলে কোন সময়কাল — রিপোর্টের নিজের ঘোষণা, ইঞ্জিন পড়ে ([[ReportDefinition::$defaultPeriod]]; ফোনের দরজাও একই)

        $result = $this->reports->run(
            $key,
            /*
             * ⭐ ঘরগুলো ঘোষণা থেকেই — ২১ সেপ্টেম্বর ২০২৬।
             *
             * ⛔ আগে এখানে একটা হাতে লেখা তালিকা ছিল, আর আটটা রিপোর্ট
             * কন্ট্রোলারে আটটা তালিকা এক ছিল না। ⚠️ ছয়টা `party_type_id`
             * পাঠাত না, অথচ রিপোর্টগুলো ছাঁকনিটা ঘোষণা করত আর পর্দায় ঘরটা
             * আঁকা হত — ব্যবহারকারী বেছে দিতেন আর কিছুই বদলাত না।
             *
             * ⓘ যে ঘোষণা থেকে ঘরটা আঁকা হয়, এখন সেখান থেকেই পড়া হয়।
             */
            $request->only($definition->requestKeys()),
            page: max(1, (int) $request->query('page', 1)),
            // ⭐ "সব শাখা"-তে শাখা ধরে ভাগ + সর্বমোট — ভাগ হবে কি না ইঞ্জিন ঠিক করে ([[ReportEngine::branchPlan()]])
            byBranch: true,
        );

        /*
         * ⭐ পক্ষের খাতা (গ্রাহক, সরবরাহকারী, ব্যক্তি) — তারিখের ক্রমে, খুললে শেষ পাতা (মালিক, ৬ অক্টোবর ২০২৬; গ্রাহক আর
         * সরবরাহকারীর পাতার একই নিয়ম, [[PartyLedger::page()]])। ⓘ `?page=` না থাকলে তবেই; নতুন লেনদেন চোখের সামনে।
         */
        if (in_array($key, [PartyLedgerReports::CUSTOMER, PartyLedgerReports::SUPPLIER, PartyLedgerReports::PERSON], true)
            && ! $request->has('page') && $result->lastPage() > 1) {
            $result = $this->reports->run($key, $request->only($definition->requestKeys()), page: $result->lastPage(), byBranch: true);
        }

        return view('accounts::report.show', [
            ...$this->inflowTabs($request, $slug),
            'menu' => $this->menu->forUser($request->user()),
            'slug' => $slug,
            'report' => $definition,
            'result' => $result,

            /*
             * ⭐ ফলটা এক লাইনে — কেবল যে রিপোর্ট সেটা ঘোষণা করে।
             *
             * ⓘ আজ একটাই করে (লাভ-ক্ষতি), আর সে নিজের যোগফল থেকেই ফলটা
             * কষে। ⚠️ কন্ট্রোলারে কষলে পরের রিপোর্টটার জন্য এখানে আবার
             * `if` লিখতে হত, আর একদিন এই ফাইলটা প্রতিটা রিপোর্টের নিয়ম
             * জানা শুরু করত — যেটা ঠিক উল্টো দিক।
             */
            'summary' => $definition->summary === null
                ? null
                // ⓘ ছাঁকনিও যায় — স্থিতিপত্র চলতি বছর আলাদা করে ([[CoreReports::unclosedSplit()]]); বাকিরা দ্বিতীয়টা নেয় না
                : ($definition->summary)($result->totals, $result->filters),
            'branches' => $definition->hasFilter('branch')
                ? Branch::query()->active()->orderBy('name_en')->get()
                : collect(),
            'accounts' => $definition->hasFilter('account')
                // ⓘ টাকার হিসাবে কেবল টাকার খাত — ফোনের একই তালিকা থেকে ([[MoneyAccountFilter]])
                // ⓘ টাকা আসার সব রূপেও তাই — সেখানে খাত মানে টাকা যে খাতে ঢুকেছে
                // ⓘ নগদ বই আর ব্যাংক বইয়েও তাই — বইটা কেবল টাকার খাতের (২৪ ডিসেম্বর ২০২৬)
                ? (in_array($key, [MonthlyCashReport::KEY, 'accounts.cash_book', 'accounts.bank_book'], true) || isset(self::INFLOW_TABS[$slug])
                    ? MoneyAccountFilter::accounts()->get()
                    : Account::query()->postable()->active()->orderBy('code')->get())
                : collect(),

            /*
             * ⭐ প্রকল্প বাছার তালিকা (২০ সেপ্টেম্বর ২০২৬)।
             *
             * ⓘ ডিপোতে "প্রকল্প" আর "খরচের কেন্দ্র" একই জিনিস — রুট,
             * গুদাম, গাড়ি, বা একটা কাজ। ⚠️ খতিয়ানে আলাদা কলাম বসালে
             * হ্যাশ-শিকলের সই করা ঘরের তালিকা বদলাত, আর আগের প্রতিটা
             * সারির হ্যাশ অবৈধ হয়ে যেত ([[App\Core\Security\LedgerChain]])।
             */
            'centres' => $definition->hasFilter('cost_centre')
                ? CostCenter::query()->where('is_active', true)->orderBy('code')->get()
                : collect(),

            /*
             * পক্ষের ধরনের ছাঁকনি — এই পর্দায় সবসময় খালি, আর সেটাই ঠিক।
             *
             * ── কেন খালি ────────────────────────────────────────────
             * ভিউটা ছয়টা মডিউল শেয়ার করে, আর ছাঁকনিটা সত্যিই লাগে
             * Customer ও Supplier-এর রিপোর্টে। এখানকার আটটা রিপোর্টের
             * একটাও `party_type` ছাঁকনি ঘোষণা করে না (CoreReports),
             * তাই তালিকাটা কোনোদিনই আঁকা হয় না।
             *
             * ── কেন এখানে PartyType ডাকা যায় না ─────────────────────
             * ওটা MasterData-র মডেল, আর MasterData নিজেই accounts-এর
             * উপর দাঁড়ায়। এখানে `depends_on`-এ master_data লিখলে
             * accounts → master_data → accounts চক্র হত, আর
             * ModuleRegistry::sortByDependency() বুট-টাইমেই ব্যতিক্রম
             * ছুঁড়ত — অর্থাৎ পুরো অ্যাপ দাঁড়াত না।
             *
             * যে মডিউলের রিপোর্টে ছাঁকনিটা আছে সে নিজেই তালিকাটা দেয়
             * (CustomerReportController, SupplierReportController), আর
             * তারা দুইজনেই master_data-কে নির্ভরতা বলে ঘোষণা করে।
             * এখানে কোনোদিন ছাঁকনিটা লাগলে ওটাও ঐভাবেই আসবে —
             * ধার করা import দিয়ে নয়। পাহারা: [[BoundariesTest]]।
             */
            'partyTypes' => collect(),

            /*
             * ⭐ পক্ষ বাছার তালিকা — কাস্টমার, সাপ্লায়ার আর ব্যক্তির লেজারে (মালিক, ৫ অক্টোবর ২০২৬)।
             * ⛔ আগে লেজারের পাতায় পক্ষ বাছার ঘরই ছিল না — মেনু থেকে খুললে খালি পাতা, পক্ষের পাতা থেকে এলে তবেই খাতা।
             * ⓘ মডেল নয়, টেবিল: গ্রাহক, সরবরাহকারী আর ব্যক্তি অন্য মডিউলের, আর Accounts কারও উপর দাঁড়ায় না
             * ([[BoundariesTest]]; উপরের partyTypes-এর একই কারণ)। কোম্পানি আর মোছা-নয় নিজেই ছাঁকা।
             */
            'partyFilter' => $partyFilter = collect(PartyLedgerReports::PARTY_FILTERS)
                ->keys()->first(fn (string $f) => $definition->hasFilter($f)),
            'parties' => $partyFilter === null ? collect() : DB::table(
                ['customer_id' => 'customers', 'supplier_id' => 'suppliers', 'person_id' => 'mdm_people'][$partyFilter],
            )
                ->where('company_id', CompanyContext::id())
                ->whereNull('deleted_at')
                ->orderBy('name_en')
                ->get(['id', 'name_en', 'name_bn'])
                ->map(fn ($p) => (object) [
                    'id' => (int) $p->id,
                    'name' => app()->getLocale() === 'bn' && filled($p->name_bn) ? $p->name_bn : $p->name_en,
                ]),

            // ⓘ রিপোর্টের নিজের ছাঁকনি — চেকের দিক আর অবস্থা, ডান পাশের প্যানেলে ([[ReportPanel]]; আগে `cheque-filters` ঘর, একই চাবি)
            'extraFacets' => $key === ChequeReports::KEY ? [
                Facets::pick('direction', __('accounts::cheque.direction'),
                    collect(['received', 'issued'])->mapWithKeys(fn (string $c) => [$c => __('accounts::cheque.state_'.$c)])->all(),
                    __('accounts::cheque.direction_all'))->look('violet', '⇄'),
                Facets::pick('status', __('accounts::cheque.status'),
                    collect(['pdc', 'due', 'pending', 'deposited', 'cleared', 'bounced', 'cancelled'])->mapWithKeys(fn (string $c) => [$c => __('accounts::cheque.state_'.$c)])->all(),
                    __('accounts::cheque.status_all'))->look('amber', '●'),
            ] : (isset(self::INFLOW_TABS[$slug]) ? ReportChoices::facets($definition) : []),
        ] + ($key === 'accounts.trial_balance' ? [
            // ⭐ রেওয়ামিল বিবরণী আকারে — দল, উপমোট, অবস্থার সারি; একই ইঞ্জিনের সারি থেকে (মালিক, ১৭ নভেম্বর ২০২৬)
            'statement' => app(TrialBalanceStatement::class)->build($request->only($definition->requestKeys())),
            'statementTable' => 'accounts::report.partials.trial-balance',
        ] : []) + $this->profitLossForm($request, $key, $result));
    }
}
