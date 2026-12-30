<?php

declare(strict_types=1);

use App\Core\Contracts\PartyTaxIds;
use App\Core\Contracts\PayeeBankAccount;
use App\Core\Contracts\PayeeBankGuard;
use App\Core\Contracts\PayeeBankView;
use App\Core\Contracts\SignaturesWaitingElsewhere;
use App\Core\Events\ApprovalDecided;
use App\Modules\MasterData\Support\PartyKinds;
use App\Modules\Supplier\Dashboard\SupplierDashboard;
use App\Modules\Supplier\Dashboard\SupplierWidgets;
use App\Modules\Supplier\Imports\SupplierImporter;
use App\Modules\Supplier\Imports\SupplierOpeningDueImporter;
use App\Modules\Supplier\Listeners\ApplyTheSignedSupplierLimit;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Models\SupplierBankDetail;
use App\Modules\Supplier\Reports\Filters\SupplierFilter;
use App\Modules\Supplier\Reports\LedgerCheckReports;
use App\Modules\Supplier\Reports\PartyReports;
use App\Modules\Supplier\Reports\PrincipalCommissionReport;
use App\Modules\Supplier\Reports\PrincipalLinesReport;
use App\Modules\Supplier\Services\PayeesOnTheVoucherForm;
use App\Modules\Supplier\Services\SupplierBankWaiting;
use App\Modules\Supplier\Services\SupplierPayeeBankAccount;
use App\Modules\Supplier\Services\SupplierPayeeBankGuard;
use App\Modules\Supplier\Services\SupplierPayeeBankView;
use App\Modules\Supplier\Services\SupplierTaxIds;
use App\Modules\Supplier\Support\SupplierRows;
use App\Modules\Supplier\Widgets\PrincipalCommissionSummary;

/**
 * Supplier — প্ল্যান Phase 5।
 *
 * গ্রাহকের আয়না, কিন্তু হুবহু নয়। তিনটা আসল পার্থক্য:
 *
 *   গ্রাহকের কাছে আমাদের পাওনা (প্রাপ্য), সরবরাহকারীর কাছে আমাদের দেনা
 *   (প্রদেয়) — চিহ্ন উল্টো, আর খাতও আলাদা।
 *
 *   গ্রাহকের ক্রেডিট সীমা আমরা ঠিক করি; সরবরাহকারীর সীমা তারা ঠিক করে,
 *   তাই ওটা নিয়ম নয়, তথ্য — ছাড়িয়ে গেলে বিল আটকানো হয় না।
 *
 *   সরবরাহকারীর BIN/TIN লাগে, কারণ ক্রয়ে উৎসে ভ্যাট কাটতে হয়।
 */
