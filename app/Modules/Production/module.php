<?php

declare(strict_types=1);
use App\Core\Events\ApprovalDecided;
use App\Modules\Production\Dashboard\ProductionDashboard;
use App\Modules\Production\Listeners\ApplyTheSignedBomChange;
use App\Modules\Production\Listeners\ApplyTheSignedRelease;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Reports\Filters\WorkCenterFilter;
use App\Modules\Production\Reports\ProductionReports;

/**
 * ⭐ প্রোডাকশন স্যুট — ফ্যাক্টরির উৎপাদন (মালিক, ২২ ডিসেম্বর ২০২৬; পরিকল্পনা: মালিকের-ফাইল/পরিকল্পনা-প্রোডাকশন-স্যুট-২২-ডিসেম্বর)।
 *
 * ধাপ ১: BOM আর উৎপাদন আদেশ — পরিকল্পিত → ছাড়া → কাঁচামাল দেওয়া → তৈরি মাল গ্রহণ → বন্ধ; চলতি কাজ (১১২২) আর
 * উৎপাদন খরচের পার্থক্য (৫১৫৫)। ধাপ ২: পর্দা — BOM, আদেশের তালিকা/পাতা/ছাপা, মেনু, ড্যাশবোর্ড।
 */
return [
    'code' => 'production',

    'name' => [
        'en' => 'Production',
        'bn' => 'উৎপাদন',
    ],

    'version' => '0.1.0',

    // ⓘ ব্যবসার ভাগের শেষে (৭৪) — মালিকের ২০ ডিসেম্বরের তালিকায় প্রোডাকশন নেই; আগে ৭২ ছিল, সার্ভিসের সাথে একই ঘর (pa2, ২৩ ডিসেম্বর ২০২৬)
    'nav' => ['section' => 'business', 'order' => 74],

    'depends_on' => ['master_data', 'accounts', 'inventory'],

    'dashboard' => ProductionDashboard::class,

    /*
     * ⭐ ধাপ ২ (২২ ডিসেম্বর ২০২৬): তিনটা চাবি — দেখা, BOM সাজানো, আদেশ চালানো। প্রতিটা রুটে যাচাই হয় ([[Routes/web.php]]);
     *   আদেশের প্রতিটা ধাপ (ছাড়া, কাঁচামাল, গ্রহণ, বন্ধ, বাতিল) একই চাবির পেছনে — এক মেঝের লোকই পুরো আদেশ চালান।
     */
    'permissions' => [
        'production.view',
        'production.bom.manage',
        'production.order.manage',
        // ⭐ রিপোর্ট সেন্টারের পাঁচ রিপোর্ট — টাকার ঘর আলাদা করে `inventory.cost.view` চায়
        'production.report',
        // ⭐ মেঝের পর্দা (দ্বিতীয় ভাগ, কাজ ১) — লাইনের কর্মী: শুরু/থামা, স্ক্যান, তৈরি মাল, নষ্ট; BOM বা আদেশ সাজানো নয়
        'production.floor',
    ],

    'role_templates' => [
        'Manager' => ['production.view', 'production.bom.manage', 'production.order.manage', 'production.report', 'production.floor'],
        'Warehouse' => ['production.view', 'production.order.manage', 'production.floor'],
        'Production Operator' => ['production.floor'],
    ],

    /*
     * ⭐ মেনু নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬) — কেবল যে পর্দা সত্যিই আছে; "নতুন আদেশ"/"নতুন BOM" তালিকার "নতুন" বোতামে আর
     *   উপরের + বোতামে (config/create_menu.php 'production_order'), মেনুর সারি নয়। কাজের জায়গা, MRP, মান যাচাই, বাইরে কাজ — পর্দার সাথে আসবে।
     */
    'menu' => [
        'dashboard' => [
            ['label' => 'production::menu.dashboard', 'icon' => 'dashboard', 'route' => 'module.dashboard',
                'route_params' => ['module' => 'production'], 'permission' => 'production.view'],
        ],
        'transactions' => [
            ['label' => 'production::menu.orders', 'icon' => 'list', 'route' => 'production.order.index', 'permission' => 'production.view'],
            ['label' => 'production::menu.floor', 'icon' => 'clock', 'route' => 'production.floor.index', 'permission' => 'production.floor'],
            ['label' => 'production::menu.mrp', 'icon' => 'swap', 'route' => 'production.mrp.index', 'permission' => 'production.view'],
            ['label' => 'production::menu.capacity', 'icon' => 'calendar', 'route' => 'production.capacity.index', 'permission' => 'production.view'],
            ['label' => 'production::menu.schedule', 'icon' => 'list', 'route' => 'production.capacity.schedule', 'permission' => 'production.view'],
            ['label' => 'production::menu.maintenance', 'icon' => 'settings', 'route' => 'production.maintenance.index', 'permission' => 'production.view'],
            ['label' => 'production::menu.oee', 'report_fold' => true, 'icon' => 'reports', 'route' => 'production.maintenance.oee', 'permission' => 'production.view'],
            ['label' => 'production::menu.qc', 'icon' => 'check', 'route' => 'production.qc.index', 'permission' => 'production.view'],
            ['label' => 'production::menu.job_work', 'icon' => 'send', 'route' => 'production.jobwork.index', 'permission' => 'production.view'],
        ],
        'master' => [
            ['label' => 'production::menu.boms', 'master_list' => true, 'icon' => 'book', 'route' => 'production.bom.index', 'permission' => 'production.view'],
            ['label' => 'production::menu.work_centers', 'master_list' => true, 'icon' => 'settings', 'route' => 'production.workcenter.index', 'permission' => 'production.view'],
            ['label' => 'production::menu.qc_specs', 'master_list' => true, 'icon' => 'check', 'route' => 'production.qcspec.index', 'permission' => 'production.view'],
            // ⛔ মেনুর সারিতে কেবল মডিউলের নিজের চাবি (ModuleDefinition বুটে থামায়); খরচ দেখার চাবি দরজায় — রুট দুটোই চায়
            ['label' => 'production::menu.cost_whatif', 'report_fold' => true, 'icon' => 'swap', 'route' => 'production.cost.whatif', 'permission' => 'production.view'],
        ],
        // ⭐ রিপোর্ট — মেনুতে একটাই সারি (রিপোর্ট সেন্টার); পাঁচটা রিপোর্ট কেবল সেন্টারে (`center_only`, নিয়ম ক)
        'reports' => [
            ['label' => 'production::menu.all_reports', 'icon' => 'reports', 'route' => 'reports.center', 'route_params' => ['module' => 'production'], 'permission' => 'production.report'],
            ['center_only' => true, 'label' => 'production::report.variance', 'icon' => 'wallet', 'route' => 'production.report.show',
                'route_params' => ['slug' => 'variance'], 'permission' => 'production.report'],
            ['center_only' => true, 'label' => 'production::report.material_use', 'icon' => 'alert-triangle', 'route' => 'production.report.show',
                'route_params' => ['slug' => 'material-use'], 'permission' => 'production.report'],
            ['center_only' => true, 'label' => 'production::report.work_center_hours', 'icon' => 'clock', 'route' => 'production.report.show',
                'route_params' => ['slug' => 'work-center-hours'], 'permission' => 'production.report'],
            ['center_only' => true, 'label' => 'production::report.lead_time', 'icon' => 'calendar', 'route' => 'production.report.show',
                'route_params' => ['slug' => 'lead-time'], 'permission' => 'production.report'],
            ['center_only' => true, 'label' => 'production::report.goods_out', 'icon' => 'send', 'route' => 'production.report.show',
                'route_params' => ['slug' => 'goods-out'], 'permission' => 'production.report'],
            // ⭐ লটের বংশলতিকা (দ্বিতীয় ভাগ, কাজ ২) — একটা লটের পেছনে আর সামনে
            ['center_only' => true, 'label' => 'production::report.lot_genealogy', 'icon' => 'reports', 'route' => 'production.lot.trace',
                'permission' => 'production.report'],
            ['center_only' => true, 'label' => 'production::report.wip_month_end', 'icon' => 'wallet', 'route' => 'production.report.show',
                'route_params' => ['slug' => 'wip-month-end'], 'permission' => 'production.report'],
            ['center_only' => true, 'label' => 'production::report.work_center_log', 'icon' => 'clock', 'route' => 'production.report.show',
                'route_params' => ['slug' => 'work-center-log'], 'permission' => 'production.report'],
        ],
    ],

    /*
     * ⭐ BOM বদলের প্রস্তাব (ECO, ২৩ ডিসেম্বর ২০২৬) — ছক চালু থাকলে নতুন সংস্করণ সই ছাড়া চালু হয় না; ছক নেই বা বন্ধ = সাথে সাথে
     *   ([[BomChanges]])। শেষ সইয়ে [[ApplyTheSignedBomChange]]।
     */
    'approvals' => [
        'bom_change' => 'production::message.eco_approval_action',
        // ⭐ আদেশ ছাড়া — আদর্শ খরচের অঙ্ক ধরে ছকের শর্ত ([[ProductionOrders::release()]])
        'order_release' => 'production::message.release_approval_action',
    ],

    'moves_money' => [],

    'listeners' => [
        ApprovalDecided::class => [
            ApplyTheSignedBomChange::class,
            ApplyTheSignedRelease::class,
        ],
    ],

    // ⓘ নকল-পাহারা (DuplicationEngine) — দুটো "Mixer" কেন্দ্র থাকলে সময়ের খাতা আর ক্ষমতার ছকে কোনটা কোনটা বোঝা যায় না
    'duplicates' => [
        ['model' => WorkCenter::class, 'name' => ['name_en', 'name_bn']],
    ],

    'doc_types' => [
        'PRD' => 'production::doc.order',
        'ECO' => 'production::doc.bom_change',
        'IPQ' => 'production::doc.inprocess_check',
    ],

    'reports' => [
        ProductionReports::class,
    ],

    /* ⭐ রিপোর্টের ছাঁকনি "কাজের জায়গা" — ওয়েবের বাছাই-ঘর আর ফোন এক উৎসে ([[ReportFilters]]; int-24-এর লাল, ২৪ ডিসেম্বর ২০২৬) */
    'report_filters' => [
        'work_center_id' => WorkCenterFilter::class,
    ],

    /*
     * ⛔ গ্রহণের ছাদ — পরিকল্পনার ওপরে কত % পর্যন্ত তৈরি মাল তোলা যায় (SAP-এর over-delivery tolerance; ব্যবসার নিয়ম ভাঙার খোঁজ,
     *   ২৩ ডিসেম্বর ২০২৬)। আদেশের নিজের ঘর থাকলে সেটাই ([[ProductionOrders::overReceiptPercent()]])। ০–৫০।
     */
    'settings' => [
        [
            'key' => 'production.over_receipt_percent',
            'label' => 'production::settings.over_receipt_percent',
            'type' => 'integer',
            'default' => 10,
            'min' => 0,
            'max' => 50,
            'group' => 'limits',
        ],
    ],
];
