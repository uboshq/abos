<?php

declare(strict_types=1);
use App\Core\Events\ApprovalDecided;
use App\Modules\SalesIntel\Dashboard\SalesIntelDashboard;
use App\Modules\SalesIntel\Imports\DistributorImporter;
use App\Modules\SalesIntel\Imports\OutletImporter;
use App\Modules\SalesIntel\Imports\ProductImporter;
use App\Modules\SalesIntel\Imports\SalesRouteImporter;
use App\Modules\SalesIntel\Imports\TeamMemberImporter;
use App\Modules\SalesIntel\Listeners\MoveTheEntryOnItsDecision;
use App\Modules\SalesIntel\Listeners\MoveTheTargetPlanOnItsDecision;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Reports\Filters\DistributorFilter;
use App\Modules\SalesIntel\Reports\Filters\GeoFilter;
use App\Modules\SalesIntel\Reports\Filters\SrFilter;
use App\Modules\SalesIntel\Reports\SalesIntelReports;

/*
 * ⭐ সেলস ইন্টেলিজেন্স — FMCG কোম্পানির সারা দেশের বিক্রয়-দলের রিপোর্টিং (মালিক, ২৮ নভেম্বর ২০২৬; পরিকল্পনা:
 * "FMCG_Sales_Intelligence_Plan" + "Developer_Blueprint")। "এক কোড, দুই পণ্য": ABOS-এর ভিতরে মডিউল, পরে লাইসেন্স দিয়ে
 * একা বা ABOS-এর সাথে বিক্রি। প্রথমে পাইলট।
 *
 * ⓘ এখন কেবল কাঠামো — প্রতিটা মেনু একটা "শীঘ্রই আসছে" পাতায় খোলে (মালিক: "প্রত্যেকটা মেনু দিয়ে দিবা এবং শীঘ্রই আসছে
 * লেখকে দেবা")। আসল কাজ কাউন্টার শেষ হওয়ার পরে, ধাপে ধাপে; প্রতিটা পর্দা নমুনা → মালিকের ok → কোড।
 *
 * ⓘ পদের গাছ (সব কোম্পানিতে একই, মালিক): SR → Area Manager → RSM → DSM/DDSM → National Sales Manager → GM → CEO।
 * ⓘ IMS = In-Market Sales (ডিস্ট্রিবিউটর → দোকান); পণ্য ধরে বা কেবল টাকায় — দুটোই চলবে।
 */
$soon = fn (string $page, string $label): array => [
    'label' => 'sales_intel::menu.'.$label,
    'icon' => 'list',
    'route' => 'sales_intel.soon',
    'route_params' => ['page' => $page],
    'permission' => 'sales_intel.view',
];