return [
    'code' => 'supplier',

    'name' => [
        'en' => 'Supplier',
        'bn' => 'সরবরাহকারী',
    ],

    'version' => '1.0.0',

    /*
     * সাইডবারে কোথায় — নির্ভরতার ক্রম নয়, মানুষের ক্রম।
     *
     * গ্রাহকের উল্টো পিঠ, তাই তার ঠিক পরে।
     *
     * দলগুলোর তালিকা আর কেন এটা `depends_on`-এর থেকে আলাদা:
     * [[ModuleDefinition::NAV_SECTIONS]].
     */
    /*
     * ── গ্রাহকের সাথেই ফিরে এসেছে, ৪ সেপ্টেম্বর ২০২৬ ───────────────────
     * ক্রয়ের ভেতরে ঢোকানো হয়েছিল, আর মালিক সেদিনই ফিরিয়ে নিয়েছেন।
     * কারণ ও নজির গ্রাহকের `module.php`-তে।
     */
    // ⭐ নিজের মেনু আবার (মালিক, ১৬ ডিসেম্বর ২০২৬) — ২০ নভেম্বরে ক্রয়ের ভিতরে বসেছিল (154ac21fa, কেবল মেনু); রুট, চাবি, ডাটা আগের মতো
    'nav' => ['section' => 'business', 'order' => 40],

    // দেনা হিসাবের খাতায় বসে, আর ধরন ও শর্ত মাস্টার ডাটা থেকে
    'depends_on' => ['accounts', 'master_data'],

    'menu' => [
        'dashboard' => [
            ['label' => 'supplier::dashboard.title', 'icon' => 'dashboard', 'route' => 'module.dashboard',
                'route_params' => ['module' => 'supplier'], 'permission' => 'supplier.view'],
        ],

        'master' => [
            // ⓘ ১৬ ডিসেম্বর ২০২৬ (মালিক): "প্রিন্সিপাল দুইবার" — সাধারণ তালিকার সারি বাদ, ধরনের সারিগুলোই সরাসরি মেনুতে (ঠিকানা আগের মতো খোলে)

            /* ⭐ সেবাদাতা — মালিকের নির্দেশ, ১৬ সেপ্টেম্বর ২০২৬: সরবরাহকারীর
               পাশে আলাদা একটা বোতাম, আর সরবরাহকারী বাদে বাকি সব ধরন ওখানে।
               ⓘ আইকন `handover` — মাল নয়, হাতবদল হওয়া সেবা। */
            // ⭐ ধরন ধরে তালিকা (মালিক, ১৬ ডিসেম্বর ২০২৬) — প্রিন্সিপাল সরবরাহকারীর তালিকায়, বাকিরা সেবাদাতার তালিকায় (যেখানে ওরা আগে থেকেই
            //   থাকে); কোম্পানিতে বন্ধ ধরনের সারি নেই ([[PartyKinds]])
            ['label' => 'supplier::menu.kinds.VENDOR', 'icon' => 'supplier', 'route' => 'supplier.index', 'route_params' => ['kind' => 'VENDOR'],
                'permission' => 'supplier.view', 'shown_when' => [PartyKinds::class, 'isOn', ['VENDOR']]],
            // ⭐ owner, 20 Dec 2026: the manufacturer next to the principal; Managio's one "Supplier" row ([[SupplierRows]])
            ['label' => 'supplier::menu.kinds.MANUF', 'icon' => 'supplier', 'route' => 'supplier.index', 'route_params' => ['kind' => 'MANUF'],
                'permission' => 'supplier.view', 'shown_when' => [PartyKinds::class, 'isOn', ['MANUF']]],
            ['label' => 'supplier::menu.managio_list', 'icon' => 'supplier', 'route' => 'supplier.index',
                'permission' => 'supplier.view', 'shown_when' => [SupplierRows::class, 'managioList', []]],
            ['label' => 'supplier::menu.kinds.GENERAL', 'master_list' => true, 'icon' => 'supplier', 'route' => 'supplier.service.index', 'route_params' => ['kind' => 'GENERAL'],
                'permission' => 'supplier.view', 'shown_when' => [SupplierRows::class, 'directSupplier', []]],
            ['label' => 'supplier::menu.kinds.INDIV', 'master_list' => true, 'icon' => 'supplier', 'route' => 'supplier.service.index', 'route_params' => ['kind' => 'INDIV'],
                'permission' => 'supplier.view', 'shown_when' => [PartyKinds::class, 'isOn', ['INDIV']]],
            ['label' => 'supplier::menu.kinds.SERVICE', 'master_list' => true, 'icon' => 'supplier', 'route' => 'supplier.service.index', 'route_params' => ['kind' => 'SERVICE'],
                'permission' => 'supplier.view', 'shown_when' => [PartyKinds::class, 'isOn', ['SERVICE']]],
            ['label' => 'supplier::menu.kinds.TRANSPORT', 'master_list' => true, 'icon' => 'supplier', 'route' => 'supplier.service.index', 'route_params' => ['kind' => 'TRANSPORT'],
                'permission' => 'supplier.view', 'shown_when' => [PartyKinds::class, 'isOn', ['TRANSPORT']]],
        ],
        'reports' => [
            // ⭐ খাতা মেলানো — রিপোর্ট সেন্টার ধাপ ৬ (মালিক, ১ অক্টোবর ২০২৬)
            // ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): তিনটা রিপোর্ট রিপোর্ট সেন্টারে; রোজের "পাওনা তালিকা" আর প্রিন্সিপালের হিসাব মেনুতে
            ['label' => 'supplier::menu.all_reports', 'icon' => 'reports', 'route' => 'reports.center', 'route_params' => ['module' => 'supplier'], 'permission' => 'supplier.report'],
            ['center_only' => true, 'label' => 'supplier::ledger_check.title', 'icon' => 'scale', 'route' => 'supplier.report.show',
                'route_params' => ['slug' => 'ledger-check'], 'permission' => 'supplier.report'],
            ['label' => 'supplier::menu.payable_list', 'icon' => 'wallet', 'route' => 'supplier.report.show',
                'route_params' => ['slug' => 'payable-list'], 'permission' => 'supplier.report'],
            ['center_only' => true, 'label' => 'supplier::menu.ageing', 'icon' => 'clock', 'route' => 'supplier.report.show',
                'route_params' => ['slug' => 'ageing'], 'permission' => 'supplier.report'],

            /*
             * পরিশোধের সময়সূচি — "এই সপ্তাহে কার টাকা দিতে হবে"।
             *
             * ⓘ বয়সের রিপোর্টের পাশে, কারণ প্রশ্ন দুইটা পাশাপাশি:
             * **কত দিন ধরে বাকি** আর **কবে দিতে হবে**।
             */
            ['center_only' => true, 'label' => 'supplier::menu.payment_schedule', 'icon' => 'calendar', 'route' => 'supplier.report.show',
                'route_params' => ['slug' => 'payment-schedule'], 'permission' => 'supplier.report'],

            // ⭐ প্রিন্সিপালের কমিশন — আদায়ের উপর ডিপোর আয়, প্রিন্সিপালের নিজের মাসে (মালিক, ৫ অক্টোবর ২০২৬)
            // ⓘ only where there are principals - never in Managio (owner, 20 Dec 2026)
            ['label' => 'supplier::principal.title', 'icon' => 'wallet', 'route' => 'supplier.report.show',
                'route_params' => ['slug' => 'principal-commission'], 'permission' => 'supplier.report',
                'shown_when' => [PartyKinds::class, 'isOn', ['VENDOR']]],
        ],
    ],

    /*
     * ⭐ ভাউচারের ফর্মে এই মডিউলের তালিকা — ২১ সেপ্টেম্বর ২০২৬।
     *
     * ⚠️ আগে Accounts-এর কন্ট্রোলার এই মডিউলের মডেল সরাসরি ডাকত,
     * অথচ নিচের `depends_on`-এ লেখা আছে এই মডিউল accounts চেনে —
     * উল্টোটা নয়। ⛔ ঘোষণা করলে চক্র হত।
     *
     * ⓘ ঘরটা ভাউচারের পর্দায় বসে, কিন্তু তালিকাটা যার, সে-ই দেয়
     * ([[App\Core\Contracts\OffersChoicesOnAForm]])।
     */
    /*
     * ⭐ ব্যাংক তথ্যের অপেক্ষার বদল অনুমোদনের বাক্সে — ছকের বাইরের সই (নকশা দফা #৬, ২১ অক্টোবর ২০২৬;
     * [[SignaturesWaitingElsewhere]])। ⓘ কোর এই মডিউলের নাম জানে না; বাঁধনটা এখান থেকে।
     */
    'bindings' => [
        SignaturesWaitingElsewhere::class => SupplierBankWaiting::class,
        // ⛔ ভাউচারেও সই-না-পাওয়া ব্যাংকে টাকা নয় (a4, ২৪ অক্টোবর ২০২৬)
        PayeeBankGuard::class => SupplierPayeeBankGuard::class,
        // ⭐ ব্যাংক ফাইলে (BEFTN) সই-পাওয়া পুরো হিসাব (cb-ma-4)
        PayeeBankAccount::class => SupplierPayeeBankAccount::class,
        // ⭐ হিসাবের পর্দায় BIN · TIN আর প্রাপকের ব্যাংক (ঢাকা নম্বরে) — মিল-তালিকা #৬০, #৬৬ (২৫ অক্টোবর ২০২৬)
        PartyTaxIds::class => SupplierTaxIds::class,
        PayeeBankView::class => SupplierPayeeBankView::class,
    ],

    'form_choices' => [
        PayeesOnTheVoucherForm::class,
    ],

    'permissions' => [
        'supplier.view',
        'supplier.create',
        'supplier.update',
        'supplier.delete',
        'supplier.report',

        // ⛔ শুরুর দেনা খাতায় বসানো — টাকার কাজ, নিজের চাবি (অডিট ⛔১২, ৬ অক্টোবর ২০২৬; [[SupplierService]])
        'supplier.opening_balance',

        // ⭐ ব্যাংক তথ্য — দুই হাতে (নকশা দফা #৬, ২১ অক্টোবর ২০২৬; [[SupplierBank]]): পুরো হিসাব নম্বর দেখা, আর দ্বিতীয় সই
        'supplier.bank.view',
        'supplier.bank.approve',
    ],

    /*
     * ⭐ পুরো হিসাব নম্বর — অডিট আর সময়যন্ত্রের সাধারণ পর্দায় ঘর ধরে ঢাকা; নিজের পর্দায় সেবা ঢাকে
     * ([[SupplierBank::accountShown()]]), তাই ব্লেড-খোঁজার `sensitive_fields` নয়।
     */
    'section_guarded_fields' => [
        SupplierBankDetail::class => [
            'account_no' => 'supplier.bank.view',
        ],
    ],

    /* নতুন ইনস্টলে (§৫): Manager সরবরাহকারী দেখা ও রিপোর্ট (বানানো নয়)। */
    'role_templates' => [
        /*
         * ⭐ হিসাবরক্ষক — প্রতিটা কোম্পানিতে ডিফল্টে থাকে। মালিকের নির্দেশ, ২৭
         * সেপ্টেম্বর ২০২৬: *"Accountant role by defolt erp te create thakbe"*।
         * ⓘ জমার দাবির মঞ্জুরি কেবল তাঁর (মালিক, ২৬ সেপ্টেম্বর)।
         */
        'Accountant' => [
            'supplier.view',
            'supplier.report',
            // ⓘ শুরুর দেনা হিসাবের কাজ — গ্রাহকের `customer.opening_balance`-এর জোড়া
            'supplier.opening_balance',
            // ⭐ সরবরাহকারীর ব্যাংক তথ্যে দ্বিতীয় সই আর পুরো নম্বর — হিসাবের কাজ (নকশা দফা #৬)
            'supplier.bank.view',
            'supplier.bank.approve',
        ],
        'Manager' => [
            'supplier.view',
            'supplier.report',
            // ⭐ মালিকের ভূমিকা-ভাগ, ২৭ সেপ্টেম্বর ২০২৬ (*"baki sob tumar poramorso motei koro"*)
            'supplier.create',
            'supplier.update',
        ],
    ],

    'doc_types' => [
        'SUP' => 'supplier::doc.supplier_code',
        // ⭐ সেবাদাতার নিজের সিরিজ — মালিক, ২ অক্টোবর ২০২৬ ([[SupplierService::seriesFor()]])
        'SPD' => 'supplier::doc.service_provider_code',
    ],

    'drill_sources' => [
        'supplier' => Supplier::class,
    ],

    // খতিয়ানের সারিতে সরবরাহকারীর নামও বসতে পারে
    'parties' => [
        'supplier' => 'supplier::menu.party',
    ],

    'custom_fields' => ['supplier'],

    // পুরনো খাতা থেকে আনা — ইমপোর্টের পর্দা এই ঘোষণা থেকেই সারিটা
    // দেখায়, তাই কোর কোডে কোনো মডিউলের নাম লিখতে হয় না।
    'imports' => [
        'supplier' => SupplierImporter::class,
        // ⭐ খাতায় থাকা সরবরাহকারীর পুরনো দেনা (MRG, ২১ ডিসেম্বর ২০২৬; [[PartyOpeningDueImporter]])
        'supplier_opening_due' => SupplierOpeningDueImporter::class,
    ],

    // Report engine এগুলো boot-এ নিবন্ধন করে, তাই রিপোর্ট যোগ করতে
    // কোনো কোর ফাইলে নাম লিখতে হয় না (সেকশন ১৯.৭)।
    /*
     * ⭐ রিপোর্টের সাধারণ ছাঁকনি — সরবরাহকারী তাঁর মডিউলের ([[ReportFilters]], রিপোর্ট সেন্টার ধাপ ১)।
     * ⓘ পর্দা বাছাই-ঘর আঁকে, আর ইঞ্জিন ঠিকানার মান এই তালিকা দিয়ে মেলায় — বাইরের নম্বর এলে রিপোর্টই ফেরে।
     */
    'report_filters' => [
        'supplier_id' => SupplierFilter::class,
    ],

    'reports' => [
        PartyReports::class,
        LedgerCheckReports::class,
        // ⭐ প্রিন্সিপালের কমিশন — কেবল রিপোর্ট, খাতায় কিছু বসে না (মালিক, ৫ অক্টোবর ২০২৬)
        PrincipalCommissionReport::class,
        // ⭐ কমিশনের অঙ্কের উৎস — আদায় আর প্রিন্সিপালকে দেওয়ার খাতা-সারি (মালিক, ২৪ অক্টোবর ২০২৬)
        PrincipalLinesReport::class,
    ],

    /*
     * হোম পর্দার দুইটা সংখ্যা — কোম্পানিকে কত দিতে হবে, আর এই মাসে
     * মার্জিন কত। দুইটাই পরিবেশক ডিপোর রোজকার প্রশ্ন।
     */
    'dashboard' => SupplierDashboard::class,

    /*
     * ⭐ বাকির সীমা বাড়ানো সইয়ে — মালিক, ১৮ নভেম্বর ২০২৬ (সরবরাহকারীর বাকির দেয়াল, [[SupplierCreditWall]])।
     * ⓘ সীমা পেরোলে নতুন বিল বা মাল গ্রহণ পাকা হয় না; খোলার পথ টাকা দেওয়া বা সীমা বাড়ানো, আর বাড়ানো এই ছকে
     * ([[SupplierLimitRequests]])। ⛔ কোনো ছক বীজ হিসেবে বসে না — ছক না থাকলে কেবল মালিক সরাসরি বসান।
     */
    'approvals' => [
        'credit_limit' => 'supplier::approval.credit_limit',
    ],

    /* ⓘ সীমার কাগজ — খাতায় কিছু বসে না, টাকা নড়ে না ([[EveryModuleSaysWhereMoneyMovesTest]]) */
    'moves_money' => [],

    'listeners' => [
        ApprovalDecided::class => [
            // ⭐ শেষ সই পড়লে নতুন সীমা নিজে বসে, "না" হলে অনুরোধ থাকে "না" হয়ে
            ApplyTheSignedSupplierLimit::class,
        ],
    ],

    'widgets' => [
        SupplierWidgets::class,
    ],

    /*
     * ⭐ ফোনের হোম-স্ক্রিন উইজেট — প্রিন্সিপালের কমিশন (মালিক, fe-র মারফত, ২০ অক্টোবর ২০২৬: *"app e dekhate hobe"*)।
     * ⓘ সংখ্যা ওয়েবের বাক্সের হুবহু ([[PrincipalCommissionFigures]]), চাবি `supplier.report`।
     */
    'phone_widgets' => [
        PrincipalCommissionSummary::class,
    ],

    'settings' => [
        [
            'key' => 'supplier.require_bn_name',
            'label' => 'supplier::settings.require_bn_name',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            'key' => 'supplier.require_bin',
            'label' => 'supplier::settings.require_bin',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
    ],
];
