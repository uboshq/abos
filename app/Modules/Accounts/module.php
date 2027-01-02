<?php

declare(strict_types=1);
use App\Core\Contracts\DayCloseReminder;
use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Engines\Print\PaperSize;
use App\Core\Events\ApprovalDecided;
use App\Core\Events\ApprovalWithdrawn;
use App\Modules\Accounts\Dashboard\AccountsActivity;
use App\Modules\Accounts\Dashboard\AccountsDashboard;
use App\Modules\Accounts\Dashboard\AccountsWidgets;
use App\Modules\Accounts\Events\AccountFormOpened;
use App\Modules\Accounts\Events\AccountSaved;
use App\Modules\Accounts\Events\ChequeBounced;
use App\Modules\Accounts\Events\ChequeCleared;
use App\Modules\Accounts\Events\OpeningCapitalBooked;
use App\Modules\Accounts\Events\VoucherPosted;
use App\Modules\Accounts\Imports\BankStatementImporter;
use App\Modules\Accounts\Imports\ChartOfAccountsImporter;
use App\Modules\Accounts\Imports\FixedAssetOpeningImporter;
use App\Modules\Accounts\Imports\OpeningBalanceImporter;
use App\Modules\Accounts\Integrity\AccountsChecks;
use App\Modules\Accounts\Integrity\FixedAssetChecks;
use App\Modules\Accounts\Integrity\StockValueChecks;
use App\Modules\Accounts\Listeners\CancelTheHandoverOnWithdrawal;
use App\Modules\Accounts\Listeners\FinishTheAccountsPaperOnTheLastSignature;
use App\Modules\Accounts\Listeners\PostTheVoucherOnTheLastSignature;
use App\Modules\Accounts\Listeners\TellThePartyTheMoneyCame;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\AssetCapitalisationPaper;
use App\Modules\Accounts\Models\AssetCategory;
use App\Modules\Accounts\Models\AssetDisposalPaper;
use App\Modules\Accounts\Models\AssetEvent;
use App\Modules\Accounts\Models\AssetTransfer;
use App\Modules\Accounts\Models\AssetVerificationLine;
use App\Modules\Accounts\Models\CashCount;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Cheque;
use App\Modules\Accounts\Models\CostCenter;
use App\Modules\Accounts\Models\DepreciationEntry;
use App\Modules\Accounts\Models\DepreciationRun;
use App\Modules\Accounts\Models\FixedAsset;
use App\Modules\Accounts\Models\Loan;
use App\Modules\Accounts\Models\LoanInstalment;
use App\Modules\Accounts\Models\LoanMovement;
use App\Modules\Accounts\Models\MoneyCategory;
use App\Modules\Accounts\Models\MoneyTransfer;
use App\Modules\Accounts\Models\Note;
use App\Modules\Accounts\Models\PurchaseVoucherPaper;
use App\Modules\Accounts\Models\SalesVoucherPaper;
use App\Modules\Accounts\Models\TradeVoucher;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Models\YearClosing;
use App\Modules\Accounts\Phone\InterCompanyPaper;
use App\Modules\Accounts\Profile\AccountsProfile;
use App\Modules\Accounts\Reports\BranchDuesReports;
use App\Modules\Accounts\Reports\CoreReports;
use App\Modules\Accounts\Reports\Filters\AccountFilter;
use App\Modules\Accounts\Reports\Filters\AssetCategoryFilter;
use App\Modules\Accounts\Reports\Filters\CostCentreFilter;
use App\Modules\Accounts\Reports\FixedAssetReports;
use App\Modules\Accounts\Reports\OwnerSelfApprovedReport;
use App\Modules\Accounts\Services\AccountsOnlineMoneyBooks;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\TickerDayReminder;
use App\Modules\Accounts\Support\AccountsProcess;
use App\Modules\Accounts\Support\VoucherDesigns;
use App\Modules\Accounts\Support\VoucherPaper;
use App\Modules\Accounts\Widgets\BankReconcileSummary;
use App\Modules\Accounts\Widgets\ExpensesSummary;
use App\Modules\Accounts\Widgets\MoneyInHandSummary;
use App\Modules\Accounts\Widgets\ProfitSummary;

/**
 * Accounts — প্ল্যান সেকশন ১৯.২।
 *
 * সবচেয়ে ভারী মডিউল (Phase 4, ১৩–১৫ দিন) এবং সবার নিচের স্তর: বিক্রয়, ক্রয়,
 * বেতন — সবকিছুর হিসাব শেষমেশ এখানকার ledger_entries-এ এসে বসে। তাই এর
 * depends_on ফাঁকা; বাকি সবাই এর উপর দাঁড়ায়।
 *
 * ── নামটা "Accounts & Finance" ছিল, আর সেটা ২৯ আগস্টেই পুরনো হয়ে গেছে ──
 * ওই দিন মালিক অর্থকে আলাদা মডিউল করেছেন
 * (`docs/Accounts ও Finance — দুই মডিউলের ভাগ.md`), আর সীমারেখাটা এক
 * বাক্যের: **এটা কি খাতায় দাখিলা লেখে, নাকি টাকার সিদ্ধান্ত নেয়?**
 * খাতা লেখে → হিসাব। সিদ্ধান্ত নেয় → অর্থ।
 *
 * `app/Modules/Finance` তখনই তৈরি হয়েছে আর নিজেকে "Finance / অর্থ" বলে,
 * কিন্তু এখানকার নামটা বদলানো হয়নি। ফল: **পর্দায় "হিসাব ও অর্থ" আর তার
 * ঠিক পাশেই "অর্থ"** — একই শব্দ দুই জায়গায়, আর ব্যবহারকারী বুঝতে পারেন
 * না কোনটায় কী।
 *
 * নামের ভুল নীরব: কোনো টেস্ট লাল হয় না, কিছুই ভাঙে না — শুধু প্রতিদিন
 * প্রত্যেকে ভুল দরজা খোঁজেন। ২ সেপ্টেম্বর ২০২৬-এ মালিক নিজে ধরিয়ে দেন।
 */