return [
    'code' => 'sales_intel',

    'name' => [
        'en' => 'Sales Intelligence',
        'bn' => 'সেলস ইন্টেলিজেন্স',
    ],

    'version' => '0.1.0',

    // ⓘ ব্যবসার ভাগে, বিক্রয়ের ঠিক পরে (বিক্রয় ৫০, অফার ৫২ বিক্রয়ের ভিতরে, রেস্তোরাঁ ৬০)
    'nav' => ['section' => 'people', 'order' => 20],

    'depends_on' => ['master_data', 'customer', 'sales', 'inventory'],

    'dashboard' => SalesIntelDashboard::class,

    'menu' => [
        'dashboard' => [
            // ⭐ জাতীয় ড্যাশবোর্ড — তৈরি (১ ডিসেম্বর ২০২৬, নমুনা v2-এর পর্দা ১)
            ['label' => 'sales_intel::menu.dashboard', 'icon' => 'dashboard', 'route' => 'module.dashboard', 'route_params' => ['module' => 'sales_intel'], 'permission' => 'sales_intel.view'],
            // ⭐ নমুনা v4-এর পর্দা ১৩ — তৈরি (৫ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.today', 'icon' => 'list', 'route' => 'sales_intel.today.index', 'permission' => 'sales_intel.view'],
            // ⭐ নমুনা v6-এর পর্দা ২৮ — ডিপো ও SR-এর মাসের চিত্র (১০ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.board', 'icon' => 'list', 'route' => 'sales_intel.board.index', 'permission' => 'sales_intel.report'],
        ],
        'master' => [
            ['label' => 'sales_intel::menu.geography', 'icon' => 'globe', 'route' => 'sales_intel.geography.index', 'permission' => 'sales_intel.master.view'],
            // ⭐ ধাপ ২ — তৈরি (১ ডিসেম্বর ২০২৬)
            // ⓘ আইকন সেগুলোই যা সত্যিই আঁকে (EveryIconNameActuallyDrawsSomethingTest — truck/store/map আঁকে না)
            ['label' => 'sales_intel::menu.distributors', 'icon' => 'building', 'route' => 'sales_intel.distributors.index', 'permission' => 'sales_intel.master.view'],
            ['label' => 'sales_intel::menu.outlets', 'icon' => 'customer', 'route' => 'sales_intel.outlets.index', 'permission' => 'sales_intel.master.view'],
            ['label' => 'sales_intel::menu.routes', 'icon' => 'globe', 'route' => 'sales_intel.routes.index', 'permission' => 'sales_intel.master.view'],
            ['label' => 'sales_intel::menu.team', 'icon' => 'people', 'route' => 'sales_intel.team.index', 'permission' => 'sales_intel.master.view'],
            // ⭐ নমুনা v4-এর পর্দা ১৪ — তৈরি (৫ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.products', 'icon' => 'list', 'route' => 'sales_intel.products.index', 'permission' => 'sales_intel.master.view'],
        ],
        'transactions' => [
            // ⭐ ধাপ ৩ — তৈরি (১ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.ims', 'icon' => 'list', 'route' => 'sales_intel.entries.create', 'route_params' => ['kind' => 'secondary'], 'permission' => 'sales_intel.entry.create'],
            // ⭐ নমুনা v3-এর পর্দা ৭ ও ৮ — তৈরি (২ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.delivery', 'icon' => 'challan', 'route' => 'sales_intel.entries.create', 'route_params' => ['kind' => 'delivery'], 'permission' => 'sales_intel.entry.create'],
            ['label' => 'sales_intel::menu.returns', 'icon' => 'list', 'route' => 'sales_intel.entries.create', 'route_params' => ['kind' => 'return'], 'permission' => 'sales_intel.entry.create'],
            ['label' => 'sales_intel::menu.collection', 'icon' => 'list', 'route' => 'sales_intel.collections.index', 'permission' => 'sales_intel.view'],
            ['label' => 'sales_intel::menu.primary', 'icon' => 'list', 'route' => 'sales_intel.entries.create', 'route_params' => ['kind' => 'primary'], 'permission' => 'sales_intel.entry.create'],
            // ⭐ নমুনা v4-এর পর্দা ১৫ — তৈরি (৫ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.distributor_summary', 'icon' => 'list', 'route' => 'sales_intel.summary.index', 'permission' => 'sales_intel.report'],
            // ⭐ ডিপোর মজুদ — পরিকল্পনার গ-৫ (নমুনা v6-এর পর্দা ২৪, ১০ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.stock', 'icon' => 'list', 'route' => 'sales_intel.stock.index', 'permission' => 'sales_intel.report'],
            // ⭐ নমুনা v4-এর পর্দা ১৬ — তৈরি (৫ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.reconcile', 'icon' => 'list', 'route' => 'sales_intel.reconcile.index', 'permission' => 'sales_intel.view'],
            // ⭐ নমুনা v3-এর পর্দা ১০–১১ (abos-82) — ইনসেনটিভের নিয়ম ও হিসাব, বাজেট ও লক্ষ্য
            ['label' => 'sales_intel::menu.incentive_schemes', 'icon' => 'list', 'route' => 'sales_intel.incentives.index', 'permission' => 'sales_intel.view'],
            // ⓘ ইনসেনটিভের হিসাব আর বাজেট — মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): ইনসেনটিভ আর লক্ষ্যের তালিকার নিজের ট্যাবে (`?tab=calc`, `?tab=budget`)
            ['label' => 'sales_intel::menu.targets', 'icon' => 'list', 'route' => 'sales_intel.targets.index', 'permission' => 'sales_intel.view'],
            // ⭐ নমুনা v4-এর পর্দা ১৭ — তৈরি (৫ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.forecast', 'icon' => 'list', 'route' => 'sales_intel.forecast.index', 'permission' => 'sales_intel.report'],
        ],
        'approval' => [
            ['label' => 'sales_intel::menu.waiting', 'icon' => 'check', 'route' => 'sales_intel.review.index', 'permission' => 'sales_intel.entry.approve'],
            // ⭐ নমুনা v4-এর পর্দা ১৮ — তৈরি (৫ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.submitted', 'icon' => 'list', 'route' => 'sales_intel.submitted.index', 'permission' => 'sales_intel.entry.create'],
        ],
        'reports' => [
            // ⭐ নমুনা v3-এর পর্দা ১২ — রিপোর্ট ইঞ্জিনে ([[SalesIntelReports]]); বারোটাই, নমুনার ক্রমে (৫ ইনসেনটিভ, ১১ বাজেট — fe/si-targets)
            // ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): দৈনিক IMS মেনুতে থাকে, বাকি এগারোটা রিপোর্ট সেন্টারে (`center_only`) — এই এক সারি সেখানে নেয়
            ['label' => 'sales_intel::menu.all_reports', 'icon' => 'reports', 'route' => 'reports.center', 'route_params' => ['module' => 'sales_intel'], 'permission' => 'sales_intel.report'],
            ...array_map(
                fn (string $slug, string $label) => [...($slug === 'daily-ims' ? [] : ['center_only' => true]), 'label' => 'sales_intel::menu.'.$label, 'icon' => 'list', 'route' => 'sales_intel.report.show',
                    'route_params' => ['slug' => $slug], 'permission' => 'sales_intel.report'],
                ['daily-ims', 'delivery', 'lifting', 'distributor-summary', 'incentive', 'collection', 'sr-daily', 'by-area', 'by-region', 'by-division', 'budget', 'by-month'],
                ['r_daily_ims', 'r_delivery', 'r_lifting', 'r_distributor', 'r_incentive', 'r_collection', 'r_am_daily', 'r_rsm', 'r_dsm', 'r_national', 'r_budget', 'r_annual'],
            ),
        ],
        'settings' => [
            ['label' => 'sales_intel::menu.settings', 'icon' => 'settings', 'route' => 'sales_intel.settings', 'permission' => 'sales_intel.settings.manage'],
            // ⭐ নমুনা v6-এর পর্দা ২৩ — সংযোগের ঘর, সব পথ এক তালিকায় (১০ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.hub', 'icon' => 'list', 'route' => 'sales_intel.connect.hub', 'permission' => 'sales_intel.settings.manage'],
            // ⭐ "শীঘ্রই" থেকে আসল পর্দা — API চাবি, ABOS সংযোগ, Excel আমদানি (মালিক, ১৭ ডিসেম্বর ২০২৬: "শীঘ্রই আসছে" মেনুগুলো শেষ করো)
            ['label' => 'sales_intel::menu.api', 'icon' => 'list', 'route' => 'sales_intel.connect.keys', 'permission' => 'sales_intel.settings.manage'],
            ['label' => 'sales_intel::menu.abos_link', 'icon' => 'list', 'route' => 'sales_intel.connect.link', 'permission' => 'sales_intel.settings.manage'],
            ['label' => 'sales_intel::menu.import', 'icon' => 'list', 'route' => 'sales_intel.connect.import', 'permission' => 'sales_intel.master.manage'],
            // ⭐ নমুনা v6-এর পর্দা ২৫ — বাইরের সফটওয়্যারের কোড মেলানো, অপেক্ষার এন্ট্রি (৭ ডিসেম্বর ২০২৬)
            ['label' => 'sales_intel::menu.codes', 'icon' => 'list', 'route' => 'sales_intel.connect.codes', 'permission' => 'sales_intel.settings.manage'],
        ],
    ],

    'permissions' => [
        'sales_intel.view',
        // ⭐ ধাপ ২ — মাস্টার তালিকা (এলাকা, দল, ডিস্ট্রিবিউটর, রুট, দোকান)
        'sales_intel.master.view',
        'sales_intel.master.manage',
        // ⭐ ধাপ ৩ — এন্ট্রি: লেখা/জমা, আর যাচাই (AM — নিজের এন্ট্রিতে নয়)
        'sales_intel.entry.create',
        'sales_intel.entry.approve',
        // ⭐ সেটিংস (পর্দা ৬) — কোন পথ খোলা, শেষ সময়; ডিফল্টে কোনো রোলে নয়, কেবল মালিক (সুপার অ্যাডমিন)
        'sales_intel.settings.manage',
        // ⭐ আদায় ব্যাংকের সাথে মেলানো — Finance (পরিকল্পনা §৪.৪; নমুনা v3-এর পর্দা ৯)
        'sales_intel.collection.match',
        // ⭐ রিপোর্ট (নমুনা v3-এর পর্দা ১২)
        'sales_intel.report',
        // ⭐ লক্ষ্য ও বাজেট (পর্দা ১০) — লেখা/জমা, আর GM/CEO-র অনুমোদন (নিজের জমায় নয়); ইনসেনটিভের নিয়ম ও হিসাব (পর্দা ১১)
        'sales_intel.target.manage',
        'sales_intel.target.approve',
        'sales_intel.incentive.manage',
    ],

    'role_templates' => [
        'Manager' => ['sales_intel.view', 'sales_intel.master.view', 'sales_intel.master.manage', 'sales_intel.entry.create', 'sales_intel.entry.approve', 'sales_intel.report',
            // ⓘ লক্ষ্য লেখা আর ইনসেনটিভের নিয়ম — হ্যাঁ; লক্ষ্যের অনুমোদন (GM/CEO) — না, সেটা মালিক নিজে বা যাঁকে দেন
            'sales_intel.target.manage', 'sales_intel.incentive.manage'],
        // ⓘ ব্যাংক মেলানো হিসাবরক্ষকের কাজ — যেমন বিক্রয়ের জমার দাবি মেলানো (`sales.claim.match`)
        'Accountant' => ['sales_intel.view', 'sales_intel.collection.match', 'sales_intel.report'],
    ],

    // ⭐ মেনুতে সারি নেই এমন রিপোর্ট — ভাঁজ করা "রিপোর্ট" আর রিপোর্ট সেন্টারে ওঠে (মালিক, ৩০ ডিসেম্বর ২০২৬; [[ReportFold]])
    'report_lists' => [
        ['route' => 'sales_intel.report.show', 'permission' => 'sales_intel.report', 'slugs' => [
            'entries' => 'sales_intel::report.entries',
        ]],
    ],

    // ⭐ রিপোর্টের সংজ্ঞা — ReportEngine এখান থেকে নিবন্ধন করে (নমুনা v3-এর পর্দা ১২)
    'reports' => [SalesIntelReports::class],

    // ⭐ মাস্টার তালিকার আমদানি — নমুনা v4-এর পর্দা ২১ (সমন্বয়কের অংশ, ৫ ডিসেম্বর ২০২৬); সব, নয়তো কিছুই না ([[MasterImporter]])
    'imports' => [
        'si_distributors' => DistributorImporter::class,
        'si_routes' => SalesRouteImporter::class,
        'si_outlets' => OutletImporter::class,
        'si_team' => TeamMemberImporter::class,
        // ⓘ পণ্য — Inventory-র আসল আমদানি, একই টেবিল (পরিকল্পনার কাজ ১৩, "শুধু সেলস ইন্টেলিজেন্স" সংস্করণ)
        'si_products' => ProductImporter::class,
    ],

    // ⓘ এন্ট্রির তালিকার ছাঁকনি — সারাংশের অঙ্ক থেকে সেই সারির এন্ট্রিগুলো খোলে ([[SalesIntelReports::entries()]]); নাম `si_`-দিয়ে, অন্য মডিউলের সাথে না মিশতে
    'report_filters' => [
        'si_distributor_id' => DistributorFilter::class,
        'si_sr_id' => SrFilter::class,
        'si_geo_id' => GeoFilter::class,
    ],

    // ⭐ অনুমোদন ABOS-এর ইঞ্জিনে (পরিকল্পনা §৫) — ছক না থাকলে স্বয়ংক্রিয় পাশ নেই, AM-এর যাচাই ([[EntryService]])
    'approvals' => ['entry' => 'sales_intel::message.entry_approval', 'target_plan' => 'sales_intel::target.approval'],

    // ⓘ রিপোর্টের টাকার ঘর থেকে এন্ট্রি খোলে ([[\App\Core\Engines\Drill\DrillResolver]])
    'drill_sources' => [
        'si_entry' => Entry::class,
    ],

    // ⓘ এলাকার গাছ — একই নামের ঘর দুবার বসলে নকল-পাহারা সতর্ক করে (কাজ আটকায় না; মালিক, ১৮ নভেম্বর ২০২৬)
    'duplicates' => [
        ['model' => GeoUnit::class, 'name' => ['name_en', 'name_bn']],
    ],

    'listeners' => [
        ApprovalDecided::class => [
            MoveTheEntryOnItsDecision::class,
            MoveTheTargetPlanOnItsDecision::class,
        ],
    ],

    /*
     * ⭐ এন্ট্রির সুইচ (মালিক, ১ ডিসেম্বর ২০২৬, নমুনা v2-এর পর্দা ৬; "ok"):
     * *"প্রাইমারি এবং সেকেন্ডারি … প্রোডাক্টওয়াইজ দিতে অসুবিধা হয় … টোটাল ভ্যালুটা দিলেই হবে … একটা সুইচ রাখতে হবে
     * যদি কেউ ম্যান্ডেটরি দিতে চায় তাহলে ম্যান্ডেটরিতে চাপ দিবে"*।
     * ⓘ বন্ধ (ডিফল্ট) = পণ্য ধরে অথবা শুধু মোট টাকায়; চালু = পণ্য ধরে দিতেই হবে। প্রাইমারি আর সেকেন্ডারি আলাদা।
     */
    'settings' => [
        ['key' => 'sales_intel.primary_product_required', 'label' => 'sales_intel::settings.primary_product_required', 'type' => 'boolean', 'default' => false, 'group' => 'entry'],
        ['key' => 'sales_intel.secondary_product_required', 'label' => 'sales_intel::settings.secondary_product_required', 'type' => 'boolean', 'default' => false, 'group' => 'entry'],
        ['key' => 'sales_intel.outlet_required', 'label' => 'sales_intel::settings.outlet_required', 'type' => 'boolean', 'default' => false, 'group' => 'entry'],
        ['key' => 'sales_intel.free_goods_separate', 'label' => 'sales_intel::settings.free_goods_separate', 'type' => 'boolean', 'default' => true, 'group' => 'entry'],
        // ⓘ দৈনিক এন্ট্রির শেষ সময় — পেরোলে AM "কে দেয়নি" তালিকা পান; কাজ আটকায় না (মালিক, ১৮ নভেম্বর: সতর্কতা কাজ থামায় না)
        ['key' => 'sales_intel.entry_deadline', 'label' => 'sales_intel::settings.entry_deadline', 'type' => 'string', 'default' => '22:00', 'group' => 'entry'],
        // ⭐ রোজ সকালের সারাংশ ইমেইল (পরিকল্পনার গ-১০; নমুনা v6 "রোজ সকালে ইমেইলে সারাংশ") — বন্ধ ডিফল্ট: কোম্পানি নিজে চালু করে
        ['key' => 'sales_intel.morning_mail', 'label' => 'sales_intel::settings.morning_mail', 'type' => 'boolean', 'default' => false, 'group' => 'mail'],
        ['key' => 'sales_intel.morning_mail_at', 'label' => 'sales_intel::settings.morning_mail_at', 'type' => 'string', 'default' => '07:30', 'group' => 'mail'],
    ],

    'moves_money' => [],
];