return [
    'code' => 'accounts',

    'name' => [
        'en' => 'Accounts',
        'bn' => 'হিসাব',
    ],

    'version' => '1.0.0',

    /*
     * সাইডবারে কোথায় — নির্ভরতার ক্রম নয়, মানুষের ক্রম।
     *
     * খাতা আগে, তারপর তার উপর দাঁড়ানো অর্থ।
     *
     * দলগুলোর তালিকা আর কেন এটা `depends_on`-এর থেকে আলাদা:
     * [[ModuleDefinition::NAV_SECTIONS]].
     */
    // ⭐ এক করা মডিউল (মালিক, ২০ নভেম্বর ২০২৬) — কেবল মেনুতে কোথায় বসে; রুট, চাবি, ঠিকানা, ডাটা আগের মতো ([[MenuBuilder::settleGuestsIntoTheirHosts()]])
    'nav' => ['section' => 'finance', 'order' => 10, 'merged_label' => 'accounts::menu.merged_title'],

    'depends_on' => [
        /*
         * ⓘ ব্যাকআপ — অর্থের নিয়ন্ত্রণ পর্দা ব্যাকআপের অবস্থা দেখায়
         * ([[FinanceControlController]])। ⚠️ চক্র হয় না: Backup
         * কারও উপর দাঁড়ায় না (২১ সেপ্টেম্বর ২০২৬ — সীমারেখার নিরীক্ষা)।
         */
        'backup', ],

    'dashboard' => AccountsDashboard::class,

    // ⭐ চলন্ত বারে দিন বা মাস বন্ধ হয়নি — কোরের প্রশ্ন, হিসাবের উত্তর (মালিক, ১৮ নভেম্বর ২০২৬; [[TickerDayReminder]])
    'bindings' => [
        DayCloseReminder::class => TickerDayReminder::class,
        // ⭐ অনলাইনে নেওয়া টাকার রসিদ আর ফেরত — কমার্স হিসাব চেনে না ([[AccountsOnlineMoneyBooks]])
        OnlineMoneyBooks::class => AccountsOnlineMoneyBooks::class,
    ],

    // ⭐ ফোনের নিজের পর্দায় লেনদেনের তালিকা আর পাতা (মালিক, ১৭ অক্টোবর ২০২৬; [[PhonePaperRegistry]])
    'phone_papers' => [
        InterCompanyPaper::class,
    ],

    'menu' => [
        'dashboard' => [
            ['label' => 'accounts::dashboard.title', 'icon' => 'dashboard', 'route' => 'module.dashboard',
                'route_params' => ['module' => 'accounts'], 'permission' => 'accounts.view'],
        ],
        'master' => [
            ['label' => 'accounts::menu.chart_of_accounts', 'icon' => 'book', 'route' => 'accounts.coa.index', 'permission' => 'accounts.coa.view'],
            ['label' => 'accounts::menu.cash_tills', 'icon' => 'drawer', 'route' => 'accounts.till.index', 'permission' => 'accounts.till.view'],

            /*
             * ঋণ মাস্টারে, লেনদেনে নয়।
             *
             * একটা ঋণ একটা চুক্তি — বছরে একবার বসে, তারপর বছরের পর বছর
             * থাকে। রোজকার লেনদেন তার কিস্তিগুলো, আর সেগুলো ঋণের নিজের
             * পাতা থেকেই দেওয়া হয়।
             */
            ['label' => 'accounts::menu.loans', 'icon' => 'handover', 'route' => 'accounts.loan.index', 'permission' => 'accounts.loan.view', 'needs_setting' => 'accounts.full_process'],
        ],
        /*
         * পাঁচটা সারিই `accounts.report` চায়, `accounts.voucher.create` নয়।
         *
         * ── কী ভুল ছিল ──────────────────────────────────────────────
         * সারিগুলো চাইত `accounts.voucher.create`, অথচ রুটটা প্রয়োগ করে
         * `accounts.report` (VoucherController::middleware, index ও show)।
         * ফলে যে ক্যাশিয়ারের ভাউচার লেখার চাবি আছে কিন্তু রিপোর্টের নেই,
         * তিনি মেনুতে পাঁচটা সারি দেখতেন আর ক্লিক করলেই ৪০৩ পেতেন —
         * নিজের রোজকার কাজের পর্দায়।
         *
         * ── কেন মেনু বদলালো, রুট নয় ─────────────────────────────────
         * দুই দিকের যেকোনোটা বদলালেই কারও না কারও প্রবেশাধিকার বদলায়।
         * রুট বদলালে যাঁদের কেবল `accounts.report` আছে (হিসাবরক্ষক, যিনি
         * দেখেন কিন্তু লেখেন না) তাঁরা ভাউচারের তালিকা হারাতেন — আর সেটা
         * একটা ব্যবসায়িক সিদ্ধান্ত, বাগ সারানো নয়।
         *
         * মেনু বদলালে কেউ কিছু হারায় না: যিনি আগে পাতাটা খুলতে পারতেন
         * তিনি এখনো পারেন, শুধু যে সারিটা কোনোদিন কাজ করত না সেটা আর
         * দেখা যায় না।
         *
         * আলাদা `accounts.voucher.view` চাবি বসানোই সবচেয়ে পরিষ্কার হত,
         * কিন্তু তাতে পুরনো রোলগুলোয় নতুন চাবি বিলি করতে হত — সেটা
         * আলাদা কাজ, আর মালিকের সিদ্ধান্ত।
         */
        'transactions' => [
            /*
             * ⭐ ভাউচার তালিকা — মালিকের নির্দেশ, ১৯ সেপ্টেম্বর ২০২৬: *"Master-এর পাশে।"*
             *
             * ⚠️ আলাদা গ্রুপ নয়, এই গ্রুপের **প্রথম** সারি। ⛔ প্রথমে `'vouchers'`
             * নামে নতুন গ্রুপ বসানো হয়েছিল, আর গোটা অ্যাপ চালু হওয়ার সময়েই
             * ভেঙে ছিল — গ্রুপের নামগুলো কোরে বাঁধা (`ModuleDefinition::MENU_GROUPS`)।
             *
             * ⓘ `transactions`-এর সারিগুলো মডিউল-বারে আলাদা আলাদা বোতাম হয়ে
             * বসে, আর এই গ্রুপটা Master-এর ঠিক পরে — তাই প্রথম সারি মানেই
             * Master-এর পাশে। কোরে হাত দিতে হয়নি।
             */

            ['label' => 'accounts::menu.receipt', 'cluster' => 'vouchers', 'icon' => 'inbox', 'route' => 'accounts.voucher.index', 'route_params' => ['type' => 'receipt'], 'permission' => 'accounts.report'],
            ['label' => 'accounts::menu.payment', 'cluster' => 'vouchers', 'icon' => 'outbox', 'route' => 'accounts.voucher.index', 'route_params' => ['type' => 'payment'], 'permission' => 'accounts.report'],
            ['label' => 'accounts::menu.expense', 'cluster' => 'vouchers', 'icon' => 'wallet', 'route' => 'accounts.voucher.index', 'route_params' => ['type' => 'expense'], 'permission' => 'accounts.report'],
            ['label' => 'accounts::menu.journal', 'cluster' => 'vouchers', 'icon' => 'edit', 'route' => 'accounts.voucher.index', 'route_params' => ['type' => 'journal'], 'permission' => 'accounts.report'],
            // ⓘ Managio-তে নাম "ব্যাংক জমা ও টাকা স্থানান্তর" — কেবল নাম, ভাউচারের ধরন একই (মালিক, ২০ ডিসেম্বর ২০২৬)
            ['label' => config('abos.edition') === 'managio' ? 'accounts::menu.contra_shop' : 'accounts::menu.contra', 'cluster' => 'vouchers', 'icon' => 'swap', 'route' => 'accounts.voucher.index', 'route_params' => ['type' => 'contra'], 'permission' => 'accounts.report'],
            ['label' => 'accounts::menu.voucher_list', 'cluster' => 'vouchers', 'icon' => 'list', 'route' => 'accounts.voucher.list', 'permission' => 'accounts.report'],
            /*
             * ⭐ স্টক ছাড়া বিক্রয় ভাউচার (SV) আর ক্রয় ভাউচার (PUV) — মালিকের নকশা v5, ২৩ নভেম্বর ২০২৬। ⓘ কোম্পানির সুইচ
             * (`accounts.stock_free_vouchers`) বন্ধ থাকলে সারি নেই, ঠিকানাও বন্ধ ([[RefuseSwitchedOffScreens]]); মজুদ চালু কোম্পানিতে ডিফল্ট বন্ধ।
             */
            ['label' => 'accounts::trade.menu_sale', 'cluster' => 'vouchers', 'icon' => 'receipt', 'route' => 'accounts.trade_voucher.index',
                'route_params' => ['kind' => 'sale'], 'permission' => 'accounts.report', 'setting' => 'accounts.stock_free_vouchers', 'needs_setting' => 'accounts.full_process'],
            ['label' => 'accounts::trade.menu_purchase', 'cluster' => 'vouchers', 'icon' => 'receipt', 'route' => 'accounts.trade_voucher.index',
                'route_params' => ['kind' => 'purchase'], 'permission' => 'accounts.report', 'setting' => 'accounts.stock_free_vouchers', 'needs_setting' => 'accounts.full_process'],
            ['label' => 'accounts::menu.money_custody', 'icon' => 'lock', 'route' => 'accounts.custody', 'permission' => 'accounts.till.view', 'needs_setting' => 'accounts.full_process'],
            ['label' => 'accounts::menu.money_transfer', 'icon' => 'share', 'route' => 'accounts.transfer.index', 'permission' => 'accounts.transfer.create', 'needs_setting' => 'accounts.full_process'],
            /*
             * ⓘ টাকা সরানোর ঠিক পাশে, আর সেটা ইচ্ছাকৃত: দুইটাই "টাকা এক
             * জায়গা থেকে আরেক জায়গায়"। ⚠️ পার্থক্য একটাই, আর সেটাই সব —
             * এটা **কোম্পানির সীমানা** পেরোয়, তাই চাবিও আলাদা।
             */
            ['label' => 'accounts::menu.inter_company', 'icon' => 'handover', 'route' => 'accounts.inter_company.index', 'permission' => 'accounts.inter_company', 'needs_setting' => 'accounts.full_process'],
            ['label' => 'accounts::menu.cash_count', 'icon' => 'cash', 'route' => 'accounts.count.index', 'permission' => 'accounts.count.create', 'needs_setting' => 'accounts.full_process'],
            // ⭐ করণীয় — কোষাগারে জমা, মূসক-৬.৬, শেষ তারিখসহ (টাকা দেওয়ার মিল-তালিকা #৩; fe, ২২ অক্টোবর ২০২৬)
            ['label' => 'accounts::menu.obligations', 'icon' => 'clock', 'route' => 'accounts.obligation.index', 'permission' => 'accounts.obligation.view', 'needs_setting' => 'accounts.full_process'],
        ],
        'reports' => [
            // ⭐ দৈনিক খতিয়ান — জার্নাল ধরে, মালিকের অনুমোদিত নমুনা (১৬ ও ১৮ নভেম্বর ২০২৬; [[DayBookController]]); তারিখের পরিসরের পুরনো
            //   সমতল তালিকা `/accounts/reports/day-book` ঠিকানায় থাকে
            ['report_group' => 'books', 'label' => 'accounts::menu.day_book', 'icon' => 'calendar', 'route' => 'accounts.daybook', 'permission' => 'accounts.report'],
            // ⭐ দিন শেষের হিসাব — মালিকের অনুমোদিত নমুনা v7 ([[DayClosingController]])
            ['report_group' => 'books', 'label' => 'accounts::menu.day_closing', 'report_fold' => false, 'icon' => 'check-circle', 'route' => 'executive.dayclose', 'permission' => 'accounts.day_close.view'],
            /*
             * ⭐ মাস শেষের হিসাব — দিন-খাতার পাশে (মালিক, ১৭ নভেম্বর ২০২৬: নমুনা "Ok", "Sob ok")। ⓘ পাতাটা মালিকের কেন্দ্রের
             * ([[MonthCloseController]]) — বিক্রয়, মজুদ, ক্রয়, বেতন একসাথে পড়ে, আর হিসাব কারও উপর দাঁড়ায় না; দরজা এখানে।
             */
            ['report_group' => 'statements', 'label' => 'accounts::menu.month_close', 'report_fold' => false, 'icon' => 'calendar', 'route' => 'executive.month_close', 'permission' => 'accounts.report.month_close', 'needs_setting' => 'accounts.full_process'],
            // ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): ১৪টা রিপোর্ট রিপোর্ট সেন্টারে (`center_only`); রোজের বই, খতিয়ান আর আর্থিক বিবরণী মেনুতে
            ['label' => 'accounts::menu.all_reports', 'icon' => 'reports', 'route' => 'reports.center', 'route_params' => ['module' => 'accounts'], 'permission' => 'accounts.report'],
            ['report_group' => 'books', 'label' => 'accounts::menu.cash_book', 'icon' => 'cash', 'route' => 'accounts.report.show', 'route_params' => ['slug' => 'cash-book'], 'permission' => 'accounts.report'],
            ['report_group' => 'books', 'label' => 'accounts::menu.bank_book', 'icon' => 'building', 'route' => 'accounts.report.show', 'route_params' => ['slug' => 'bank-book'], 'permission' => 'accounts.report'],

            // "আজ কত টাকা ঢুকল" — নগদ বই বলে কোন ড্রয়ারে, এটা বলে কোন কাগজে
            ['center_only' => true, 'report_group' => 'money', 'label' => 'accounts::menu.inflow', 'icon' => 'refresh', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'inflow'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],

            // ⭐ মাসওয়ারি টাকা আসা-যাওয়া — মাস ধরে কোথা থেকে এল, কোথায় গেল, কত রইল (১ অক্টোবর ২০২৬)
            ['center_only' => true, 'report_group' => 'money', 'label' => 'accounts::menu.monthly_cash', 'icon' => 'calendar', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'monthly-cash'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],

            // ⭐ চেকের খাতা — কোন চেক কবে জমা, কোনটা ফেরত, হাতে আগামী তারিখের কত (রিপোর্ট সেন্টার ধাপ ৪)
            ['center_only' => true, 'report_group' => 'money', 'label' => 'accounts::menu.cheque_register', 'icon' => 'book', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'cheque-register'], 'permission' => 'accounts.report',
                // ⓘ চেক চললে নিজে থেকে ফেরে — নইলে কেউ চেক ভাঙাতে পারত না ([[AccountsProcess::chequesShown()]])
                'shown_when' => [AccountsProcess::class, 'chequesShown']],

            // ⭐ মালিকের নিজে পাকা করা কাগজ — নিজে লিখে নিজে অনুমোদন বা পোস্ট (মালিক, ২০ নভেম্বর ২০২৬; [[OwnerSelfApprovedReport]])
            ['center_only' => true, 'report_group' => 'analysis', 'label' => 'accounts::menu.owner_self_approved', 'icon' => 'check-circle', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'owner-self-approved'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],

            // ⭐ পক্ষভিত্তিক লক্ষ্য বনাম আদায় — মালিক, ১৪ অক্টোবর ২০২৬ (রিপোর্টটা Sales-এর, দরজা এখানেও)
            ['center_only' => true, 'report_group' => 'analysis', 'label' => 'accounts::menu.party_target', 'icon' => 'wallet', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'party-target'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],
            ['center_only' => true, 'report_group' => 'analysis', 'label' => 'accounts::menu.party_target_areas', 'icon' => 'globe', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'party-target-areas'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],

            // ⭐ খরচের বিশ্লেষণ — কোন খাতে হঠাৎ বাড়ল, সবচেয়ে বড় খরচ কত (রিপোর্ট সেন্টার ধাপ ৪)
            ['report_group' => 'analysis', 'label' => 'accounts::expense.title', 'icon' => 'reports', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'expense-analysis'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],

            // ⭐ ভ্যাট সারাংশ — মাস ধরে ([[VatSummaryReport]])
            ['report_group' => 'analysis', 'center_only' => true, 'label' => 'accounts::vat_summary.title', 'icon' => 'reports', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'vat-summary'], 'permission' => 'accounts.report'],

            /*
             * কোন কেন্দ্রে কত — "কোন রুট লাভজনক" প্রশ্নের কাগজ।
             *
             * ⚠️ এই সারিটা একবার উপরের সারির **ভিতরে** ঢুকে গিয়েছিল —
             * সহোদর নয়, নেস্টেড। `php -l` সবুজ ছিল, কারণ সিনট্যাক্স
             * নিখুঁত; কেবল অর্থটা ভুল। ফল: রিপোর্টটার ইঞ্জিন ও রুট আছে,
             * **কিন্তু মেনুতে দরজা নেই** — ঠিক যে ধরনের বাগ এই দল
             * খুঁজে বেড়ায় (৩ সেপ্টেম্বর ২০২৬, A3 ফাইল পড়তে গিয়ে ধরে)।
             */
            ['center_only' => true, 'report_group' => 'analysis', 'label' => 'accounts::menu.by_cost_centre', 'icon' => 'columns', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'by-cost-centre'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],

            /*
             * ⭐ প্রকল্পভিত্তিক খতিয়ান — মানচিত্র §১৮, ২০ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ উপরেরটার পাশেই, কারণ দুইটা একই মাত্রার দুই প্রশ্ন:
             * ওটা বলে "কোন প্রকল্পে মোট কত", এটা বলে "সেই টাকাটা
             * কোথায় গেল"। ⚠️ সারিটা মেনুতে বসানোর একই মুহূর্তে
             * SLUGS-এও বসেছে — আগে দুইবার এই সেতুটা ভুলে যাওয়ায়
             * রিপোর্ট তৈরি থেকেও পর্দায় পৌঁছায়নি।
             */
            ['center_only' => true, 'report_group' => 'books', 'label' => 'accounts::menu.project_ledger', 'icon' => 'columns', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'project-ledger'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],

            /*
             * ⭐ কোন খাতে কত খরচ — অর্থ মডিউল থেকে এখানে।
             *
             * ⚠️ অনুমতি ইচ্ছাকৃতভাবে `accounts.report`, `.final` নয় —
             * রোজ খরচ লেখেন ডিপো ম্যানেজার, আর তাঁর লাভ-ক্ষতি দেখার
             * অনুমতি থাকে না। ⓘ এই পাতায় লাভ বা মূলধনের কোনো
             * সংখ্যা নেই, কেবল খরচ।
             */
            ['center_only' => true, 'report_group' => 'analysis', 'label' => 'accounts::menu.expense_by_head', 'icon' => 'wallet', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'expense-by-head'], 'permission' => 'accounts.report.final'], // ⛔ অডিট ম১৩/ম১৮
            /*
             * ⭐ আয়ের আয়না — ২০ সেপ্টেম্বর ২০২৬, মানচিত্রের §১০। খরচের
             * পাতার ঠিক পাশে, কারণ প্রশ্ন দুইটা একসাথেই ওঠে: কোন খাতে কত
             * গেল, আর কোন খাত থেকে কত এল।
             */
            ['center_only' => true, 'report_group' => 'analysis', 'label' => 'accounts::menu.income_by_head', 'icon' => 'star', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'income-by-head'], 'permission' => 'accounts.report.final', 'needs_setting' => 'accounts.full_process'], // ⛔ অডিট ম১৩/ম১৮
            ['report_group' => 'books', 'label' => 'accounts::menu.ledger', 'icon' => 'list', 'route' => 'accounts.report.show', 'route_params' => ['slug' => 'ledger'], 'permission' => 'accounts.report'],
            // ⭐ কাস্টমার ও সাপ্লায়ার লেজার — খতিয়ানের পাশে (মালিক, ৩ অক্টোবর ২০২৬: "একাউন্টসে কাস্টমার লেজার দিতে হবে জরুরি")
            ['report_group' => 'books', 'label' => 'accounts::party_ledger.customer_title', 'icon' => 'customer', 'route' => 'accounts.report.show', 'route_params' => ['slug' => 'customer-ledger'], 'permission' => 'accounts.report'],
            ['report_group' => 'books', 'label' => 'accounts::party_ledger.supplier_title', 'icon' => 'list', 'route' => 'accounts.report.show', 'route_params' => ['slug' => 'supplier-ledger'], 'permission' => 'accounts.report'],
            // ⭐ ব্যক্তির লেজার — মালিক, ৫ অক্টোবর ২০২৬
            ['center_only' => true, 'report_group' => 'books', 'label' => 'accounts::party_ledger.person_title', 'icon' => 'list', 'route' => 'accounts.report.show', 'route_params' => ['slug' => 'person-ledger'], 'permission' => 'accounts.report'],
            /*
             * ⛔ প্রদেয় হাম্মালির সারি এখানে নয় — পাতাটা অর্থের, চাবিও অর্থের (`finance.expense.view`), আর মডিউল অন্যের চাবিতে মেনু-সারি
             *   বসাতে পারে না ([[ModuleDefinition]] বুট-পাহারা; Mac run of 65a8e55b3: গোটা অ্যাপ বুটেই থেমেছিল)। পাতাটা অর্থের মেনুতে আর
             *   দিন শেষের হিসাবের লিংকে আছে (মালিক, ১৮ নভেম্বর ২০২৬: "ওকে")।
             */
            ['report_group' => 'statements', 'label' => 'accounts::menu.trial_balance', 'icon' => 'scale', 'route' => 'accounts.report.show', 'route_params' => ['slug' => 'trial-balance'], 'permission' => 'accounts.report.final'], // ⛔ অডিট ম১৩/ম১৮
            // ⭐ বছর-শেষের রেওয়ামিল — সমন্বয়ের আগে, সমন্বয়, পরে, আগের বছর-শেষ (মালিক, ১৭ নভেম্বর ২০২৬)
            ['report_group' => 'statements', 'label' => 'accounts::fs.ytb.title', 'icon' => 'scale', 'route' => 'accounts.year_end_trial_balance', 'permission' => 'accounts.report.final', 'needs_setting' => 'accounts.full_process'],
            // ⭐ খাতা মেলানো — রিপোর্ট সেন্টার ধাপ ৬ (মালিক, ১ অক্টোবর ২০২৬)
            ['center_only' => true, 'report_group' => 'money', 'label' => 'accounts::branch_dues.title', 'icon' => 'scale', 'route' => 'accounts.report.show', 'route_params' => ['slug' => 'branch-dues'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],

            /*
             * খাতা নিজেই মেলে কি না — রেওয়ামিলের ঠিক নিচে।
             *
             * ক্রমটা ইচ্ছাকৃত: রেওয়ামিল দেখে সন্দেহ হলে পরের সারিটাই
             * বলে দেয় কোথায় ভেঙেছে। উপরে বসালে রোজকার রিপোর্টগুলোর
             * আগে একটা পর্দা পড়ত যেটা বছরে কয়েকবার লাগে।
             */
            ['report_group' => 'checks', 'label' => 'accounts::menu.books_check', 'icon' => 'check-circle', 'route' => 'accounts.integrity', 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],
            /*
             * খাতার নিয়ন্ত্রণ — এক গুচ্ছে, খাতার যাচাইয়ের পাশে (২০ সেপ্টেম্বর
             * ২০২৬)। নম্বর সিরিজের পর্দা সেটিংসের চাবিতে, তাই সেটা মেনুতে নেই;
             * নম্বর সিরিজের পাতা আর ফিন্যান্স মানচিত্র থেকে যাওয়া যায়।
             */
            ['report_group' => 'checks', 'label' => 'accounts::menu.posting_monitor', 'cluster' => 'control', 'icon' => 'refresh', 'route' => 'accounts.control.posting', 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],
            ['report_group' => 'checks', 'label' => 'accounts::menu.month_end', 'report_fold' => false, 'cluster' => 'control', 'icon' => 'calendar', 'route' => 'accounts.control.month_end', 'permission' => 'accounts.report'],
            ['report_group' => 'checks', 'label' => 'accounts::menu.background_jobs', 'report_fold' => false, 'cluster' => 'control', 'icon' => 'clock', 'route' => 'accounts.control.jobs', 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],
            ['center_only' => true, 'report_group' => 'checks', 'label' => 'accounts::posting_map.title', 'icon' => 'book', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'posting-map'], 'permission' => 'accounts.report', 'needs_setting' => 'accounts.full_process'],
            ['report_group' => 'statements', 'label' => 'accounts::menu.profit_loss', 'icon' => 'star', 'route' => 'accounts.report.final.profit_loss', 'permission' => 'accounts.report.final'],
            // ⭐ শাখা পাশাপাশি — নির্বাহী পাতা আর শাখাভিত্তিক লাভ-ক্ষতি (রিপোর্ট সেন্টার ধাপ ২, ২ অক্টোবর ২০২৬)
            ['center_only' => true, 'report_group' => 'money', 'label' => 'accounts::branches.title', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'branches'], 'permission' => 'accounts.report.final', 'needs_setting' => 'accounts.full_process'],
            /*
             * স্থিতিপত্রের নিজের রুট — সাধারণ রিপোর্টের slug নয়।
             *
             * ওটা রিপোর্ট-ইঞ্জিনের সাধারণ টেবিল আঁকত: ডেবিট/ক্রেডিট
             * কলাম, সমতল তালিকা, উপমোট ছাড়া, দায়ের সারি ছাড়া, আর
             * মোট শূন্য না হয়ে। মালিক ৩০ আগস্ট ২০২৬-এ ধরিয়ে দিলেন।
             */
            ['report_group' => 'statements', 'label' => 'accounts::menu.balance_sheet', 'icon' => 'grid', 'route' => 'accounts.balance_sheet', 'permission' => 'accounts.report.final'],
            ['report_group' => 'statements', 'label' => 'accounts::menu.cash_flow', 'icon' => 'refresh', 'route' => 'accounts.report.final.cash_flow', 'permission' => 'accounts.report.final', 'needs_setting' => 'accounts.full_process'],
            // ⭐ মালিকানা-স্বত্বের পরিবর্তনের বিবরণী — IAS 1.10(c), 1.106 (ERP ১০০%-এর হিসাবের ফাঁক #৬, ২০ অক্টোবর ২০২৬)
            ['report_group' => 'statements', 'label' => 'accounts::menu.equity_statement', 'icon' => 'grid', 'route' => 'accounts.equity_statement', 'permission' => 'accounts.report.final', 'needs_setting' => 'accounts.full_process'],
            /*
             * ⓘ চূড়ান্ত হিসাবগুলোর পরেই, আর সেটা ইচ্ছাকৃত: গ্রুপের ছবিটা
             * এক কোম্পানির লাভ-ক্ষতি ও স্থিতিপত্র পড়ার **পরের** প্রশ্ন,
             * আগের নয়।
             */
            ['center_only' => true, 'report_group' => 'statements', 'label' => 'accounts::menu.group_report', 'icon' => 'building', 'route' => 'accounts.group_report', 'permission' => 'accounts.report.group', 'needs_setting' => 'accounts.full_process'],
        ],
        'settings' => [
            // বছর সমাপনী রোজকার কাজ নয়, তাই সেটিংসের সাথে — আর অনুমতিও
            // চূড়ান্ত হিসাবের, কারণ এটা বছরের ফল চূড়ান্ত করে দেয়
            /*
             * চেকের খাতা — লেনদেনের ঘরে, কারণ ওটা রোজকার কাজ।
             *
             * "আজ কোন চেকগুলো পাশ হওয়ার কথা" প্রশ্নটা প্রতিদিন সকালে
             * ওঠে, বছরে একবার নয়।
             */
            ['label' => 'accounts::menu.cheques', 'icon' => 'challan', 'route' => 'accounts.cheque.index', 'permission' => 'accounts.cheque.view', 'shown_when' => [AccountsProcess::class, 'chequesShown']],
            // ⭐ চেক ছাপা — চেকের খাতার পাশে (মালিকের নমুনা, ১০ নভেম্বর ২০২৬): ছাপা চেকের খাতা, শুধু চেক ছাপা (হিসাব ছাড়া), বই ও মাপ
            ['label' => 'accounts::cheque_print.menu_log', 'icon' => 'book', 'route' => 'accounts.cheque.print.log', 'permission' => 'accounts.cheque.view', 'shown_when' => [AccountsProcess::class, 'chequesShown']],
            ['label' => 'accounts::cheque_print.menu', 'icon' => 'challan', 'route' => 'accounts.cheque.print.free', 'permission' => 'accounts.cheque.print_free', 'shown_when' => [AccountsProcess::class, 'chequesShown']],
            ['label' => 'accounts::cheque_print.menu_setup', 'master_list' => true, 'icon' => 'settings', 'route' => 'accounts.cheque.print.setup', 'permission' => 'accounts.cheque.layout', 'shown_when' => [AccountsProcess::class, 'chequesShown']],
            /*
             * ⭐ ডেবিট ও ক্রেডিট নোট — মানচিত্র §৭, ২০ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ লেনদেনের ঘরে, চেকের পাশে — রোজকার কাজ। ⚠️ সারিটা মেনুতে
             * বসানোর একই মুহূর্তে রুটও বসেছে; আগে দুইবার এই সেতুটা ভুলে
             * যাওয়ায় পর্দা তৈরি থেকেও কেউ পৌঁছাতে পারেনি।
             */
            /*
             * ⭐ তিন সারি, তিনটা তালিকা — মালিকের নকশা v5 (২৩ নভেম্বর ২০২৬): ক্রেডিট নোট আর গ্রাহকের ডেবিট নোট "পাওনা"-য়, সরবরাহকারীর
             * ডেবিট নোট "দেনা"-য় ([[resources/menu-look.php]])। ⓘ চাবি একই (`accounts.note.view`); পুরনো ঠিকানা দিক ধরে নতুনটায় যায়।
             */
            ['label' => 'accounts::note.menu_cn', 'icon' => 'challan', 'route' => 'accounts.note.cn.index', 'permission' => 'accounts.note.view', 'needs_setting' => 'accounts.full_process'],
            ['label' => 'accounts::note.menu_cdn', 'icon' => 'challan', 'route' => 'accounts.note.cdn.index', 'permission' => 'accounts.note.view', 'needs_setting' => 'accounts.full_process'],
            ['label' => 'accounts::note.menu_dn', 'icon' => 'challan', 'route' => 'accounts.note.dn.index', 'permission' => 'accounts.note.view', 'needs_setting' => 'accounts.full_process'],
            // ⭐ ড্যামেজ পাসের তালিকা — ডিপোর ব্যবসার আলাদা কাজ, কোম্পানির সুইচে (ডিফল্ট বন্ধ; মালিক, ২৫ ডিসেম্বর ২০২৬; [[DamagePassService]])
            ['label' => 'accounts::damage_pass.menu', 'icon' => 'challan', 'route' => 'accounts.damage_pass.index', 'permission' => 'accounts.note.view',
                'setting' => 'accounts.damage_pass', 'needs_setting' => 'accounts.full_process'],

            ['label' => 'accounts::menu.reconciliations', 'icon' => 'check-circle', 'route' => 'accounts.reconciliation.index', 'permission' => 'accounts.reconciliation.view', 'needs_setting' => 'accounts.full_process'],
            // ⓘ স্থায়ী সম্পদের পর্দা আর রিপোর্ট নিজের রেলে — সিস্টেম অ্যাডমিনের ঠিক নিচে ([[FixedAssets/module.php]]; মালিক, ১০ অক্টোবর ২০২৬)
            ['label' => 'accounts::menu.periods', 'icon' => 'clock', 'route' => 'accounts.period.index', 'permission' => 'accounts.period.close', 'needs_setting' => 'accounts.full_process'],
            ['label' => 'accounts::menu.year_end', 'route' => 'accounts.year_end.index', 'permission' => 'accounts.report.final'],
            ['label' => 'accounts::menu.settings', 'route' => 'accounts.settings', 'permission' => 'accounts.manage'],
        ],
    ],

    'permissions' => [
        'accounts.view',
        'accounts.manage',
        'accounts.coa.view',
        'accounts.coa.manage',
        'accounts.voucher.create',
        'accounts.voucher.update',
        'accounts.voucher.delete',
        // ⭐ ব্যাংক ফাইল (BEFTN) নামানো — প্রাপকের পুরো হিসাব নম্বর, তাই নিজের চাবি (fe, ২৫ অক্টোবর ২০২৬; লাইভে 2027_04_04 মাইগ্রেশন দেয়)
        'accounts.voucher.bank_file',
        /*
         * ⛔ `accounts.voucher.approve` তোলা হলো — ২১ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ নামটা ছিল, কিন্তু কোথাও যাচাই হত না — অর্থাৎ ভূমিকার পর্দায়
         * **একটা অনুমোদনের অধিকার যেটা কিছুই আটকায় না**। ⛔ সেটা অকেজো
         * নয়, মিথ্যা: কেউ ঘরটা টিক দিয়ে ভাবতেন অনুমোদনের ক্ষমতা দেওয়া
         * হলো, অথচ কিছুই বদলাত না (abos-8b-র অডিট, চ৩)।
         *
         * ⓘ অনুমোদন সত্যিই আছে, কিন্তু অন্য পথে: নিচের `approvals`
         * ছকে ঘোষণা, আর কাজটা [[App\Core\Services\DocumentApproval]]-এর।
         * ⚠️ দুইটা ব্যবস্থা পাশাপাশি রাখলে একদিন কেউ ভুলটায় ভরসা করত।
         */

        /*
         * পেছনের তারিখে এন্ট্রি — জানালার বাইরেও।
         *
         * ── নামটা বদলানো হয়েছে, আর কেন ─────────────────────────────
         * আগে এটার নাম ছিল `accounts.voucher.backdate`, আর সেটা
         * **কোথাও ব্যবহার হত না** — ঘোষিত, অথচ মৃত। এখন তালাটা সত্যি
         * (`OpenPeriod`), আর সেটা কেবল ভাউচার নয়, বিক্রয়-ক্রয়-বেতন
         * সব কাগজেই খাটে। তাই নামেও "voucher" থাকা মিথ্যা হত।
         *
         * এটা মাসের তালা ডিঙাতে পারে না — সেটা ইচ্ছাকৃত। এটা কেবল
         * রোজকার জানালাটা খোলে, যাতে পুরনো বিল বসানোর দায়িত্ব যাঁর,
         * তিনি তারিখ বদলে না লিখে সত্যি তারিখটাই লিখতে পারেন।
         */
        'accounts.backdate.override',

        /*
         * মাস বন্ধ করা আর খোলা — দুইটা আলাদা চাবি।
         *
         * বন্ধ করা রোজকার শৃঙ্খলা; খোলা একটা ব্যতিক্রম। এক চাবি হলে
         * তালাটা আর তালা নয় — এক মুহূর্তের জন্য খুলে এন্ট্রি বসিয়ে
         * আবার বন্ধ করে দেওয়া যেত।
         */
        'accounts.cheque.view',
        'accounts.cheque.manage',
        // ⭐ চেক ছাপা (১০ নভেম্বর ২০২৬): ভাউচারের চেক ছাপা · হিসাব ছাড়া চেক ছাপা · চেক বই ও মাপ বসানো — তিনটা আলাদা চাবি
        'accounts.cheque.print',
        'accounts.cheque.print_free',
        'accounts.cheque.layout',

        /*
         * মিলকরণেও তিনটা চাবি, আর কারণটা মাস বন্ধ করার মতোই।
         *
         * দেখা আর মেলানো আলাদা, কারণ মেলানো একটা দাবি: "আমি ব্যাংকের
         * কাগজের সাথে মিলিয়ে দেখেছি"। আর খোলা তৃতীয় চাবি, কারণ বন্ধ
         * করা মিলকরণ খোলা মানে গত মাসের বন্ধ করা অঙ্কটা আবার নড়ানো —
         * এক চাবি হলে যিনি মেলান তিনিই নিজের কাজ মুছে ফেলতে পারতেন।
         */
        /*
         * সম্পদের খাতা দেখা আর অবচয় চালানো — দুইটা আলাদা চাবি।
         *
         * দেখা রোজকার; চালানো মাসে একবার, আর ওটা খতিয়ানে সারি বসায়।
         * এক চাবি হলে যে কেউ যেকোনো দিন অবচয় বসিয়ে দিতে পারতেন।
         */
        'accounts.asset.view',
        'accounts.asset.manage',
        /*
         * ⭐ ABOS-এর আগে কেনা সম্পদের তালিকা একবারে তোলা — নিজের চাবি আর নিজের সই (স্থায়ী সম্পদ ধাপ ১, মালিক,
         * ১০ অক্টোবর ২০২৬)। ⓘ পুরনো খাতার জের আর এ পর্যন্ত ক্ষয় একসাথে বসে — রোজকার "সম্পদ যোগ"-এর চাবিতে নয়।
         */
        'accounts.asset.import',
        // ⭐ সরেজমিন গোনা — গুদামের মানুষ গোনেন, সম্পদ বদলাতে পারেন না (স্থায়ী সম্পদ ধাপ ৪)
        'accounts.asset.verify',

        'accounts.note.view',
        'accounts.note.manage',
        'accounts.reconciliation.view',
        'accounts.reconciliation.manage',
        'accounts.reconciliation.reopen',

        'accounts.period.close',
        'accounts.period.reopen',
        /*
         * ⛔ বছর বন্ধের নিজের চাবি — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬ (হিসাব ⚠️৭; [[ClosingTheYearHasItsOwnKeyTest]])।
         * ⓘ আগে দরজা ছিল `accounts.report.final` — চূড়ান্ত হিসাব **দেখার** চাবি। যিনি কেবল লাভ-ক্ষতি দেখেন তিনিও বছর বন্ধ করে
         * আয়-ব্যয় শূন্য করতে পারতেন। চালু কোম্পানিতে চাবিটা পায় কেবল যার মাস বন্ধের চাবি আছে (মাইগ্রেশন ২০২৭_০২_১৫)।
         */
        'accounts.year.close',
        'accounts.report',
        'accounts.report.final',
        /*
         * ⭐ মাস শেষের হিসাব — নিজের চাবি (মালিক, ১৭ নভেম্বর ২০২৬)। ⓘ পাতায় লাভ-ক্ষতি, মুনাফার হার আর মজুদের দাম আছে, তাই চাবিটা
         * পান যাঁদের চূড়ান্ত হিসাবের চাবি আছে (নতুন কোম্পানিতে হিসাবরক্ষক; চালু কোম্পানিতে মাইগ্রেশন ২০২৭_০৪_১৮)। ⛔ ম্যানেজারের ছাঁচে নয় —
         * তাঁর কাছে লাভ-ক্ষতি আর খরচের অঙ্ক ইচ্ছা করে নেই।
         */
        'accounts.report.month_close',

        /*
         * ⭐ দিন শেষের হিসাব — মালিকের অনুমোদিত নমুনা v7 (১৬ নভেম্বর ২০২৬; ১৮ নভেম্বর: "এখনই করে লাইভে দাও")।
         * ⓘ দেখা আর দিন বন্ধ করা আলাদা চাবি: কাগজে দিনের লাভ থাকে, আর বন্ধ করলে ঐ দিনে লেখা আটকায় ([[OpenPeriod]])।
         */
        'accounts.day_close.view',
        'accounts.day_close.close',
        // ⭐ দিন আবার খোলা — কোনো ছাঁচে নয়; মালিক (সুপার অ্যাডমিন) আর যাঁকে তিনি দেন (১৮ নভেম্বর ২০২৬)
        'accounts.day_close.reopen',

        /*
         * ⭐ গ্রুপের হিসাবের নিজের চাবি — ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ `accounts.report.final` যথেষ্ট নয়, আর সেটা ইচ্ছাকৃত।
         * ⚠️ বাকি প্রতিটা রিপোর্ট **একটা** কোম্পানির ভিতরে থাকে; এই
         * পাতাটা সীমানা পেরোয়। ⓘ যিনি ADI-র চূড়ান্ত হিসাব দেখতে পারেন
         * তিনি স্বয়ংক্রিয়ভাবে TCL ও DEM-এর যোগফলও দেখবেন — এটা ধরে
         * নেওয়া যায় না, মালিকই ঠিক করবেন।
         *
         * ⓘ চাবিটা "সব কোম্পানি" খোলে না — কেবল পাতাটা খোলে, আর পাতা
         * দেখায় তাঁর নিজের `company_user` সারিগুলোই
         * ([[GroupLedgerService]])।
         */
        'accounts.report.group',

        /*
         * ⛔ ভাই-কোম্পানির টাকা — নিজের চাবি, ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ `accounts.voucher.create` যথেষ্ট নয়: এই পর্দাটা **অন্য
         * কোম্পানির খাতায় দাখিলা লেখে**। ⓘ বাকি প্রতিটা লেখার পর্দা
         * নিজের কোম্পানির ভেতরে থাকে, তাই রোজ ভাউচার লেখেন এমন কারো
         * হাতে এটা আপনাআপনি চলে যাওয়া উচিত নয়।
         *
         * ⓘ চাবিটা "সব কোম্পানি" খোলে না — [[InterCompanyService]]
         * প্রতিটা লেখার আগে দেখে নেয় ব্যবহারকারী **দুইটা কোম্পানিতেই**
         * আছেন কি না (`company_user` পিভট)।
         */
        'accounts.inter_company',
        'accounts.till.view',

        /*
         * ঋণের নিজের চাবি।
         *
         * একটা ঋণ বসানো মানে দায় জন্মানো আর টাকা ঢোকা — দুইটাই
         * প্রতিষ্ঠানের সবচেয়ে বড় সিদ্ধান্তের একটা। যিনি রোজ ভাউচার
         * লেখেন তাঁর হাতে এটা থাকা উচিত নয়।
         */
        'accounts.loan.view',
        'accounts.loan.manage',
        'accounts.till.manage',
        'accounts.transfer.create',
        'accounts.transfer.confirm',
        // ⭐ অন্যের পাঠানো, এখনো না-নেওয়া হস্তান্তর বাতিল (১৭ অক্টোবর ২০২৬; [[MoneyTransferService::assertMayCancel()]])
        'accounts.transfer.manage',
        'accounts.count.create',
        'accounts.count.approve',
        // ⭐ করণীয় — দেখা, আর "করা হয়েছে" (চালান বা সনদের নম্বরসহ, নিরীক্ষায়)
        'accounts.obligation.view',
        'accounts.obligation.update',
    ],

    /* নতুন ইনস্টলে (§৫): Manager হিসাব দেখা ও রিপোর্ট (ভাউচার বানানো accountant-এর)। */
    'role_templates' => [
        /*
         * কাউন্টার — প্রতিটা কোম্পানিতে ডিফল্টে। মালিক, ২৭ সেপ্টেম্বর ২০২৬: *"bosiye daw"*।
         * ⓘ কাউন্টারের কর্মী সব ডিলার দেখেন (মালিক, ২৬ সেপ্টেম্বর) — নাহলে বিল করবেন কীভাবে।
         */
        'Counter' => [
            'accounts.till.view',
        ],
        /*
         * ⭐ হিসাবরক্ষক — প্রতিটা কোম্পানিতে ডিফল্টে থাকে। মালিকের নির্দেশ, ২৭
         * সেপ্টেম্বর ২০২৬: *"Accountant role by defolt erp te create thakbe"*।
         * ⓘ জমার দাবির মঞ্জুরি কেবল তাঁর (মালিক, ২৬ সেপ্টেম্বর)।
         */
        'Accountant' => [
            'accounts.view',
            'accounts.report',
            /*
             * ⭐ চূড়ান্ত হিসাব — অডিট ম১৩/ম১৮ (১০ অক্টোবর ২০২৬): রেওয়ামিল, খাত-ধরে আয়-খরচ আর ড্যাশবোর্ডের আয়-খরচ-ব্যাংকের
             * অঙ্ক এখন এই চাবির পেছনে। ⓘ ছাঁচ কেবল নতুন কোম্পানিতে লাগে — লাইভের হিসাবরক্ষককে দিতে হয় ভূমিকার পর্দা থেকে।
             */
            'accounts.report.final',
            // ⭐ মাস শেষের হিসাব — চূড়ান্ত হিসাবের পাশে (১৭ নভেম্বর ২০২৬)
            'accounts.report.month_close',
            'accounts.report.group',
            'accounts.voucher.create',
            'accounts.voucher.update',
            // ⭐ পরিশোধ পাকা করেন যিনি, তিনিই ব্যাংক ফাইল নামান (নতুন কোম্পানির ছাঁচ)
            'accounts.voucher.bank_file',
            'accounts.cheque.view',
            'accounts.cheque.manage',
            'accounts.cheque.print',
            'accounts.till.view',
            'accounts.till.manage',
            'accounts.transfer.create',
            'accounts.transfer.confirm',
            'accounts.reconciliation.view',
            'accounts.reconciliation.manage',
            'accounts.coa.view',
            'accounts.note.view',
            'accounts.loan.view',
            'accounts.asset.view',
            'accounts.obligation.view',
            'accounts.obligation.update',
            // ⭐ দিন শেষের হিসাব — দেখা আর দিন বন্ধ (১৮ নভেম্বর ২০২৬)
            'accounts.day_close.view',
            'accounts.day_close.close',
        ],
        'Manager' => ['accounts.view', 'accounts.report', 'accounts.day_close.view'],
    ],

    'doc_types' => [
        /*
         * ⭐ ডেবিট ও ক্রেডিট নোট — মানচিত্র §৭, ২০ সেপ্টেম্বর ২০২৬।
         * ⓘ দুইটা আলাদা ক্রম, কারণ গ্রাহকের কাগজ আর সরবরাহকারীর কাগজ
         * আলাদা করে গোনা হয় — এক ক্রমে থাকলে "এ মাসে কয়টা ক্রেডিট নোট"
         * প্রশ্নের উত্তর নম্বর দেখে বলা যেত না।
         */
        'CN' => 'accounts::note.credit_note',
        'DN' => 'accounts::note.debit_note',
        // ⭐ স্টক ছাড়া বিক্রয় ভাউচার আর ক্রয় ভাউচার — নিজের ক্রম SV-0001, PUV-0001 (নকশা v5, ২৩ নভেম্বর ২০২৬)
        'SV' => 'accounts::trade.doc_sale',
        // ⭐ ড্যামেজ পাসের তালিকা — নিজের ক্রম DMP-0001; সারির নোটগুলো CN-এর ক্রমেই (২৫ ডিসেম্বর ২০২৬)
        'DMP' => 'accounts::damage_pass.doc',
        'PUV' => 'accounts::trade.doc_purchase',
        'CHQ' => 'accounts::doc.cheque',
        'RV' => 'accounts::doc.receipt_voucher',
        'PV' => 'accounts::doc.payment_voucher',
        'EV' => 'accounts::doc.expense_voucher',
        'JV' => 'accounts::doc.journal_voucher',
        'CV' => 'accounts::doc.contra_voucher',
        'MT' => 'accounts::doc.money_transfer',
        // ⭐ উল্টো কাগজ — পাকা ভাউচার আর নোটের, নিজের ক্রম REV-0001 (মালিকের সংস্করণ ২, ৪ অক্টোবর ২০২৬)
        'REV' => 'accounts::reversal.doc',
        'CC' => 'accounts::doc.cash_count',
        // ⭐ দায়িত্ব হস্তান্তর — TH-… (অডিট ম৮)
        'TH' => 'accounts::doc.till_handover',

        /*
         * ক্যাশ টিলের কোড — মালিকের নির্দেশ (২০২৬-০৭ তারিখ ৭): কোড অটো।
         *
         * টিল একটা জায়গা, একটা ড্রয়ার — তার কোডে কোনো অর্থ নেই, শুধু
         * পরিচয়। খাতের কোড (১১০১ = হাতে নগদ) এই তালিকায় নেই: ওখানে
         * সংখ্যাটাই হিসাবের কাঠামো।
         */
        'TIL' => 'accounts::doc.till_code',

        // ঋণ — LN-2026-2027-0001
        'LN' => 'accounts::doc.loan',

        // স্থায়ী সম্পদ — FA-2026-2027-0001
        'FA' => 'accounts::doc.fixed_asset',
        // ⭐ মাসের অবচয়ের দৌড় — শাখায় একটা কাগজ, FAD-… (স্থায়ী সম্পদ ধাপ ২)
        'FAD' => 'accounts::doc.depreciation_run',
        // ⭐ সম্পদের ঘটনা — সংযোজন, মেরামত, পুনর্মূল্যায়ন, দাম পড়া, FAE-… (স্থায়ী সম্পদ ধাপ ৩)
        'FAE' => 'accounts::doc.asset_event',
        // ⭐ সরেজমিন গোনার অভিযান, FAV-… (স্থায়ী সম্পদ ধাপ ৪)
        'FAV' => 'accounts::doc.asset_verification',

        // ⭐ খোলা জের — OB-0001, নিজের ক্রম (ভাউচারের পরিকল্পনা ৩ঘ, ৭ অক্টোবর ২০২৬; [[OpeningBalanceService::SERIES]])
        'OB' => 'accounts::doc.opening_balance',
    ],

    /*
     * Drill-down মানচিত্র — নিয়ম ১।
     *
     * পাঁচটা ভাউচারের ধরন আলাদা করে লেখা, একটা 'voucher' নয়: লেজারে
     * প্রতিটা ধরন নিজের নামে বসে (receipt_voucher, contra_voucher…),
     * আর রিপোর্টে ওই নামটাই দেখা যায়। একটা সাধারণ নাম দিলে ডে বুকে
     * প্রতিটা সারি শুধু "ভাউচার" বলত, কোন ধরনের তা নয়।
     *
     * বিপরীত এন্ট্রিগুলো "receipt_voucher:reversal" নামে বসে; সেগুলো
     * এখানে লেখার দরকার নেই, DrillResolver উপসর্গটা ছেঁটে নেয়।
     */
    /*
     * নকল-পাহারা — এক নামে দুইটা শ্রেণি নয়।
     *
     * ── কেন এই মডিউলে, MasterData-তে নয় ─────────────────────────────
     * ঘোষণাটা যায় **মডেল যে মডিউলের, সেখানে**। [[MoneyCategory]]
     * Accounts-এর, কারণ সে হিসাবের খাতের সাথে বাঁধা আর ভাউচার তাকে
     * ব্যবহার করে — আর Accounts কারও উপর দাঁড়ায় না, তাই উল্টো দিকে
     * রাখলে সীমানার নিয়ম ভাঙত ([[BoundariesTest]])।
     *
     * ⚠️ পাহারাটা **কঠিন নয়, নরম** — [[App\Core\Engines\Duplication\DuplicationEngine]]
     * নাম মিললে থামে কিন্তু জেনেশুনে এগোতেও দেয়। আর সেটাই দরকার:
     * "ভাড়ার আয়" নামে আদায়ের একটা শ্রেণি আর প্রদানের একটা শ্রেণি
     * দুইটাই থাকতে পারে, কারণ `context` আলাদা।
     */
    'duplicates' => [
        // ⭐ খরচের কেন্দ্র — "রুট ৩" দুবার নয়; মাস্টার-তালিকার ফর্ম (MasterListService) আগে থেকেই এই ঘোষণা দেখে
        ['model' => CostCenter::class, 'name' => ['name_en', 'name_bn']],
        ['model' => MoneyCategory::class, 'name' => ['name_en', 'name_bn']],
        // ⭐ সম্পদের শ্রেণি — "যানবাহন" দুইবার নয় (স্থায়ী সম্পদ ধাপ ১)
        ['model' => AssetCategory::class, 'name' => ['name_en', 'name_bn']],
    ],

    'drill_sources' => [
        /* ⓘ এক নাম, দুই দিক — খাতটাই পার্থক্য বলে ([[Note::drillSourceType()]]) */
        'note' => Note::class,
        // ⭐ স্টক ছাড়া ভাউচার — খাতায় দুই নাম, একটাই কাগজ ([[TradeVoucher::sourceType()]])
        'trade_voucher' => TradeVoucher::class,
        // ⭐ ড্যামেজ পাসের তালিকা — খাতায় নিজে বসে না, সই আর খোঁজার জন্য নাম ([[DamagePass]])
        'damage_pass' => \App\Modules\Accounts\Models\DamagePass::class,
        'sales_voucher' => SalesVoucherPaper::class,
        'purchase_voucher' => PurchaseVoucherPaper::class,
        'cheque' => Cheque::class,
        'account' => Account::class,
        'cash_till' => CashTill::class,
        'receipt_voucher' => Voucher::class,
        'payment_voucher' => Voucher::class,
        'expense_voucher' => Voucher::class,
        'journal_voucher' => Voucher::class,
        'contra_voucher' => Voucher::class,
        /*
         * ⓘ 'voucher' — কেবল খুঁজে পাওয়ার জন্য, খাতার নাম নয় (২৮ সেপ্টেম্বর ২০২৬)।
         * [[Voucher::drillSourceType()]] এই নামটাই দেয়, আর কাগজপত্র (সংযুক্তি) ওই
         * নামে বসে — নাম না থাকলে ভাউচারের স্লিপ কোনোদিন খুঁজে পাওয়া যেত না।
         * ⚠️ খাতায় সারি তবুও ধরনের নামে বসে (উপরের পাঁচটা), তাই ডে বুক বদলায় না।
         */
        'voucher' => Voucher::class,
        'money_transfer' => MoneyTransfer::class,
        'cash_count' => CashCount::class,
        'money_category' => MoneyCategory::class,
        // ⭐ বছরশেষের সমাপনী ভাউচার — খাতার "YC-…" সারি থেকে তার পাতা (৩ঙ; ':reversal' নিজেই কেটে যায়)
        'year_close' => YearClosing::class,

        /*
         * ঋণ নিজে খতিয়ানে বসে না — তার নড়াচড়া আর কিস্তিগুলো বসে।
         *
         * ঋণটা তবু এখানে আছে, কারণ রিপোর্টে "কোন ঋণ" বলতে ওটাকেই
         * দেখাতে হয়; কিন্তু ledger_entries.source_type-এ কখনো 'loan'
         * বসে না। কারণটা LoanMovement-এ লেখা।
         */
        'loan' => Loan::class,
        'loan_movement' => LoanMovement::class,
        'loan_instalment' => LoanInstalment::class,

        /*
         * ⭐ স্থায়ী সম্পদের দাখিলা — নিবন্ধন, মাসের অবচয়, শাখা বদল, বিদায় (ধাপ ১, ১০ অক্টোবর ২০২৬)। ⓘ আগে খাতার এই
         * সারিগুলো কোনো কাগজে খুলত না, আর সম্পদের পাতায় ছবি-কাগজ রাখার দরজাও ছিল না (সংযুক্তি উৎস চেনে এখান থেকে)।
         * বিদায়ের সারির উৎস-আইডি সম্পদেরই ([[FixedAsset::disposalSourceType()]])।
         */
        'fixed_asset' => FixedAsset::class,
        'asset_disposal' => AssetDisposalPaper::class,
        'depreciation' => DepreciationEntry::class,
        'asset_transfer' => AssetTransfer::class,
        // ⭐ মাসের অবচয়ের দৌড় — শাখায় একটা দাখিলা (স্থায়ী সম্পদ ধাপ ২)
        'depreciation_run' => DepreciationRun::class,
        // ⓘ ক্রয় বিলের মাল মজুদ থেকে সম্পদে — দাখিলা ক্রয়ের ([[BillLinesForAssets]]), উৎস-আইডি সম্পদের
        'asset_capitalise' => AssetCapitalisationPaper::class,
        // ⭐ সম্পদের ঘটনা — নিজের কাগজ, নিজের চাবি (স্থায়ী সম্পদ ধাপ ৩)
        'asset_event' => AssetEvent::class,
        // ⓘ গোনার সারি — ছবির সংযুক্তি নিজের কাগজ এই নামে খোঁজে (ধাপ ৪)
        'asset_verification_line' => AssetVerificationLine::class,
    ],

    /*
     * নতুন কোম্পানি হলে প্রমিত হিসাব-ছকটা এখান থেকে বসে।
     *
     * আগে CompanyProvisioner নিজেই StandardChart-এর নাম জানত, অর্থাৎ
     * কোর একটা মডিউলের ভেতরের সার্ভিস চিনত (§১৯.৭)। এখন ঘোষণাটা
     * মডিউলের নিজের, আর ক্রমটা depends_on থেকেই আসে — accounts কারও
     * উপর নির্ভর করে না, তাই সে সবার আগে চলে।
     */
    /*
     * ⚠️ ক্রমটা গুরুত্বপূর্ণ: ছকটা আগে, কাউন্টার তার পরে।
     *
     * কাউন্টারের খাত "১১০১ হাতে নগদ"-এর নিচে জন্মায়, তাই মাথাটা আগে
     * থাকতে হয়। এই তালিকা যে ক্রমে লেখা, সেই ক্রমেই চলে।
     */
    'provisions' => [
        StandardChart::class,
        CashTillService::class,
    ],

    /*
     * পুরনো খাতা থেকে আনা — নতুন কোম্পানির সবচেয়ে কষ্টের দুই কাজ।
     *
     * ছক আগে, জের পরে — দুইটা আলাদা ইমপোর্টার, কারণ AccountService::create()
     * খাত তৈরির সাথেই খোলার জের পোস্ট করে; এক ইমপোর্টারে দুইটা রাখলে
     * ছক তোলার সময়ই জের বসে যেত, আর "আগে ছক, তারপর জের যাচাই করে বসাই"
     * নিয়ন্ত্রণটা হারাত। ImportRunner বাকিটা করে — নমুনা CSV, check, run।
     */
    'imports' => [
        'chart_of_accounts' => ChartOfAccountsImporter::class,
        'opening_balance' => OpeningBalanceImporter::class,
        /*
         * ⭐ ব্যাংকের স্টেটমেন্ট — মানচিত্র §৯ (২০ সেপ্টেম্বর ২০২৬)।
         *
         * ⚠️ বাকি দুইটার মতো এটা "পুরনো খাতা তোলা" নয় — এটা **ব্যাংকের
         * বক্তব্য** বসায়, আর তা থেকে একটাও দাখিলা বইয়ে যায় না।
         * ⓘ হিসাবরক্ষকের নিজের দরজাটা মিলকরণের পর্দায়
         * ([[BankReconciliationController::statement()]]) — এখানে থাকায়
         * নমুনা ফাইল আর ভুল-সারির তালিকা বিনা খরচে পাওয়া যায়।
         */
        'bank_statement' => BankStatementImporter::class,
        // ⭐ ABOS-এর আগে কেনা সম্পদ — নিজের চাবি (`accounts.asset.import`) আর নিজের সই (স্থায়ী সম্পদ ধাপ ১)
        'fixed_asset_opening' => FixedAssetOpeningImporter::class,
        // ⭐ কোম্পানির পাঠানো ড্যামেজ পাসের তালিকা — Excel থেকে, খসড়া তালিকায় (পরামর্শ খ, ২৫ ডিসেম্বর ২০২৬)
        'damage_pass' => \App\Modules\Accounts\Imports\DamagePassImporter::class,
    ],

    /*
     * কোন কাজে অনুমোদন বসানো যাবে — ছকটা কোম্পানি নিজে বানায়।
     *
     * ── কেন খরচ, আর কেন কেবল খরচ ────────────────────────────────────
     * খরচই একমাত্র ভাউচার যেটা রোজ লেখেন এমন একজন যিনি হিসাবরক্ষক নন —
     * ডিপো ম্যানেজার ভাড়া, হাম্মালি, জ্বালানি, নাশতা লেখেন। টাকাটা
     * প্রতিষ্ঠানের, আর সিদ্ধান্তটা একার। জাবেদা বা কন্ট্রা হিসাবরক্ষকের
     * কাজ, আর সেখানে অনুমোদন বসানো মানে তাঁকে নিজের কাজেই আটকে দেওয়া।
     *
     * ⚠️ ঘোষণাটা কেবল **সম্ভাবনা** — অনুমোদন লাগবে কি না তা ঠিক হয়
     * কোম্পানির নিজের ছকে (Approval Centre), আর কত টাকার উপরে তা-ও।
     * ছক না বসালে `ApprovalEngine::request()` `null` ফেরত দেয় আর
     * পোস্টিং আজকের মতোই চলে ([[VoucherApproval]])। **এই ফাইলের একটা
     * সারি কারো আজকের কাজ থামায় না** — এক ডিপোর "বড় খরচ" আরেকটার
     * রোজকার খরচ, তাই সংখ্যাটা কোডে থাকতে পারে না।
     */
    'approvals' => [
        'expense' => 'accounts::approval.expense',

        // ⭐ কাউন্টারের ডিপোজিট — হাতে লেখা রসিদ থেকে আলাদা নিয়ম (১৯ সেপ্টেম্বর)
        'counter_deposit' => 'accounts::approval.counter_deposit',

        // ⭐ ক্রয়ের কাউন্টারে দেওয়া টাকা — উল্টো দিক, তাই নিজের নিয়ম (২০ সেপ্টেম্বর)
        'counter_payment' => 'accounts::approval.counter_payment',
        'transfer' => 'accounts::approval.transfer',
        'cash_count' => 'accounts::approval.cash_count',
        'year_end' => 'accounts::approval.year_end',

        /*
         * বাকি চার ধরনের ভাউচার।
         *
         * ⚠️ ── কেন এগুলো আগে ছিল না, আর তাতে কী হত ──────────────────
         * `VoucherApproval::stopping()` কাজের নাম হিসেবে ভাউচারের নিজের
         * ধরনটাই পাঠায় (`$voucher->type`) — অর্থাৎ পাঁচটাই ইঞ্জিনের
         * কাছে যায়। কিন্তু ঘোষিত ছিল কেবল `expense`, আর ছকের পর্দা
         * কেবল ঘোষিত কাজ দেখায়। ফল: **টাকা আদায় বা পরিশোধের ভাউচারে
         * অনুমোদন চাওয়ার কোনো পথই ছিল না** — কোড চাইত, দরজা ছিল না।
         *
         * ⓘ সারিগুলো কারো আজকের কাজ থামায় না: ছক না বসানো পর্যন্ত
         * `request()` `null` ফেরায় আর পোস্টিং আগের মতোই চলে
         * ([[VoucherApproval]])। এক ডিপোর "বড় পরিশোধ" আরেকটার রোজকার
         * কাজ, তাই সংখ্যাটা কোডে নয় — প্রতিটা কোম্পানি নিজে বসাবে।
         */
        'receipt' => 'accounts::approval.receipt',
        'payment' => 'accounts::approval.payment',
        'journal' => 'accounts::approval.journal',
        'contra' => 'accounts::approval.contra',

        // ⭐ গ১ — ভাউচার ছাড়াই টাকা নাড়ানো হিসাবের কাগজ (Accounts-Finance অডিট, ৪ অক্টোবর ২০২৬; [[AccountsSignature]])
        'note' => 'accounts::approval.note',
        // ⭐ স্টক ছাড়া বিক্রয়/ক্রয় ভাউচার (নকশা v5)
        'sales_voucher' => 'accounts::approval.sales_voucher',
        'purchase_voucher' => 'accounts::approval.purchase_voucher',
        // ⭐ ড্যামেজ পাসের তালিকা — এক সই, সব পার্টির নোট (২৫ ডিসেম্বর ২০২৬)
        'damage_pass' => 'accounts::approval.damage_pass',
        'cheque_clear' => 'accounts::approval.cheque_clear',
        'cheque_bounce' => 'accounts::approval.cheque_bounce',
        'inter_company' => 'accounts::approval.inter_company',
        'till_opening' => 'accounts::approval.till_opening',
        'fixed_asset_register' => 'accounts::approval.fixed_asset_register',
        'fixed_asset_dispose' => 'accounts::approval.fixed_asset_dispose',
        // ⭐ ABOS-এর আগে কেনা সম্পদ তোলা — পুরনো খাতার জের (স্থায়ী সম্পদ ধাপ ১)
        'fixed_asset_opening' => 'accounts::approval.fixed_asset_opening',
        // ⭐ সম্পদের ঘটনা — প্রতিটার নিজের সই (স্থায়ী সম্পদ ধাপ ৩)
        'fixed_asset_addition' => 'accounts::approval.fixed_asset_addition',
        'fixed_asset_repair' => 'accounts::approval.fixed_asset_repair',
        'fixed_asset_revalue' => 'accounts::approval.fixed_asset_revalue',
        'fixed_asset_impair' => 'accounts::approval.fixed_asset_impair',
        // ⭐ ক্যাশবাক্সের দায়িত্ব হস্তান্তর (অডিট ম৮)
        'till_handover' => 'accounts::approval.till_handover',
        // ⛔ ঋণের টাকা — সই ছাড়া নড়ত (অডিট, ১০ অক্টোবর ২০২৬; [[LoanService]])
        'loan_draw' => 'accounts::approval.loan_draw',
        'loan_instalment' => 'accounts::approval.loan_instalment',
        'loan_repay' => 'accounts::approval.loan_repay',
        'loan_interest' => 'accounts::approval.loan_interest',
    ],

    /*
     * ⛔ যে কাজগুলোতে **টাকা নড়ে** — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⭐ মালিকের সিদ্ধান্ত: এগুলোতে **একসাথে সই দেওয়া যায় না**
     * ([[BulkApproval]]) — একটা একটা করে দেখে দিতে হবে।
     *
     * ⓘ খরচ · জমা · পরিশোধ · স্থানান্তর · জাবেদা — সবগুলোই খাতায় বসে; বছর বন্ধ করা ফেরানো যায় না।
     *
     * ⚠️ নামগুলো `approvals`-এ থাকতেই হবে — [[ModuleDefinition]]
     * মিলিয়ে দেখে। ⛔ একটা টাইপো নীরবে কাগজটাকে bulk-এ
     * ঢুকিয়ে দিত।
     */
    'moves_money' => ['expense', 'counter_deposit', 'counter_payment', 'transfer', 'receipt', 'payment', 'journal', 'contra', 'year_end', 'note', 'sales_voucher', 'purchase_voucher', 'cheque_clear', 'cheque_bounce', 'inter_company', 'till_opening', 'fixed_asset_register', 'fixed_asset_dispose', 'till_handover', 'loan_draw', 'loan_instalment', 'loan_repay', 'loan_interest', 'fixed_asset_opening', 'fixed_asset_addition', 'fixed_asset_repair', 'fixed_asset_revalue', 'fixed_asset_impair', 'damage_pass'],

    // রিপোর্ট সরবরাহকারী — কোর নিজে থেকে ডেকে নেবে (সেকশন ১৯.৩)।
    // কোর ফাইলে মডিউলের নাম লিখতে হয় না।
    /*
     * ⭐ রিপোর্টের তালিকা-ছাঁকনি, ইঞ্জিনের নামে (`account` → `account_id`, `cost_centre` → `cost_center_id`) — ফোনের রিপোর্ট-পর্দার
     * বাছাই (১৭ অক্টোবর ২০২৬; [[ReportApiController::choices()]])। ⓘ ওয়েবের পাতা নিজের বাছাই-ঘরই আঁকে, এগুলো তাতে কিছু বদলায় না।
     */
    'report_filters' => [
        'account_id' => AccountFilter::class,
        'cost_center_id' => CostCentreFilter::class,
        // ⭐ স্থায়ী সম্পদের শ্রেণি — সম্পদের দশটা রিপোর্ট (২৪ ডিসেম্বর ২০২৬)
        'asset_category_id' => AssetCategoryFilter::class,
    ],

    'reports' => [
        CoreReports::class,
        BranchDuesReports::class,
        // ⭐ স্থায়ী সম্পদের দশটা কাগজ (ধাপ ৫)
        FixedAssetReports::class,
        // ⭐ মালিকের নিজে পাকা করা কাগজ (মালিক, ২০ নভেম্বর ২০২৬)
        OwnerSelfApprovedReport::class,
    ],

    // হোম পর্দার টাকার সংখ্যাগুলো
    'widgets' => [
        AccountsWidgets::class,
    ],

    /*
     * খাতা নিজেই মেলে কি না — চালিয়ে দেখার যাচাই।
     *
     * পরীক্ষা বলে কোডটা ঠিক; এটা বলে **এই কোম্পানির আজকের খাতাটা**
     * ঠিক। হাতে চালানো SQL, আধেক লেখা ট্রানজেকশন, বা সারানোর আগেই
     * কিছু সারি লিখে ফেলা একটা বাগ — কোড সারালে পুরনো সারিগুলো নিজে
     * থেকে ঠিক হয় না।
     */
    'integrity' => [
        AccountsChecks::class,
        // ⭐ সম্পদের খাতা = হিসাবের খাতা (স্থায়ী সম্পদ ধাপ ৫)
        FixedAssetChecks::class,
        // ⭐ মজুদের দাম = মজুদ খাত (পুরো-সফটওয়্যার অডিট, ২১ ডিসেম্বর ২০২৬)
        StockValueChecks::class,
    ],

    // "সদ্য কী হয়েছে" — টাকার দিক থেকে
    'activity' => [
        AccountsActivity::class,
    ],

    'settings' => [
        /*
         * ⭐ কোন কাগজে ছাপা হবে — মালিকের সিদ্ধান্ত, যন্ত্রের নয়।
         *
         * ⓘ মালিকের কথা, ২০ সেপ্টেম্বর ২০২৬: *"কি কাগজে প্রিন্ট করবো এটা
         * নিজে নির্ধারণ করে দিব"*। ⚠️ আগে ঠিকানায় মাপ না থাকলে প্রতিটা
         * কন্ট্রোলার নিজে থেকে A4 ধরে নিত, আর বদলানোর কোনো পথ ছিল না।
         *
         * ⓘ প্রতিটা কাগজের নিজের ঘর, কারণ একই দোকানে বিল যায় রোলে আর
         * ভাউচার যায় A4-তে। ⛔ একটা মাত্র ডিফল্ট দিলে তার একটাকে বাঁচাতে
         * গিয়ে অন্যটা প্রতিবার হাতে বদলাতে হত।
         */
        [
            'key' => 'accounts.print.paper.voucher',
            'per_branch' => true,
            'label' => 'accounts::settings.paper_voucher',
            'type' => 'choice',
            'options' => PaperSize::all(),
            'default' => PaperSize::A4,
            'group' => 'print',
        ],
        /*
         * ⭐ A4-এ রসিদ কয় কপি — মালিক, ১২ অক্টোবর ২০২৬: *"Eta custo mize kore daw zate control penel e set kora zay
         * ekta na duto"*। ⓘ ২ = একই A4-এ অফিস কপি আর গ্রাহক কপি, মাঝে কাটার দাগ; ১ = কেবল গ্রাহকের ([[VoucherPaper::copies()]])।
         * ⓘ এখন "টাকা প্রাপ্তির রসিদ" নকশার A4 রূপ এটা পড়ে; A5-এ একটাই কপি ধরে।
         */
        [
            'key' => VoucherPaper::COPIES,
            'per_branch' => true,
            'label' => 'accounts::settings.voucher_copies',
            'type' => 'choice',
            'options' => ['1', '2'],
            'option_label' => 'accounts::settings.voucher_copies_',
            'default' => '2',
            'group' => 'print',
        ],
        /*
         * ⭐ ভাউচারের নকশা, প্রতিটা মাপে আলাদা — মালিক, ৩০ সেপ্টেম্বর ২০২৬: *"printe template sob gulo kore
         * deploy diba A4 A5 tharmal tintiroi"*। ⓘ বিকল্প ফাইল থেকে ([[VoucherDesigns::codes()]]); `standard`
         * = চলতি ভাউচার, আর সেটাই ডিফল্ট। গ্রুপ `print_paper`: কেবল ছাপার নিয়ন্ত্রণ আঁকে ("ভাউচার" ট্যাব)।
         */
        ...array_map(fn (string $size) => [
            'key' => VoucherDesigns::key($size),
            'label' => 'accounts::settings.design_voucher',
            'type' => 'choice',
            'options' => ['standard', ...VoucherDesigns::codes($size)],
            'option_label' => 'accounts::settings.design.',
            'per_branch' => true,

            /* ⭐ ডিফল্ট ট্যালি ক্লাসিক — মালিকের "OK", ৩০ সেপ্টেম্বর ২০২৬; ফাইল না থাকলে চলতি ভাউচার */
            'default' => 'tally_classic',
            'group' => 'print_paper',
            'print_designs' => ['paper' => 'voucher', 'size' => $size, 'sample_route' => 'accounts.voucher.sample'],
        ], VoucherDesigns::SIZES),
        // ⭐ সম্পদের লেবেলের কাগজ — A4 স্টিকার শীট বা রোল (স্থায়ী সম্পদ ধাপ ৪)
        [
            'key' => 'accounts.print.paper.asset_labels',
            'label' => 'accounts::settings.paper_asset_labels',
            'type' => 'choice',
            'options' => PaperSize::all(),
            'default' => PaperSize::A4,
            'group' => 'print',
        ],
        [
            'key' => 'accounts.print.paper.transfer',
            'label' => 'accounts::settings.paper_transfer',
            'type' => 'choice',
            'options' => PaperSize::all(),
            'default' => PaperSize::A4,
            'group' => 'print',
        ],
        // ⭐ ডেবিট/ক্রেডিট নোটের কাগজ — মালিক, ৩ অক্টোবর ২০২৬ ([[NotePrintController]])
        [
            'key' => 'accounts.print.paper.note',
            'per_branch' => true,
            'label' => 'accounts::settings.paper_note',
            'type' => 'choice',
            'options' => PaperSize::all(),
            'default' => PaperSize::A4,
            'group' => 'print',
        ],
        /*
         * ⭐ স্টক ছাড়া বিক্রয় ভাউচার ও ক্রয় ভাউচার — কোম্পানির সুইচ (মালিকের নকশা v5, ২৩ নভেম্বর ২০২৬)। ⓘ মজুদ চালু কোম্পানিতে বন্ধ
         * (ডিফল্ট); মজুদ বন্ধ কোম্পানিতে মাইগ্রেশন চালু করেছে। চালু থাকলে আর মজুদও চালু হলে পর্দায় ছোট সতর্কতা — থামায় না।
         */
        [
            /*
             * ⭐ পূর্ণ হিসাব পদ্ধতি — Managio-র ছাঁটা মেনু (মালিক, ২০ ডিসেম্বর ২০২৬, [[AccountsProcess]])। কেবল মেনু আর দরজা: বন্ধে
             *   ব্যবসার ভাউচার, টাকার জিম্মা ও হাতবদল, আন্তঃকোম্পানি, নগদ গোনা, দায়, ঋণ, নোট, ব্যাংক মিলকরণ, মাস বন্ধ আর বাকি রিপোর্ট
             *   সরে (৪০৪); চেকের পর্দা চেক চললে নিজে ফেরে। কোনো দাখিলা বা খাতার নিয়ম বদলায় না।
             */
            'key' => 'accounts.full_process',
            'label' => 'accounts::settings.full_process',
            'type' => 'boolean',
            'default' => true, // ⭐ এক সফটওয়্যার, সবখানে সব চালু — কেবল কোনো কোম্পানির নিজের সুইচ বন্ধ করে (মালিক, ২২ ডিসেম্বর ২০২৬)
            'group' => 'entry',
        ],
        [
            'key' => 'accounts.stock_free_vouchers',
            'label' => 'accounts::settings.stock_free_vouchers',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        // ⭐ ড্যামেজ পাসের তালিকা — ডিপোর ব্যবসায় কোম্পানির পাস করা মাসের ড্যামেজ, অনেক পার্টি একসাথে (ডিফল্ট বন্ধ; ২৫ ডিসেম্বর ২০২৬)
        [
            'key' => 'accounts.damage_pass',
            'label' => 'accounts::settings.damage_pass',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            'key' => 'accounts.print.note_footnote',
            'per_branch' => true,
            'label' => 'accounts::settings.note_footnote',
            'type' => 'string',
            'default' => '',
            'group' => 'print',
        ],
        // ⭐ খোলা জের মালিকের মূলধনে — মালিক, ৫ অক্টোবর ২০২৬ ([[OpeningBalanceService::openingEquity()]])
        [
            'key' => 'accounts.opening_to_capital',
            'label' => 'accounts::settings.opening_to_capital',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],
        [
            'key' => 'accounts.backdate_days',
            // ⛔ কেবল মালিক — টাকার নিয়ম শিথিল করার সুইচ (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, SystemAdmin ⛔৪)
            'super_admin_only' => true,
            'label' => 'accounts::settings.backdate_days',
            'type' => 'integer',
            'default' => 7,
            'group' => 'entry',
        ],
        /*
         * ⭐ করণীয়ের শেষ তারিখ (fe, ২২ অক্টোবর ২০২৬) — কোষাগারে জমা পরের মাসের কোন তারিখের মধ্যে (ডিফল্ট ১৫, ১ থেকে ২৮); মূসক-৬.৬
         * কর্তনের কত দিন পরের মধ্যে (ডিফল্ট ৩ — বিধিতে কর্তনের দিন থেকে গোনা, মাসের তারিখ থেকে নয়)। ⓘ আইন বদলালে এখানেই বদলায়, কোডে
         * নয়; ⚠️ তিনটাই হিসাবরক্ষকের সাথে মিলিয়ে নেওয়ার কথা লেবেলেই লেখা।
         */
        [
            'key' => 'accounts.tax.ait_deposit_day',
            'super_admin_only' => true,
            'label' => 'accounts::settings.ait_deposit_day',
            'type' => 'integer',
            'default' => 15,
            'group' => 'general',
        ],
        [
            'key' => 'accounts.tax.vds_deposit_day',
            'super_admin_only' => true,
            'label' => 'accounts::settings.vds_deposit_day',
            'type' => 'integer',
            'default' => 15,
            'group' => 'general',
        ],
        [
            'key' => 'accounts.tax.mushak_66_issue_days',
            'super_admin_only' => true,
            'label' => 'accounts::settings.mushak_66_issue_days',
            'type' => 'integer',
            'default' => 3,
            'group' => 'general',
        ],
        // ⭐ বিলম্বিত কর (IAS 12) — করের হার কোম্পানি বসায়; শূন্য মানে বন্ধ ([[DeferredTaxService]], ২ জানুয়ারি ২০২৭)
        [
            'key' => 'accounts.tax.deferred_rate',
            'super_admin_only' => true,
            'label' => 'accounts::settings.deferred_tax_rate',
            'type' => 'number',
            'default' => 0,
            'group' => 'general',
        ],
        [
            'key' => 'accounts.tax.deferred_asset',
            'super_admin_only' => true,
            'label' => 'accounts::settings.deferred_tax_asset',
            'type' => 'boolean',
            'default' => false,
            'group' => 'general',
        ],
        [
            'key' => 'accounts.cash_ceiling_enabled',
            'label' => 'accounts::settings.cash_ceiling_enabled',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],
        [
            'key' => 'accounts.cash_ceiling_blocks',
            // ⛔ কেবল মালিক — টাকার নিয়ম শিথিল করার সুইচ (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, SystemAdmin ⛔৪)
            'super_admin_only' => true,
            'label' => 'accounts::settings.cash_ceiling_blocks',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            /*
             * ⭐ লেখক ≠ পাকাকারী — ভাউচারের আন্তর্জাতিক পরিকল্পনা, অংশ ৩গ (৭ অক্টোবর ২০২৬)।
             * ⓘ নতুন কোম্পানিতে চালু; ঘোষণার দিন যত কোম্পানি ছিল সবগুলোতে মাইগ্রেশনে বন্ধ (fe, মালিক)। মালিক একা করলে
             * আটকায় না, নিরীক্ষায় দাগ পড়ে ([[VoucherService::writerMayNotPost()]])।
             */
            'key' => 'accounts.voucher_maker_checker',
            'super_admin_only' => true,
            'label' => 'accounts::settings.voucher_maker_checker',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],
        [
            'key' => 'accounts.require_narration',
            'label' => 'accounts::settings.require_narration',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],
        /*
         * ⭐ খরচের ভাউচার ১০০% — মালিকের উত্তর না আসা প্রশ্ন, fe-র প্রস্তাবিত মান, Control Panel থেকে বদলানো যায় (fe অনুমোদিত §১,
         * ২৪ অক্টোবর ২০২৬)। ⛔ কেবল মালিক — টাকার নিয়ম।
         */
        [
            // এর উপরে বিলের ছবি ছাড়া পোস্ট থামে, খসড়া চলে (ভাগ E)
            'key' => 'accounts.expense.attachment_over',
            'super_admin_only' => true,
            'label' => 'accounts::settings.expense_attachment_over',
            'type' => 'integer',
            'default' => 5000,
            'group' => 'entry',
        ],
        [
            // বাজেটের এর বেশি শতাংশ ছাড়ালে মালিকের সই (অনুমোদন চালু থাকলে); বন্ধ থাকলে কারণ আর নোটিস (ভাগ G, ec)
            'key' => 'accounts.expense.budget_sign_over_pct',
            'super_admin_only' => true,
            'label' => 'accounts::settings.expense_budget_sign_over_pct',
            'type' => 'integer',
            'default' => 10,
            'group' => 'entry',
        ],
        [
            // ১০০%-এর বেশিতে কারণ বাধ্যতামূলক (ভাগ G, ec)
            'key' => 'accounts.expense.budget_reason_over',
            'super_admin_only' => true,
            'label' => 'accounts::settings.expense_budget_reason_over',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],
        [
            // কর্মী দিলে তাঁকে ফেরত আলাদা পরিশোধ ভাউচারে (ভাগ C)
            'key' => 'accounts.expense.employee_refund',
            'super_admin_only' => true,
            'label' => 'accounts::settings.expense_employee_refund',
            'type' => 'choice',
            'options' => ['separate_voucher'],
            'option_label' => 'accounts::settings.expense_employee_refund_',
            'default' => 'separate_voucher',
            'group' => 'entry',
        ],
        [
            // এর উপরে, আর খাতে capex_hint থাকলে, পরখের বাক্সে IAS 16-এর সতর্কতা — আটকায় না (ভাগ J, ec; fe: ডিফল্ট ৳৫০,০০০)
            'key' => 'accounts.expense.capitalise_warn_over',
            'super_admin_only' => true,
            'label' => 'accounts::settings.expense_capitalise_warn_over',
            'type' => 'integer',
            'default' => 50000,
            'group' => 'entry',
        ],
        /*
         * ⭐ মূলধনীকরণের সীমা — এর নিচের কেনা খরচে যায়, সম্পদের খাতায় নয় (স্থায়ী সম্পদ ধাপ ১; IAS 16-এর বস্তুগততা)।
         * ⓘ শূন্য = কোনো সীমা নেই (আজকের আচরণ)। শ্রেণির নিজের সীমা থাকলে সেটা জেতে। ⛔ কেবল মালিক — টাকার নিয়ম।
         */
        /*
         * ⭐ অবচয়ের তিন সুইচ — স্থায়ী সম্পদ ধাপ ২ ([[DepreciationEngine]])। ⓘ ডিফল্ট আজকের আচরণ: প্রথম মাস পুরো, অলস
         * জিনিসও ক্ষয় ধরে (IAS 16.55), আর মাসের দৌড় হাতে। ⛔ কেবল মালিক — খাতার অঙ্ক বদলায়।
         */
        [
            'key' => 'accounts.asset.prorata',
            'super_admin_only' => true,
            'label' => 'accounts::settings.asset_prorata',
            'type' => 'choice',
            'options' => ['full_month', 'daily'],
            'option_label' => 'accounts::settings.asset_prorata_',
            'default' => 'full_month',
            'group' => 'entry',
        ],
        [
            'key' => 'accounts.asset.idle_stops_depreciation',
            'super_admin_only' => true,
            'label' => 'accounts::settings.asset_idle_stops_depreciation',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            'key' => 'accounts.asset.auto_run',
            'super_admin_only' => true,
            'label' => 'accounts::settings.asset_auto_run',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            // ⭐ পুনর্মূল্যায়ন — ডিফল্টে বন্ধ, খরচের মডেল (IAS 16.30); মালিকের প্রশ্ন (স্থায়ী সম্পদ ধাপ ৩)
            'key' => 'accounts.asset.revaluation',
            'super_admin_only' => true,
            'label' => 'accounts::settings.asset_revaluation',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            'key' => 'accounts.asset.capitalisation_threshold',
            'super_admin_only' => true,
            'label' => 'accounts::settings.asset_capitalisation_threshold',
            'type' => 'number',
            // ⭐ মালিক: ৳১০,০০০-এর নিচের কেনা খরচ, সম্পদ নয় (fe-র মাধ্যমে, ১১ অক্টোবর ২০২৬); শ্রেণির নিজের সীমা থাকলে সেটা
            'default' => 10000,
            'group' => 'entry',
        ],
        /*
         * ⭐ দিন শেষের হিসাব — স্থির খরচ (মাসিক) আর সাপ্তাহিক ছুটি (মালিকের অনুমোদিত নমুনা v7, ১৬ নভেম্বর ২০২৬: "স্থির খরচ (মাসিক, সেটিংস থেকে)")।
         * ⓘ দিনের ভাগ = মাসের অঙ্ক ÷ মাসের কর্মদিবস (ছুটির দিন বাদে) — [[DayClosingService::fixed()]]। শূন্য = ঘরটা কাগজে আসে না।
         */
        ['key' => 'accounts.day_close.fixed.salary', 'label' => 'accounts::settings.fixed_salary', 'type' => 'number', 'default' => 0, 'group' => 'day_close'],
        ['key' => 'accounts.day_close.fixed.rent', 'label' => 'accounts::settings.fixed_rent', 'type' => 'number', 'default' => 0, 'group' => 'day_close'],
        ['key' => 'accounts.day_close.fixed.utilities', 'label' => 'accounts::settings.fixed_utilities', 'type' => 'number', 'default' => 0, 'group' => 'day_close'],
        ['key' => 'accounts.day_close.fixed.marketing', 'label' => 'accounts::settings.fixed_marketing', 'type' => 'number', 'default' => 0, 'group' => 'day_close'],
        ['key' => 'accounts.day_close.fixed.depreciation', 'label' => 'accounts::settings.fixed_depreciation', 'type' => 'number', 'default' => 0, 'group' => 'day_close'],
        ['key' => 'accounts.day_close.fixed.other', 'label' => 'accounts::settings.fixed_other', 'type' => 'number', 'default' => 0, 'group' => 'day_close'],
        ['key' => 'accounts.day_close.fixed.interest', 'label' => 'accounts::settings.fixed_interest', 'type' => 'number', 'default' => 0, 'group' => 'day_close'],
        [
            'key' => 'accounts.day_close.weekly_holiday',
            'label' => 'accounts::settings.weekly_holiday',
            'type' => 'choice',
            // ⓘ বাছাইয়ের ঘর মান-তালিকা নেয় আর নামের উপসর্গ (`option_label`) — মান => নাম দিলে নামটাকেই মান ধরে কাগজের মাপ খুঁজত, গোটা
            //   নিয়ন্ত্রণ প্যানেল ৫০০ (ম্যাক, ১৮ নভেম্বর ২০২৬; [[settings.partials.board]])
            'options' => ['friday', 'saturday', 'sunday', 'none'],
            'option_label' => 'accounts::settings.day_',
            'default' => 'friday',
            'group' => 'day_close',
        ],
        /*
         * ⭐ বন্ধ দিনে লেখা আটকাবে কি না — ডিফল্ট বন্ধ। মালিক, ১৮ নভেম্বর ২০২৬: "এগুলো শুধুমাত্র সতর্কতার জন্য … কাজ যাতে কোনোভাবে
         * আটকে না থাকে"। বন্ধ থাকলে বন্ধ দিনেও লেখা চলে, শুধু দিনের হিসাবে "দিন বন্ধের পরে যোগ হয়েছে"-তে দেখায় ([[OpenPeriod]])।
         */
        ['key' => 'accounts.day_close.lock', 'label' => 'accounts::settings.day_close_lock', 'type' => 'boolean', 'default' => false, 'group' => 'day_close'],
        /*
         * ⭐ লগইনের মাঝখানের পপআপ ("আজকের জরুরি খবর") — ডিফল্ট বন্ধ। মালিক, ১৮ ডিসেম্বর ২০২৬: কেবল Adi লাইভে চালু; Managio/ABOS/MRG-তে নয়।
         *   বন্ধ থাকলে খবরগুলো নিচের নোটিশ বারে চলতেই থাকে ([[StatusNotices::forTicker()]]), কাজ কোথাও আটকায় না।
         */
        ['key' => 'accounts.day_close.login_popup', 'label' => 'accounts::settings.day_close_login_popup', 'type' => 'boolean', 'default' => false, 'group' => 'day_close'],
        /*
         * ⭐ বন্ধ-না-হওয়া দিনের পপআপ কতক্ষণ পরে ফিরবে — মালিক, ১৮ নভেম্বর ২০২৬: *"কেটে দিতে পারবে … এক ঘন্টা পর পর আবার আসবে"*।
         * ⓘ ✕ চাপলে এই সময় পর্যন্ত লুকায় ([[DayCheckController]]); কখনো কাজ আটকায় না।
         */
        [
            'key' => 'accounts.day_close.popup_every',
            'label' => 'accounts::settings.day_close_popup_every',
            'type' => 'choice',
            // ⓘ "দেখাবে না" = `off`, `0` নয় — তালিকার ঘরে `0` পুরনো পাতার ভুল বলে দরজা ফেলে দেয়, তাই "দেখাবে না" কখনো বসত না
            //   (TheSalesTabSavedZeroIntoEveryChoiceTest; ম্যাক, ১৯ নভেম্বর ২০২৬)। পুরনো জমা `0` পড়ার সময় `off` ধরা হয় ([[DayChecklist::popupEvery()]])।
            'options' => ['10', '60', '120', 'off'],
            'option_label' => 'accounts::settings.popup_every_',
            'default' => '60',
            'group' => 'day_close',
        ],
        [
            'key' => 'accounts.print_signature_lines',
            'label' => 'accounts::settings.print_signature_lines',
            'type' => 'boolean',
            'default' => true,
            'group' => 'print',
        ],
        // ⭐ আনুষ্ঠানিক আর্থিক বিবরণীতে কোম্পানি আইনের চার সই — ব্যবস্থাপনা পরিচালক, পরিচালক, কোম্পানি সচিব, প্রধান অর্থ কর্মকর্তা
        // (মালিক, ১৭ নভেম্বর ২০২৬ "ok"; [[FinancialStatements]])। বন্ধ হলে রোজকার কাগজের দুই সই। রোজকার কাগজ এতে বদলায় না।
        [
            'key' => 'accounts.statement_board_signatures',
            'label' => 'accounts::settings.statement_board_signatures',
            'type' => 'boolean',
            'default' => true,
            'group' => 'print',
        ],
        // ⭐ হিসাব বিবরণী রঙিন — মূল ছাপা সাদা-কালো, এটা চালু করলে রঙিন (মালিক, ১৫ নভেম্বর ২০২৬; [[PartyStatementController]])
        [
            'key' => 'accounts.statement_colour',
            'label' => 'accounts::settings.statement_colour',
            'type' => 'boolean',
            'default' => false,
            'group' => 'print',
        ],
    ],
    /*
     * ⓘ যে ঘটনাগুলো Accounts ঘোষণা করে — অন্য মডিউল এগুলো শোনে,
     * Accounts-এর সেবায় হাত না দিয়ে। [[VoucherPosted]] শোনে Finance
     * (রসিদ মূলধনের খাতে গেলে মূলধনের তালিকায় তোলা)।
     */
    'events' => [
        VoucherPosted::class,
        AccountSaved::class,
        AccountFormOpened::class,
        // ⭐ চেক পাশ — টাকার জন্য আটকে থাকা DO আবার যাচাই হয় (বিক্রয়ের কাজের ধারা, ২ অক্টোবর ২০২৬)
        ChequeCleared::class,
        // ⭐ চেক ফেরত — গ্রাহক নিজে থেকেই বাকি বন্ধ, খোলেন কেবল মালিক (বাকি নিয়ন্ত্রণ ধাপ ২.৪, ১১ অক্টোবর ২০২৬)
        ChequeBounced::class,
        // ⭐ খোলা জের মালিকের মূলধনে — অর্থ রেজিস্টারে মালিকের নামে তোলে (মালিকের আদেশ, ৫ অক্টোবর ২০২৬)
        OpeningCapitalBooked::class,
    ],

    // ⭐ শেষ সই পড়লে হিসাবের কাগজ নিজেই শেষ হয় — গ১ ([[AccountsSignature]])
    'listeners' => [
        ApprovalDecided::class => [
            FinishTheAccountsPaperOnTheLastSignature::class,
            // ⭐ ভাউচারও — শেষ সইয়ে নিজে পোস্ট (মালিক, ১১ অক্টোবর ২০২৬; [[SignedPaperFinisher]])
            PostTheVoucherOnTheLastSignature::class,
        ],
        // ⭐ রসিদ পোস্ট হলে পার্টিকে "টাকা পেয়েছি" — কেবল সারিতে বসানো, পোস্ট আটকায় না (ধাপ ৩, ট্যাব ঙ; [[TellThePartyTheMoneyCame]])
        VoucherPosted::class => [
            TellThePartyTheMoneyCame::class,
        ],
        // ⭐ ড্রয়ার বুঝে নেওয়ার অনুরোধ ফেরালে কাগজটাও বাতিল — নইলে কাউন্টার আর খোলে না (মালিক, ১৫ ডিসেম্বর ২০২৬)
        ApprovalWithdrawn::class => [
            CancelTheHandoverOnWithdrawal::class,
        ],
    ],

    // ⭐ প্রোফাইলের "এই মাসে আমার কাজ" — পোস্ট করা ভাউচার ([[ContributesToAProfile]]; ২১ নভেম্বর ২০২৬)
    'profile' => [
        AccountsProfile::class,
    ],

    // ⭐ ফোনের হোম-স্ক্রিন উইজেট — টাকা হাতে, খরচ, লাভ, ব্যাংক মেলানো (cb, ২০ অক্টোবর ২০২৬; [[WidgetSummaries]])
    'phone_widgets' => [
        MoneyInHandSummary::class,
        ExpensesSummary::class,
        ProfitSummary::class,
        BankReconcileSummary::class,
    ],
];
