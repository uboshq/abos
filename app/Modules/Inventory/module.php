<?php

declare(strict_types=1);

use App\Core\Engines\Print\PaperSize;
use App\Core\Events\ApprovalDecided;
use App\Core\Support\Edition;
use App\Models\UserDataScope;
use App\Modules\Inventory\Assistant\StockOnHandTool;
use App\Modules\Inventory\Assistant\StockSummaryTool;
use App\Modules\Inventory\Dashboard\InventoryDashboard;
use App\Modules\Inventory\Dashboard\InventoryWidgets;
use App\Modules\Inventory\Imports\OpeningStockImporter;
use App\Modules\Inventory\Imports\PriceUpdateImporter;
use App\Modules\Inventory\Imports\ProductImporter;
use App\Modules\Inventory\Listeners\FinishTheIssueOnTheLastSignature;
use App\Modules\Inventory\Models\CostLayer;
use App\Modules\Inventory\Models\CostLayerUse;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\StockTransfer;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Phone\StockTransferPaper;
use App\Modules\Inventory\Reports\Filters\BatchFilter;
use App\Modules\Inventory\Reports\Filters\ProductFilter;
use App\Modules\Inventory\Reports\Filters\WarehouseFilter;
use App\Modules\Inventory\Reports\InventoryAnalysisReports;
use App\Modules\Inventory\Reports\InventoryControlReports;
use App\Modules\Inventory\Reports\StockReports;
use App\Modules\Inventory\Services\GoodsWaitingToBePlaced;
use App\Modules\Inventory\Support\SerialRow;
use App\Modules\Inventory\Support\StockProcess;
use App\Modules\Inventory\Widgets\StockAlertsSummary;

/**
 * Inventory — প্ল্যান Phase 6।
 *
 * এই মডিউলের কেন্দ্রে একটাই ধারণা: **স্টক একটা খতিয়ান, একটা সংখ্যা নয়।**
 *
 * প্রতিটা চলাচল একটা সারি — কী এল, কী গেল, কেন। "আছে কত" প্রশ্নের উত্তর
 * ওই সারিগুলোর যোগফল, আলাদা কোনো কলাম নয়। হিসাবের খাতায় ঠিক একই
 * সিদ্ধান্ত, একই কারণে: দুই কপি একদিন আলাদা হয়, আর তখন কোনটা সত্যি তা
 * বলার উপায় থাকে না। গুদামে ওই দিনটা আসে যখন কেউ বলে "খাতায় ৫০, তাকে ৪৭"।
 *
 * চারটা অবস্থা, আর ওদের মধ্যেকার অঙ্কটাই পুরো মডিউলের ভিত্তি:
 *
 *     Floor      = যা সত্যিই তাকে আছে
 *       − Reserved   = অনুমোদিত অর্ডারে ধরা
 *       − Hold       = আটকানো, কারণ সহ
 *       = Available  = যা বেচা যাবে
 *
 * Hold-এর কারণ তিন রকম, আর তৃতীয়টা ত্রুটি নয় — দাম বাড়ার অপেক্ষায় ধরে
 * রাখা একটা সিদ্ধান্ত। রিপোর্টে দুইটা মিলিয়ে ফেললে মালিক ভাবতেন তার
 * মালে সমস্যা, অথচ ওটা তার কৌশল।
 */
return [
    'code' => 'inventory',

    'name' => [
        'en' => 'Inventory',
        'bn' => 'মজুদ',
    ],

    'version' => '1.0.0',

    /*
     * সাইডবারে কোথায় — নির্ভরতার ক্রম নয়, মানুষের ক্রম।
     *
     * ক্রয় আর বিক্রয়ের মাঝখানে দাঁড়ানো জিনিসটা, তাই মাঝখানেই।
     *
     * দলগুলোর তালিকা আর কেন এটা `depends_on`-এর থেকে আলাদা:
     * [[ModuleDefinition::NAV_SECTIONS]].
     */
    'nav' => ['section' => 'business', 'order' => 60],

    // একক, ভ্যাট ও কারণ-কোড মাস্টার ডাটা থেকে; মূল্যায়ন হিসাবের খাতায় যায়
    'depends_on' => ['master_data', 'accounts'],

    'menu' => [
        /*
         * ড্যাশবোর্ড — মডিউলের প্রথম সারি।
         *
         * ── কেন `route_params` লাগে ─────────────────────────────────
         * রুটটা কোরের একটাই (`dashboard/{module}`), তাই কোন মডিউলের
         * ড্যাশবোর্ড সেটা মডিউলকেই বলতে হয়। প্রতিটা মডিউলের আলাদা
         * রুট বানালে এই লাইনটা লাগত না, কিন্তু তখন বারোটা রুট ফাইলে
         * বারোটা প্রায়-একই লাইন থাকত।
         */
        'dashboard' => [
            ['label' => 'inventory::dashboard.title', 'icon' => 'dashboard', 'route' => 'module.dashboard',
                'route_params' => ['module' => 'inventory'], 'permission' => 'inventory.stock.view'],
        ],

        'master' => [
            ['label' => 'inventory::menu.products', 'icon' => 'inventory', 'route' => 'inventory.product.index', 'permission' => 'inventory.product.view'],

            /*
             * লেবেল ছাপা — পণ্যের ঠিক নিচে।
             *
             * পণ্যের তালিকা থেকেই লোকে এখানে আসেন: মাল ঢুকল, নতুন
             * পণ্য বসল, এবার গায়ে সাঁটার কাগজ চাই।
             */
            ['label' => 'inventory::label.title', 'icon' => 'printer', 'route' => 'inventory.label.index',
                'permission' => 'inventory.product.view',
                // ⓘ Managio-তে এই পাতা রিটেইল ম্যানেজমেন্টের মেনুতে (দোকানের ঘর) — দুই জায়গায় দুই নামে একই পাতা নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)
                'shown_when' => [Edition::class, 'isNot', ['managio']]],

            ['label' => 'inventory::menu.warehouses', 'icon' => 'building', 'route' => 'inventory.warehouse.index', 'permission' => 'inventory.warehouse.view', 'needs_setting' => 'inventory.full_process'],

            /*
             * রেসিপি — মাস্টারে, লেনদেনে নয়।
             *
             * একটা রেসিপি লেনদেন নয়; ওটা একটা **নিয়ম**, যেটা একবার
             * লিখে রাখা হয় আর তারপর প্রতিটা বিক্রিতে কাজে লাগে —
             * পণ্যের একক বা ভ্যাটের হারের মতোই।
             *
             * লেনদেনের মেনুতে রাখলে লোকে রোজ ওখানে যেতেন, আর যেটা
             * বছরে দুইবার বদলায় সেটা রোজকার কাজের সাথে মিশে যেত।
             */
        ],
        'transactions' => [
            /*
             * ⭐ মাল গ্রহণ — মালিকের সীমানার টেবিল, ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ── ⓘ কাগজটা এখনো Purchase-এ, দরজাটা এখানে ──────────────
             * মালিকের টেবিল বলে গ্রহণ **Inventory-র কাজ**, আর Purchase
             * কেবল সূত্র ও ট্রিগার দেবে। ⛔ কিন্তু মডেল, সেবা, রুট,
             * পর্দা আর তিন-মুখী মিলকরণের তিনটা সুইচ — সবই আজ Purchase-এ
             * বাঁধা, আর এক দিনে সরালে কয়েক দিন গ্রহণের পর্দা ভাঙা থাকত।
             *
             * ⭐ তাই দুই ধাপ, আর এটা প্রথমটা: **ব্যবহারকারীর কাছে
             * জিনিসটা আজ থেকেই Inventory-র**, অথচ একটা টেবিলও নড়ে না।
             * ⓘ ভিতরটা সরবে পরে, আর তখন এই সারিটার রুটই কেবল বদলাবে।
             *
             * ⚠️ চাবি ও সুইচ দুইটাই ক্রয়ের নিজেরটা — ⛔ নতুন চাবি
             * বানালে একই পর্দার দুইটা অনুমতি হত, আর নতুন সুইচ বানালে
             * একটা বন্ধ করে মানুষ অবাক হতেন যে পর্দাটা তবু খোলে।
             *
             * ⭐ ক্রয় মডিউল বন্ধ থাকলেও সারিটা থাকে আর মাল গ্রহণের পাতাগুলো খোলে — মডিউল একে অপরের উপর নির্ভর নয়
             * (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৩; [[MenuSwitches::itemIsOn()]], `opens`)।
             */
            ['label' => 'inventory::menu.goods_receipt', 'icon' => 'inbox', 'from' => 'purchase',
                'route' => 'purchase.receipt.index', 'permission' => 'purchase.receipt.view',
                'setting' => 'purchase.screen_receipts', 'opens' => ['purchase.receipt.*'],
                // ⓘ অতিথি সারি — দরজা ক্রয়ের, তাই পূর্ণ মজুদ পদ্ধতি বন্ধে কেবল মেনু থেকে সরে (Managio, [[StockProcess]])
                'shown_when' => [StockProcess::class, 'full']],

            /*
             * বসানোর সারিটা মজুদের **ঠিক আগে** — মালিকের সিদ্ধান্ত,
             * ৫ সেপ্টেম্বর ২০২৬।
             *
             * ── আগে এখানে উল্টোটা লেখা ছিল, আর যুক্তিটাও লেখা ছিল ────
             * *"মাল আসে → বুঝে নেওয়া হয় → তারপর গোনা-সমন্বয়"* — অর্থাৎ
             * মজুদের পরে। ⛔ ঐ যুক্তিটা **কাগজের ক্রম** ধরে সাজানো,
             * মানুষের দিনের ক্রম ধরে নয়।
             *
             * ⭐ গুদামের লোকের দিনটা শুরু হয় বসানো দিয়ে: গাড়ি এসেছে,
             * কার্টন নামাতে হবে। মজুদের পাতাটা তিনি খোলেন **তার পরে**,
             * আর প্রায়ই খোলেনই না। ⓘ যেটা রোজ সকালে লাগে সেটা উপরে —
             * তালিকার ক্রম অভ্যাসের ক্রম।
             *
             * ⚠️ আর একটা কারণ, যেটা এই রিপো নিজেই তৈরি করেছে: বসানোর
             * আগে মাল **বিক্রয়যোগ্যই নয়**। তাই মজুদের সংখ্যাটা দেখতে
             * যাওয়ার আগেই বসানোর কাজটা সারা থাকা দরকার, নাহলে সংখ্যাটা
             * কম দেখায় আর লোকে ভাবেন মাল আসেনি।
             */
            ['label' => 'inventory::menu.placement', 'icon' => 'grid', 'route' => 'inventory.stock.placement',
                'permission' => 'inventory.stock.place', 'needs_setting' => 'inventory.full_process',

                /*
                 * ⭐ কয়টা কাগজের মাল বসানোর অপেক্ষায় — সারিতেই লেখা।
                 *
                 * ⓘ মালিকের সিদ্ধান্ত, ৫ সেপ্টেম্বর ২০২৬: ক্রয়ের পর্দার
                 * স্থায়ী নোটিশটা তুলে দিয়ে বদলে এই সংখ্যাটা। **শূন্য
                 * হলে ব্যাজ নেই**, তাই যেদিন কিছু পড়ে নেই সেদিন পর্দায়
                 * কোনো শব্দও নেই।
                 */
                'count' => GoodsWaitingToBePlaced::class],
            ['label' => 'inventory::menu.stock', 'icon' => 'columns', 'route' => 'inventory.stock.index', 'permission' => 'inventory.stock.view'],
            // ⓘ Managio-তে নাম "মজুদ সমন্বয়" — গণনা আলাদা সারিতে (মালিক, ২০ ডিসেম্বর ২০২৬)
            ['label' => config('abos.edition') === 'managio' ? 'inventory::menu.adjust_shop' : 'inventory::menu.adjust', 'icon' => 'edit', 'route' => 'inventory.stock.adjust', 'permission' => 'inventory.stock.adjust'],

            /*
             * সমন্বয়ের পাশে, কিন্তু আলাদা সারি।
             *
             * দুইটার প্রশ্ন আলাদা: সমন্বয় মানে "খাতা আর তাক মেলেনি",
             * ইস্যু মানে "জেনেশুনে দিয়ে দিলাম"। এক সারিতে রাখলে
             * আপ্যায়নের বিস্কুট মজুদ ঘাটতির রিপোর্টে গিয়ে বসত।
             */
            ['label' => 'inventory::menu.issue', 'icon' => 'outbox', 'route' => 'inventory.stock.issue', 'permission' => 'inventory.stock.adjust', 'needs_setting' => 'inventory.full_process'],
            ['label' => 'inventory::menu.opening', 'icon' => 'plus', 'route' => 'inventory.stock.opening', 'permission' => 'inventory.stock.opening'],

            /*
             * লট বসানো — খোলা মজুদের পরে, আর সেটা ইচ্ছাকৃত।
             *
             * ⓘ দুইটাই শুরুর দিকের কাজ, কিন্তু প্রশ্ন আলাদা: খোলা মজুদ
             * বলে *"তাকে কত ছিল"*, আর এটা বলে *"সেগুলো কোন লটের"*।
             */
            ['label' => 'inventory::menu.lot_assign', 'icon' => 'attachment', 'route' => 'inventory.stock.lot', 'permission' => 'inventory.stock.lot', 'needs_setting' => 'inventory.full_process'],
            // ⓘ এক শাখার দোকানে স্থানান্তরের জায়গা নেই — কেবল মেনু থেকে সরে ([[StockProcess::fullOrManyBranches()]])
            ['label' => 'inventory::menu.transfers', 'icon' => 'swap', 'route' => 'inventory.transfer.index', 'permission' => 'inventory.transfer.view',
                'shown_when' => [StockProcess::class, 'fullOrManyBranches']],

            /*
             * ⭐ মাল গোনা — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ লেনদেনের ভাগেই, রিপোর্টে নয়: গোনা পড়ার জিনিস নয়,
             * ⚠️ ওটা করার জিনিস, আর শেষে খাতা বদলে দেয়।
             */
            ['label' => 'inventory::menu.counts', 'icon' => 'check-circle', 'route' => 'inventory.count.index',
                'permission' => 'inventory.count.view',
                // ⓘ Managio-তে এই পাতা রিটেইল ম্যানেজমেন্টের মেনুতে (দোকানের ঘর) — দুই জায়গায় দুই নামে একই পাতা নয় (গভীর অডিট, ২১ ডিসেম্বর ২০২৬)
                'shown_when' => [Edition::class, 'isNot', ['managio']]],

            /*
             * ⭐ গুণমান পরিদর্শন — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ গোনার পাশে: দুইটাই *"মাল দেখে সিদ্ধান্ত"*, আর
             * দুইটাতেই দেখা আর মেনে নেওয়া আলাদা হাতে।
             */
            ['label' => 'inventory::menu.quality', 'icon' => 'eye', 'route' => 'inventory.qc.index',
                'permission' => 'inventory.qc.view', 'needs_setting' => 'inventory.full_process'],

            /*
             * ⭐ সিরিয়াল নম্বর — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ আইকন `search`, কারণ এই পর্দায় মানুষ আসেন **খুঁজতে**:
             * হাতে একটা নষ্ট টিভি, আর প্রশ্ন *"এটার ওয়ারেন্টি আছে?"*
             */
            ['label' => 'inventory::menu.serials', 'icon' => 'search', 'route' => 'inventory.serial.index',
                'permission' => 'inventory.serial.view',
                // ⓘ Managio-তে রিটেইলের ভাগে থাকলে এখানে নয় (যন্ত্রের পর্দা বন্ধ হলে রিটেইল থেকে সরে, তখন এখানে) — গভীর অডিট, ২১ ডিসেম্বর ২০২৬
                'shown_when' => [SerialRow::class, 'shown']],

            /*
             * রান্না — লেনদেনে, রেসিপির পাশে নয়।
             *
             * রেসিপি একটা নিয়ম, বছরে দুইবার বদলায়। রান্না একটা ঘটনা,
             * রোজ সকালে ঘটে। এক মেনুতে রাখলে রোজকার কাজটা মাস্টার
             * ডাটার সাথে মিশে যেত।
             */
        ],
        'reports' => [
            ['center_only' => true, 'report_group' => 'movement', 'label' => 'inventory::menu.stock_ledger', 'icon' => 'list', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'stock-ledger'], 'permission' => 'inventory.report'],
            // ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): ১৩টা রিপোর্ট রিপোর্ট সেন্টারে (`center_only`); রোজের চারটা (সারাংশ, কী কিনতে হবে, মেয়াদ, লট ধরে মজুদ) মেনুতে
            ['label' => 'inventory::menu.all_reports', 'icon' => 'reports', 'route' => 'reports.center', 'route_params' => ['module' => 'inventory'], 'permission' => 'inventory.report'],
            ['report_group' => 'stock', 'label' => 'inventory::menu.stock_summary', 'icon' => 'scale', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'stock-summary'], 'permission' => 'inventory.report'],
            ['center_only' => true, 'report_group' => 'stock', 'label' => 'inventory::menu.stock_value', 'icon' => 'scale', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'stock-value'], 'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],

            // ⭐ মজুদের অবস্থা ও চলাচল — রিপোর্ট সেন্টার ধাপ ৩ ([[InventoryAnalysisReports]])
            ['center_only' => true, 'report_group' => 'stock', 'label' => 'inventory::stockview.position', 'icon' => 'scale', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'stock-position'], 'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],
            ['center_only' => true, 'report_group' => 'movement', 'label' => 'inventory::stockview.movement', 'icon' => 'list', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'movement-summary'], 'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],
            // ⭐ মাসওয়ারি মাল আসা-যাওয়া — মালিক, ১ অক্টোবর ২০২৬: "ekhoni lagbe"
            ['center_only' => true, 'report_group' => 'movement', 'label' => 'inventory::stockview.monthly', 'icon' => 'list', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'monthly-movement'], 'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],

            // ⭐ গণনা বনাম খাতা — রিপোর্ট সেন্টার ধাপ ৬ ([[InventoryControlReports]])
            ['center_only' => true, 'report_group' => 'control', 'label' => 'inventory::control.count_vs_book', 'icon' => 'scale', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'count-vs-book'], 'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],

            // ⭐ মজুদের সতর্কতা — রিপোর্ট সেন্টার ধাপ ৪ ([[InventoryControlReports]])
            ['center_only' => true, 'report_group' => 'control', 'label' => 'inventory::control.stock_alerts', 'icon' => 'alert-triangle', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'stock-alerts'], 'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],

            // ⭐ ধীর ও অচল মাল — রিপোর্ট সেন্টার ধাপ ৪ ([[InventoryControlReports]])
            ['center_only' => true, 'report_group' => 'control', 'label' => 'inventory::control.slow_dead', 'icon' => 'clock', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'slow-dead'], 'permission' => 'inventory.report'],

            // ⭐ লটের গতিপথ — রিপোর্ট সেন্টার ধাপ ৪ ([[InventoryControlReports]])
            ['center_only' => true, 'report_group' => 'control', 'label' => 'inventory::control.lot_trace', 'icon' => 'list', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'lot-trace'], 'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],

            /* ⭐ গুদামভিত্তিক মজুদ ও সমন্বয়ের ইতিহাস — ২১ সেপ্টেম্বর ২০২৬ */
            ['center_only' => true, 'report_group' => 'stock', 'label' => 'inventory::menu.stock_by_warehouse', 'icon' => 'building', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'stock-by-warehouse'], 'permission' => 'inventory.report',
                'shown_when' => [StockProcess::class, 'fullOrManyBranches']],
            ['center_only' => true, 'report_group' => 'movement', 'label' => 'inventory::menu.adjustments', 'icon' => 'clock', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'adjustments'], 'permission' => 'inventory.report'],
            /*
             * ⭐ সংরক্ষিত মাল — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ আটকানো মালের ঠিক পাশে, কারণ দুইটাই একই প্রশ্নের দুই
             * উত্তর: *"মাল আছে, তবু বেচা যাচ্ছে না কেন"*।
             */
            /*
             * ⭐ কী কিনতে হবে — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ রিপোর্টের ভাগে, কারণ এটা পড়ার জিনিস: তালিকাটা দেখে
             * মানুষ ক্রয়ের পর্দায় যান। ⚠️ এখান থেকে সরাসরি অর্ডার
             * বানানো হয় না — সেটা ক্রয়ের সিদ্ধান্ত, মজুদের নয়
             * (মালিকের সীমানার টেবিল)।
             */
            ['report_group' => 'control', 'label' => 'inventory::menu.replenishment', 'icon' => 'purchase', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'replenishment'], 'permission' => 'inventory.report'],

            ['center_only' => true, 'report_group' => 'stock', 'label' => 'inventory::menu.reserved_report', 'icon' => 'lock', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'reserved'], 'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],

            ['center_only' => true, 'report_group' => 'stock', 'label' => 'inventory::menu.hold_report', 'icon' => 'lock', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'hold'], 'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],

            // মরা · ধীর · দ্রুত চলা মাল — ড্যাশবোর্ডের সংখ্যার ড্রিল-ডাউন
            ['report_group' => 'movement', 'label' => 'inventory::menu.stock_movement', 'icon' => 'share', 'route' => 'inventory.stock.movement',
                'permission' => 'inventory.report', 'needs_setting' => 'inventory.full_process'],

            // স্টকের বয়স — কোন বাকেটে কত টাকা আটকে
            ['report_group' => 'control', 'label' => 'inventory::menu.stock_age', 'icon' => 'clock', 'route' => 'inventory.stock.age',
                'permission' => 'inventory.report'],

            /*
             * খাদ্য-খরচ — রেসিপির সুইচের পেছনে নয়, সবসময়ই।
             *
             * যে ব্যবসায় রেসিপি নেই তার তালিকা খালি আসবে, আর সেটাই
             * ঠিক উত্তর: "রান্না করা খাবার বিক্রি হয়নি"। মেয়াদের
             * রিপোর্টের মতো সুইচ লাগে না, কারণ রেসিপি বানানো নিজেই
             * একটা সিদ্ধান্ত — কেউ না বানালে সারিটা এমনিতেই নীরব।
             */

            /*
             * মেয়াদ ঘনিয়ে আসা লট — সুইচের পেছনে।
             *
             * যে ব্যবসায় ব্যাচ ধরা হয় না, তার কাছে এই সারিটা চিরকাল
             * খালি একটা পাতা খুলত, আর মেনুতে জায়গা নিত। ব্যাচের সুইচ
             * চালু থাকলেই কেবল দেখা যায় (নিয়ম ৭)।
             */
            ['report_group' => 'control', 'label' => 'inventory::menu.expiring', 'icon' => 'alert-triangle', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'expiring'], 'permission' => 'inventory.report',
                'setting' => 'inventory.batch_enabled'],

            /*
             * ⭐ ব্যাচভিত্তিক মজুদ — ১৮ সেপ্টেম্বর ২০২৬।
             *
             * ⛔ সারিটা না বসালে রিপোর্টটা থাকত আর কেউ কোনোদিন
             * খুঁজে পেত না — এই প্রকল্পের সবচেয়ে চেনা ফাঁদ।
             *
             * ⓘ মেয়াদের সারিটার মতোই ব্যাচের সুইচের পিছনে: যে ব্যবসায়
             * লট ধরা হয় না, তার কাছে এটা একটা খালি পাতা হত (নিয়ম ৭)।
             */
            ['report_group' => 'stock', 'label' => 'inventory::menu.stock_by_batch', 'icon' => 'grid', 'route' => 'inventory.report.show',
                'route_params' => ['slug' => 'stock-by-batch'], 'permission' => 'inventory.report',
                'setting' => 'inventory.batch_enabled'],

            // রিকলের পর্দাটা বিক্রয়ের মেনুতে — উত্তরটা গ্রাহকের তালিকা
        ],
    ],

    'permissions' => [
        'inventory.product.view',
        'inventory.product.create',
        'inventory.product.update',
        'inventory.product.delete',
        'inventory.warehouse.view',
        'inventory.warehouse.create',
        'inventory.warehouse.update',
        'inventory.warehouse.delete',
        'inventory.stock.view',
        'inventory.stock.adjust',
        'inventory.stock.hold',

        /*
         * মাল বুঝে নেওয়ার চাবি — দেখা বা সমন্বয়ের থেকে আলাদা।
         *
         * ── কেন নিজের চাবি ─────────────────────────────────────────
         * বসানো মানে **দায়িত্ব নেওয়া**: এরপর থেকে মালটা বিক্রয়যোগ্য,
         * আর গুদামের হিসাবে ঢুকে গেল। যিনি মজুদ দেখেন তাঁর সেটা করার
         * দরকার নেই, আর যিনি সমন্বয় করেন তিনিও আলাদা কাজ করেন —
         * সমন্বয় মানে "খাতা আর তাক মেলেনি", বসানো মানে "গাড়ির মাল
         * আমি বুঝে নিলাম"।
         *
         * ⚠️ `stock.view`-এর সাথে জুড়লে যে কেউ মজুদ দেখতে পারেন তিনিই
         * মাল বসিয়ে দিতে পারতেন, আর তখন "কে বুঝে নিল" প্রশ্নের কোনো
         * উত্তর থাকত না।
         */
        'inventory.stock.place',

        /*
         * ক্রয়মূল্য দেখার চাবি — পণ্য দেখার থেকে আলাদা।
         *
         * ── কেন আলাদা ──────────────────────────────────────────────
         * বিক্রয়কর্মীকে পণ্যের পাতা দেখতেই হবে, নাহলে তিনি বেচবেন কী
         * করে। কিন্তু **ক্রয়মূল্য তাঁর নয়** — ওটা জানা থাকলে
         * দরকষাকষিতে সেটাই ব্যবহার হয়, আর কোম্পানির মার্জিন বাইরে
         * চলে যায়।
         *
         * পণ্যের চাবির সাথে জুড়লে দুইটা খারাপ পথের একটা বেছে নিতে হত:
         * হয় তাঁর পণ্যের পাতা বন্ধ, নয় ক্রয়মূল্য ফাঁস।
         *
         * বিক্রয়ের `sales.cost.view` আলাদা রাখা হয়েছে ইচ্ছে করে: বিলের
         * গায়ে বিক্রীত পণ্যের ব্যয় দেখা আর মাস্টারে প্রতিটা পণ্যের
         * ক্রয়মূল্য দেখা — এক সিদ্ধান্ত নয়।
         */
        'inventory.cost.view',

        /*
         * রেসিপির নিজের চাবি — পণ্যের সাথে নয়।
         *
         * ── কেন আলাদা ──────────────────────────────────────────────
         * পণ্য দেখার অনুমতি অনেকের থাকে; রেসিপি **বদলানোর** অনুমতি
         * অল্প কয়েকজনের থাকা উচিত। একটা লাইনে "৫ কেজি চাল" বদলে
         * "৩ কেজি" করে দিলে প্রতিটা বিক্রিতে দুই কেজি চাল খাতায় থেকে
         * যাবে যা বাস্তবে নেই — আর ভুলটা নীরব।
         *
         * পণ্যের চাবির সাথে জুড়ে দিলে যে কেউ পণ্য সম্পাদনা করতে পারেন
         * তিনি রেসিপিও বদলাতে পারতেন, আর ওই দুইটা এক দায়িত্ব নয়।
         */

        /*
         * রান্নার চাবি তিনটা, আর নিশ্চিত করাটা আলাদা।
         *
         * খসড়া লেখা নিরীহ — কিছুই নড়ে না। নিশ্চিত করা মানে গুদাম থেকে
         * মাল বেরিয়ে যাওয়া, আর সেটা মজুদ সমন্বয়ের সমান ক্ষমতা।
         *
         * এক চাবিতে রাখলে যিনি রোজ হাঁড়ির হিসাব লেখেন তিনিই স্টক
         * নামাতে পারতেন, আর ভুল সংখ্যা সাথে সাথেই খাতায় বসত।
         */

        /*
         * লটের ছাপা দাম বদলানো — বিক্রয়ের অনুমতির সাথে নয়।
         *
         * MRP বাড়ে-কমে, তাই ঘরটা তালাবদ্ধ রাখা যায় না (মালিকের কথা,
         * ২০২৬-০৮-১৩)। কিন্তু ওই ঘরটা যিনি বদলাতে পারেন তিনি কার্যত
         * আইনি সিলিংটাই বদলাতে পারেন — আর কাউন্টারের লোকের হাতে সেটা
         * থাকা মানে "দাম বেশি চাইলে MRP বাড়িয়ে নাও" পথটা খোলা রাখা।
         */
        'inventory.batch.reprice',

        /*
         * খোলা মজুদের নিজের চাবি, সমন্বয়ের চাবি নয়।
         *
         * এই একটা পর্দাই সরাসরি অবশিষ্ট মুনাফায় টাকা বসাতে পারে, কোনো
         * কাগজ বা অনুমোদন ছাড়াই — কারণ শুরুর দিনের মালের আগে কোনো কাগজ
         * থাকেই না। তাই যিনি রোজ গুদাম গোনেন তাঁর হাতে এটা থাকা উচিত নয়;
         * এটা মালিক বা হিসাবরক্ষকের একবারের কাজ।
         */
        'inventory.stock.opening',

        /*
         * লট বসানোর নিজের চাবি — ২৩ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ এই কাজে পরিমাণ বা দাম এক চুলও বদলায় না, তাই এটা
         * সমন্বয়ের চাবির নিচে নয়। ⚠️ কিন্তু যা বদলায় সেটা রিকলের
         * খাতা: কোন কার্টন কোন লটের। ⛔ ভুল বসলে সেটা কোথাও
         * লাল হয় না — ধরা পড়ে রিকলের দিন, যেদিন ভুল ক্রেতাকে
         * ফোন যায়। ⓘ তাই যিনি মাল গুনে বুঝে নেন, চাবিটা তাঁরই।
         */
        'inventory.stock.lot',

        /*
         * স্থানান্তরের চাবি চারটা, আর পাঠানো ও বুঝে নেওয়া আলাদা।
         *
         * পাঠান এক গুদামের লোক, বুঝে নেন অন্য গুদামের। একজনেই দুইটা
         * করতে পারলে "পাঠিয়েছি, পৌঁছেছে" লিখে দিয়ে মাল পথেই সরিয়ে
         * ফেলা যেত, আর কাগজে সবই মিলত।
         */
        'inventory.transfer.view',
        'inventory.transfer.create',
        'inventory.transfer.receive',
        'inventory.transfer.cancel',

        /*
         * ⭐ গণনার তিনটা চাবি — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ পর্দাটা ছিল না, অথচ ইঞ্জিনটা ছিল ─────────────────────
         * [[StockCountService]]-এ `record()` ও `approve()` দুইটাই লেখা
         * আছে, সই-সহ। ⚠️ কিন্তু কোনো রুট ওটাকে ডাকত না — গোনার
         * একমাত্র পথ ছিল সমন্বয়ের পর্দার ভিতরে **এক সারি**, অর্থাৎ
         * একবারে একটা পণ্য। ⛔ গুদাম গোনা মানে একশো পণ্য, আর একশো বার
         * সমন্বয়ের পাতা খোলা কেউ করে না — তাই গোনা হতই না।
         *
         * ── ⚠️ কেন গোনা আর মেনে নেওয়া দুই চাবি ──────────────────────
         * গোনা একটা **পর্যবেক্ষণ** — খাতা এক চুলও নড়ে না, তাই ওটা
         * গুদামের লোকের কাজ। ⛔ মেনে নেওয়া একটা **সিদ্ধান্ত**: ওই
         * মুহূর্তে মাল খাতা থেকে উবে যায় বা বিনা টাকায় জন্ম নেয়।
         *
         * ⓘ একই চাবিতে রাখলে যিনি গোনেন তিনিই নিজের গোনাটা মেনে
         * নিতে পারতেন, আর তখন গোনার কোনো মানেই থাকত না — এটা ঠিক
         * সেই কারণেই আলাদা, যে কারণে স্থানান্তরে পাঠানো আর বুঝে
         * নেওয়া আলাদা।
         */
        'inventory.count.view',
        'inventory.count.create',
        'inventory.count.approve',

        /*
         * ⭐ পরিদর্শনের চাবি — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ── ⚠️ কেন রায়ের চাবিটা আলাদা ───────────────────────────
         * ⓘ কাগজ খোলা মানে *"এই মালটা দেখা দরকার"* — গুদামের
         * যে কেউ বলতে পারেন। ⛔ রায় মানে *"এই মাল নেওয়া হবে
         * না"*, আর ওটা সরবরাহকারীর সাথে তর্কে যায়, টাকার
         * হিসাবে যায়, আর মালটাকে বিক্রির বাইরে পাঠায়।
         *
         * ⚠️ মালিকের সিদ্ধান্ত (২৪ সেপ্টেম্বর): পরিদর্শক একটা
         * **আলাদা ভূমিকা**, আর পরীক্ষাটা পণ্য ধরে ধরে চালু —
         * সব পণ্যে নয়।
         */
        'inventory.qc.view',
        'inventory.qc.create',
        'inventory.qc.decide',

        /*
         * ⭐ সিরিয়াল নম্বরের দুইটা চাবি — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ দেখা আর বসানো আলাদা: ⚠️ ওয়ারেন্টির দাবি নিয়ে আসা
         * মানুষটার পিসটা কাউন্টারের যে কেউ খুঁজে দেখতে পারেন,
         * ⛔ কিন্তু নম্বর **বসানো** মানে খাতায় একটা পিস জন্ম
         * দেওয়া, আর ঐ নম্বরই পরে ওয়ারেন্টির প্রমাণ।
         */
        'inventory.serial.view',
        'inventory.serial.manage',

        'inventory.report',
    ],

    /*
     * নতুন ইনস্টলে মজুদের অনুমতি কোন রোলের (§৫)। শুরুর সারি, তালা নয়।
     *
     * Warehouse: গুদামের পূর্ণ কাজ — মজুদ, ট্রান্সফার, পণ্য চেনা।
     * Field Sales: কেবল পণ্যের তালিকা (অর্ডার নিতে) — ⛔ মজুদ কখনো নয় (মালিকের নিয়ম)।
     * Manager: মজুদ ও রিপোর্ট দেখা।
     */
    'role_templates' => [
        // ⭐ ডিজিটাল কমার্সের ভূমিকা — এই মডিউলের নিজের চাবি; ভূমিকার পর্দায় "কমার্স"-এর নিচে, পাশে এই মডিউলের নাম (১৬ ডিসেম্বর ২০২৬)
        'Commerce Manager' => ['inventory.product.view', 'inventory.product.create', 'inventory.product.update', 'inventory.stock.view'],
        'Commerce Staff' => ['inventory.product.view', 'inventory.stock.view'],
        'Accountant' => [
            // ⭐ মালিকের ভূমিকা-ভাগ, ২৭ সেপ্টেম্বর ২০২৬ (*"baki sob tumar poramorso motei koro"*)
            'inventory.cost.view',
        ],
        /*
         * কাউন্টার — প্রতিটা কোম্পানিতে ডিফল্টে। মালিক, ২৭ সেপ্টেম্বর ২০২৬: *"bosiye daw"*।
         * ⓘ কাউন্টারের কর্মী সব ডিলার দেখেন (মালিক, ২৬ সেপ্টেম্বর) — নাহলে বিল করবেন কীভাবে।
         */
        'Counter' => [
            'inventory.product.view',
            'inventory.stock.view',
        ],
        /*
         * ASM — বিক্রয়কর্মীর উপরের স্তর, প্রতিটা কোম্পানিতে ডিফল্টে (মালিক, ২৭ সেপ্টেম্বর ২০২৬)।
         * ⚠️ SR→ASM→RSM→DSM-এর বাঁধন এখনো কোডে নেই; আপাতত কেবল চাবির তালিকা।
         */
        'ASM' => [
            'inventory.product.view',
        ],
        /*
         * RSM — ASM-এর উপরের স্তর, প্রতিটা কোম্পানিতে ডিফল্টে (মালিক, ২৭ সেপ্টেম্বর ২০২৬)।
         * ⚠️ স্তরের বাঁধন এখনো কোডে নেই; আপাতত কেবল চাবির তালিকা।
         */
        'RSM' => [
            'inventory.product.view',
        ],
        /*
         * DSM — বিক্রয়ের সবচেয়ে উপরের স্তর, প্রতিটা কোম্পানিতে ডিফল্টে (মালিক, ২৭ সেপ্টেম্বর ২০২৬)।
         * ⚠️ স্তরের বাঁধন এখনো কোডে নেই; আপাতত কেবল চাবির তালিকা।
         */
        'DSM' => [
            'inventory.product.view',
            // ⭐ মজুদ দেখা আর মজুদের রিপোর্ট — মালিক, ১২ নভেম্বর ২০২৬ (আবদুল্লাহ আল কবির, ADI); কেনা দাম নয় (cost.view ছাড়া ঢাকা)
            'inventory.stock.view', 'inventory.report',
        ],
        'Warehouse' => [
            'inventory.stock.view', 'inventory.stock.adjust', 'inventory.stock.hold',

            /*
             * মাল বুঝে নেওয়া গুদামের লোকের কাজ — আর কারও নয়।
             *
             * ⚠️ এটা এখানে না থাকলে চাবিটা কেবল মালিকের কাছেই থাকত
             * (`Permission::all()`), আর গুদামের লোক রোজ সকালে মালিককে
             * ডেকে আনতেন। ⓘ তখন নিয়মটা এক সপ্তাহে "অসুবিধা" হয়ে যেত,
             * আর কেউ ওটা বন্ধ করার পথ খুঁজত।
             *
             * ⛔ Manager-এ দেওয়া হয়নি, ইচ্ছাকৃতভাবে: বসানো মানে
             * **দায়িত্ব নেওয়া**, আর দায়িত্বটা যিনি মাল গুনে বুঝে নেন
             * তাঁরই — দূর থেকে অনুমোদন করা কেউ নন।
             */
            'inventory.stock.place',

            /* ⓘ কোন কার্টন কোন লটের, সেটা গুদামের লোকই জানেন */
            'inventory.stock.lot',

            /*
             * ⛔ খোলা মজুদ (`inventory.stock.opening`) নয় — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬, মজুদ M12a
             * ([[TheWarehouseTemplateNoLongerOpensTheBooksTest]])। ⓘ খোলা মজুদ খাতায় টাকা বসায় (মজুদ খাতে ডেবিট, খোলা হিসাবে
             * ক্রেডিট) — শুরুর হিসাবের সিদ্ধান্ত মালিক বা হিসাবের, গুদামের লোকের নয়। ⓘ ছাঁচ চলমান ভূমিকা বড় বা ছোট করে না
             * ([[role-templates-never-widen-an-existing-role]]) — আজ যাঁর আছে তাঁর থেকে যায়, কেবল নতুন কোম্পানির ছাঁচে আর নেই।
             */
            'inventory.transfer.view', 'inventory.transfer.create', 'inventory.transfer.receive',

            /*
             * ⓘ গুদামের লোক গোনেন, কিন্তু মেনে নেন না
             * (`count.approve` এখানে নেই, ইচ্ছাকৃতভাবে)।
             */
            'inventory.count.view', 'inventory.count.create',

            /*
             * ⓘ গুদামের লোক কাগজ খুলতে পারেন, রায় দিতে পারেন না
             * (`qc.decide` এখানে নেই, ইচ্ছাকৃতভাবে)।
             */
            'inventory.qc.view', 'inventory.qc.create',

            /* ⓘ গুদামের লোক পিস খোঁজেন ও বসান — দুইটাই তাঁর কাজ */
            'inventory.serial.view', 'inventory.serial.manage',
            'inventory.product.view',
        ],
        'Field Sales' => ['inventory.product.view'],
        'Manager' => [
            'inventory.stock.view',
            'inventory.report',
            'inventory.product.view',
            // ⭐ মালিকের ভূমিকা-ভাগ, ২৭ সেপ্টেম্বর ২০২৬ (*"baki sob tumar poramorso motei koro"*)
            'inventory.product.create',
            'inventory.product.update',
            'inventory.cost.view',
        ],
    ],

    'doc_types' => [
        'PRD' => 'inventory::doc.product_code',
        'ADJ' => 'inventory::doc.adjustment',
        'STF' => 'inventory::doc.transfer',

        /* মাল গোনা — SC-2026-2027-0001 */
        'SC' => 'inventory::doc.stock_count',

        /*
         * ⭐ গুণমান পরিদর্শন — QC-2026-2027-0001, ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ নিজের সিরিজ, কারণ সরবরাহকারীর সাথে তর্কের দিন কাগজটা
         * **নাম ধরে** খুঁজতে হয়। ⚠️ সিরিজ ছাড়া কাগজটার কোনো নাম
         * থাকত না, আর নাম ছাড়া কাগজ প্রমাণ হিসেবে চলে না।
         */
        'QC' => 'inventory::doc.quality_inspection',

        /* রান্না — হাঁড়ির উৎপাদন। */

        /*
         * গুদামের কোডও সিরিজ থেকে — মালিকের নির্দেশ (২০২৬-০৮-০৭):
         * "সব জায়গায় কোড অটো বসবে"।
         *
         * হাতে লেখা কোডে দুইটা সমস্যা ছিল, দুইটাই মানুষের নয়, ব্যবস্থার:
         * একই কোড দুইবার বসানোর চেষ্টা (তখন একটা ভুল বার্তা, আর ফর্মটা
         * আবার ভরতে হত), আর প্রতিটা নতুন রেকর্ডে "কী কোড দেব" ভাবার
         * সময়টুকু। দুইটাই কাজের কোনো অংশ নয়।
         */
        'WHS' => 'inventory::doc.warehouse_code',

        /*
         * ⭐ লটের প্রস্তাব — 051026/01-LOT, মালিকের আদেশ, ৫ অক্টোবর ২০২৬: *"লটে নিজে থেকে প্রস্তাব দেবে, DDMMYY/XX-LOT"*।
         * ⓘ রোজ ০১ থেকে, কাগজের তারিখে; ছক নম্বর-ক্রমের পাতা থেকে বদলানো যায় ([[NumberSeriesProvisioner]], [[PurchaseLots]])।
         */
        'LOT' => 'inventory::doc.lot',

        /* ⭐ ওয়ারেন্টি-দাবি — RMA-…, নিজের সিরিজ: গ্রাহক ও সার্ভিস সেন্টার কাগজটা নাম ধরে খোঁজেন (১২ ডিসেম্বর ২০২৬; [[RmaService]]) */
        'RMA' => 'inventory::doc.rma',
    ],

    'drill_sources' => [
        'product' => Product::class,
        'warehouse' => Warehouse::class,
        'stock_transfer' => StockTransfer::class,
    ],

    /*
     * একই নামে দুইবার পণ্য ঢুকতে না দেওয়া — যন্ত্র [[DuplicationEngine]],
     * ঘোষণা এখানে। নাম দুই ভাষাতেই মেলানো হয় (বাংলা-first এন্ট্রি সাধারণ);
     * পণ্যে ফোন নেই, তাই কেবল নাম — মিললে সতর্ক করে থামে, allow_duplicate
     * দিলে এগোয়। এই দরজাটাই এতদিন ছিল না, তাই লাইভে জোড়া পণ্য বসেছিল।
     */
    'duplicates' => [
        ['model' => Product::class, 'name' => ['name_en', 'name_bn']],
        // ⓘ পুরনো পিসের গ্রেড — দুইটা "A" গ্রেড থাকলে কাউন্টারে কোনটা কোনটা বোঝা যেত না
        ['model' => UsedGrade::class, 'name' => ['name_en', 'name_bn']],
    ],

    /*
     * যে মডেলগুলো অডিটে যায় না — আর কেন।
     *
     * ── কেন তালিকাটা এখানে, কোরে নয় ────────────────────────────────
     * আগে এই তিনটা কোরের AuditEngine::NOT_AUDITED-এ লেখা ছিল, অর্থাৎ
     * কোর জানত মজুদ নামে একটা মডিউল আছে আর তার তিনটা মডেল কী কী।
     * সবাই কোরের উপর দাঁড়ায়; কোর কারও নাম জানলে তাকে ছাড়া কোর চলে না।
     *
     * পাহারাটা যায়নি: AuditCoverageTest দুইটা তালিকা মিলিয়ে দেখে, তাই
     * নতুন মডেল লিখে অডিট বসাতে ভুলে গেলে আগের মতোই টেস্ট ভাঙবে।
     *
     * তিনটাই append-only খাতা — সারি বদলায় না, আর প্রতিটা সারি কোনো
     * না কোনো অডিটেড ডকুমেন্ট থেকে এসেছে। অডিট বসালে একটা বিক্রয়ে
     * দুই-তিনটা বাড়তি সারি জমত, নতুন কোনো তথ্য ছাড়াই।
     */
    'audit_exempt' => [
        StockMovement::class => 'append-only stock ledger, traceable to its audited document',
        CostLayer::class => 'append-only cost ledger, traceable to the document that brought the goods in',
        CostLayerUse::class => 'each row is itself the record of one draw, from an audited document',
    ],

    // পণ্যে নিজস্ব ঘর — তাকের কোড, সরবরাহকারীর নিজস্ব নম্বর, আর যা
    // কোম্পানির দরকার। গুদাম বা স্থানান্তরে নয়: ওগুলোয় মানুষ নিজের
    // তথ্য লেখে না।
    'custom_fields' => ['product'],

    'imports' => [
        'product' => ProductImporter::class,

        /*
         * খোলা মজুদ — পণ্যের ইমপোর্টের পরে, আলাদা ফাইল।
         *
         * পণ্যের তালিকা অফিসে বসে তৈরি হয়, আর গোনা মজুদ গুদামে দাঁড়িয়ে।
         * একই ফাইলে চাইলে কোনোটাই শেষ হত না — আর পণ্য না বসিয়ে মজুদ
         * বসানোও যায় না, তাই ক্রমটাও এখানেই বলা।
         */
        'opening_stock' => OpeningStockImporter::class,

        // ⭐ আগে থেকে থাকা পণ্যের দাম একসাথে — নমুনায় এখনকার দাম ভরা (MRG, ২১ ডিসেম্বর ২০২৬; [[PriceUpdateImporter]])
        'price_update' => PriceUpdateImporter::class,
    ],

    /*
     * অনুমোদন লাগতে পারে এমন কাজ।
     *
     * ⓘ `transfer` — গুদাম বদল, মুহূর্তটা "রওনা" (`dispatch`), কারণ ওখানেই
     * মাল সত্যিই নড়ে।
     *
     * ⭐ `count` — **গণনা আর সমন্বয়, দুইটাই** (অডিট §১১, ২৭ সেপ্টেম্বর ২০২৬)।
     * ⓘ ১৮ সেপ্টেম্বর থেকে সমন্বয়ের পর্দা প্রতিটা সমন্বয়কে এক-সারির
     * গণনা বানায় ([[StockController::storeAdjustment()]]), আর মেনে নেওয়ার
     * মুহূর্তে [[StockCountService::approve()]] এই চাবিতেই সই চায়।
     *
     * ⛔ এখানে আগে লেখা ছিল *"মজুদ সমন্বয় এখানে নেই, আর সেটা ইচ্ছাকৃত"* —
     * ১৮ সেপ্টেম্বরের পর থেকে কথাটা মিথ্যা, আর অডিট ঠিক সেটাই পড়েছে।
     * ⚠️ তালিকায় নামটাও বলত কেবল "গণনার পার্থক্য", তাই ছক সাজানোর সময়
     * কেউ বুঝতেন না যে এই একটা ছকই প্রতিটা সমন্বয় আটকায়।
     *
     * ── ⚠️ কেন আলাদা `adjustment` চাবি নয় ──────────────────────────────
     * কাগজটা একই — [[StockCount]]। ⛔ দুই চাবি হলে সমন্বয়ের পর্দায় আটকে
     * থাকা খসড়াটা গণনার পর্দা থেকে `count` চাবিতে মেনে নেওয়া যেত — আর
     * সেখানে ছক না থাকলে **সই ছাড়াই**। ⭐ এক কাগজ, এক চাবি, পাশের দরজা নেই।
     *
     * ⭐ `issue` — বিনা বিক্রয়ে মাল বের করা (আপ্যায়ন, উপহার, মালিকের ব্যবহার), Inventory অডিট গ৫, ৪ অক্টোবর ২০২৬।
     * ⛔ আগে সই ছাড়াই খাতায় টাকা বসাত। ⓘ এখন একটা অপেক্ষমাণ কাগজ ([[StockCountService::issue()]]), কারণ কাগজেই
     * লেখা, শেষ সইয়ে নিজেই শেষ হয় ([[FinishTheIssueOnTheLastSignature]])। ⚠️ আলাদা চাবি, কারণ কাগজের ধরন আলাদা:
     * [[StockCountService::approve()]] বের করার কাগজ মানে না, তাই `count` ছক দিয়ে এর পাশের দরজা খোলে না।
     *
     * ⚠️ এখনো সই ছাড়া যায়: মান-পরীক্ষায় বাতিল মালের বিনাশ — সরাসরি [[StockAdjustmentService::issue()]] ডাকে,
     * রায়ের চাবিতে ([[QualityInspectionService::dispose()]])।
     */
    'approvals' => [
        'transfer' => 'inventory::approval.transfer',
        'count' => 'inventory::approval.count',
        'issue' => 'inventory::approval.issue',
    ],

    /*
     * ⛔ যে কাজগুলোতে **টাকা নড়ে** — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ⭐ মালিকের সিদ্ধান্ত: এগুলোতে **একসাথে সই দেওয়া যায় না**
     * ([[BulkApproval]]) — একটা একটা করে দেখে দিতে হবে।
     *
     * ── ⭐ `count` এখন এখানে — অডিট §১১, ২৭ সেপ্টেম্বর ২০২৬ ──────────
     * ⛔ আগে লেখা ছিল *"মজুদ নড়ে, টাকা নয়"*। ⚠️ গণনা ও সমন্বয়ের বেলায়
     * কথাটা ভুল: মেনে নেওয়ার মুহূর্তেই [[StockAdjustmentService]] খতিয়ানে
     * বসায় — Dr মজুদ ঘাটতি (৫১৬০) / Cr মজুদ পণ্য (১১২০), বা উল্টো। ⓘ অর্থাৎ
     * মুনাফা আর ব্যালেন্স শিট দুইটাই বদলায়, আর মালিকের নিয়ম (২৭ সেপ্টেম্বর):
     * POS-এর নগদ বিক্রি ছাড়া **প্রতিটা** টাকার পোস্টিংয়ে সই।
     *
     * ⓘ `transfer` বাইরে থাকে: এক গুদাম থেকে আরেকে মাল সরে, মজুদের মোট
     * টাকা একই থাকে — খাতার কোনো খাত বাড়ে না, কমে না।
     *
     * ⚠️ তালিকাটা একটা **ঘোষণা**: চাবিটা না থাকলে আর খালি থাকলে কোডে
     * এক, কিন্তু মানুষের কাছে এক নয়। ⓘ পাহারাটা
     * [[EveryModuleSaysWhereMoneyMovesTest]]-এ — নামটা সেখানেও হাতে লেখা।
     */
    // ⭐ `issue` — বের করা মালের টাকা খরচ/উত্তোলনের খাতে বসে (গ৫, ৪ অক্টোবর ২০২৬)
    'moves_money' => ['count', 'issue'],

    /*
     * ⭐ রিপোর্টের সাধারণ ছাঁকনি — গুদাম আর পণ্য মজুদের ([[ReportFilters]], রিপোর্ট সেন্টার ধাপ ১)।
     * ⓘ পর্দা বাছাই-ঘর আঁকে, আর ইঞ্জিন ঠিকানার মান এই তালিকা দিয়ে মেলায় — বাইরের নম্বর এলে রিপোর্টই ফেরে।
     */
    'report_filters' => [
        'warehouse_id' => WarehouseFilter::class,
        'product_id' => ProductFilter::class,
        // ⭐ লট — ফোনের রিপোর্ট-পর্দার বাছাই, ওয়েবের লটের খোঁজেও (১৭ অক্টোবর ২০২৬)
        'batch_id' => BatchFilter::class,
    ],

    'reports' => [
        StockReports::class,
        // ⭐ রিপোর্ট সেন্টার — মজুদের নিয়ন্ত্রণ (মালিক, ১ অক্টোবর ২০২৬)
        InventoryControlReports::class,
        InventoryAnalysisReports::class,
    ],

    /*
     * এই মডিউলের ড্যাশবোর্ড — কোরের [[DashboardEngine]] এটাই ডাকে।
     *
     * একটাই, তালিকা নয়: ড্যাশবোর্ড একটা পর্দা, আর দুইটা ঘোষণা করলে
     * কোনটা খুলবে তার কোনো ভালো উত্তর নেই।
     */
    'dashboard' => InventoryDashboard::class,

    // ⭐ ফোনের নিজের পর্দায় লেনদেনের তালিকা আর পাতা (মালিক, ১৭ অক্টোবর ২০২৬; [[PhonePaperRegistry]])
    'phone_papers' => [
        StockTransferPaper::class,
    ],

    'widgets' => [
        InventoryWidgets::class,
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
            'key' => 'inventory.print.paper.label',
            'label' => 'inventory::settings.paper_label',
            'type' => 'choice',
            'options' => PaperSize::all(),
            'default' => PaperSize::A4,
            'group' => 'print',
        ],
        [
            'key' => 'inventory.print.paper.transfer',
            'label' => 'inventory::settings.paper_transfer',
            'type' => 'choice',
            'options' => PaperSize::all(),
            'default' => PaperSize::A4,
            'group' => 'print',
        ],
        [
            /*
             * সর্বনিম্ন মজুদের সতর্কতা।
             *
             * বন্ধ রাখা যায়, কারণ সব প্রতিষ্ঠান পুনঃক্রয়ের স্তর ধরে চলে
             * না — ছোট ডিপোতে মালিক নিজেই জানেন কী ফুরিয়ে আসছে। কিন্তু
             * যারা চালান, তাদের জন্য এটাই সবচেয়ে বেশি কাজে লাগে।
             */
            'key' => 'inventory.reorder_alert',
            'label' => 'inventory::settings.reorder_alert',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],
        [
            /*
             * ⭐ মেয়াদের সতর্কতা কত দিন আগে — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ── ⛔ রিপোর্টটা ছিল, সতর্কতাটা ছিল না ──────────────────────
             * মেয়াদের রিপোর্ট (`inventory.expiring`) আগে থেকেই আছে, আর
             * সে দিন-গোনা সহ সব দেখায়। ⚠️ কিন্তু **কেউ ওটা খোলে না**
             * যতক্ষণ না কেউ বলে খুলতে। ⓘ ফল: মাল মেয়াদ পেরিয়ে যাওয়ার
             * পর রিপোর্টটা নিখুঁতভাবে সেটা জানাত, আর ফেরত পাঠানোর
             * সময়টা ততক্ষণে চলে গেছে।
             *
             * ⭐ তাই সংখ্যাটা এখন নিচের চলন্ত বারে নিজে থেকে ওঠে
             * ([[StatusNotices]])।
             *
             * ── ⚠️ কেন সংখ্যাটা বসানো যায় ─────────────────────────────
             * ৯০ দিন ওষুধের জন্য ঠিক, ⛔ কিন্তু দুধের জন্য অর্থহীন —
             * ওখানে সাত দিনও দেরি। ⓘ তাই কোডে লিখে রাখা যায় না।
             *
             * ⛔ শূন্য দিলে সতর্কতাটা বন্ধ, আর সেটাই ব্যাচ না-ধরা
             * প্রতিষ্ঠানের জন্য ঠিক আচরণ।
             */
            'key' => 'inventory.expiry_alert_days',
            'label' => 'inventory::settings.expiry_alert_days',
            'type' => 'integer',
            'default' => 30,
            'group' => 'entry',
        ],
        [
            // কত দিন না নড়লে "অচল" — সংখ্যাটা ব্যবসাভেদে আলাদা, তাই
            // কোডে লিখে রাখা যায় না
            'key' => 'inventory.non_moving_days',
            'label' => 'inventory::settings.non_moving_days',
            'type' => 'integer',
            'default' => 90,
            'group' => 'entry',
        ],
        [
            /*
             * ব্যাচ ও মেয়াদ ধরা হবে কি না।
             *
             * ডিফল্ট বন্ধ, কারণ ABOS-এর প্রথম ব্যবহারকারী একটা ডিপো,
             * ফার্মেসি নয়। চালু করলে পণ্যের ফর্মে "ব্যাচ ধরো" ঘরটা
             * দেখা যায়, মাল বুঝে নেওয়ার সময় লট ও মেয়াদ চাওয়া হয়, আর
             * মেয়াদের রিপোর্টটা মেনুতে আসে।
             *
             * সুইচটা কেবল **পর্দার** — নিয়মগুলো নয়। যে পণ্যে ব্যাচ ধরা
             * আছে, তার MRP সিলিং বা মেয়াদের বাধা এই সুইচ বন্ধ করলেও
             * খাটে; নাহলে সুইচ নামিয়ে মেয়াদোত্তীর্ণ মাল বেচা যেত।
             */
            'key' => 'inventory.batch_enabled',
            'label' => 'inventory::settings.batch_enabled',
            'type' => 'boolean',

            /*
             * ⭐ ডিফল্ট চালু — মালিকের নির্দেশ, ২৮ সেপ্টেম্বর ২০২৬:
             * *"সব বাই ডিফল্ট"*।
             *
             * —— ⛔ কেন বদলাতে হলো ———————————————————
             * ডিফল্ট `false` থাকায় লাইভে কোনো কোম্পানির জন্য সারিটা
             * না থাকায় তিনটা কোম্পানিতেই লটের দুইটা রিপোর্ট মেনুতে **ছিলই না**,
             * আর রুটও ৪০৪ দিত। ⓘ কোড অনেক আগেই লেখা, আর ২৮ সেপ্টেম্বরে
             * লট-ভিত্তিক রিপোর্টে *"কত দিন ধরে"* কলামও যোগ হয়েছে (f61266ce)।
             *
             * ⚠️ অর্থাত্ কাজটা তিনটা অংশে পুরোটাই ছিল, কেবল জোড়াটা নয় —
             * এই প্রকল্পের সবচেয়ে চেনা ফাঁদ, আর কিছুই ভাঙে না বলে কেউ টেরও পায় না।
             *
             * —— ⓘ সুইচটা তবু রয়ে গেল, আর সেটা ইচ্ছাকৃত ———————
             * যে ব্যবসায় লট ধরা হয় না, তার কাছে ওই দুইটা পাতা খালি (নিয়ম ৭)।
             * ⭐ মালিকের কথা ছিল ডিফল্ট বদলানো, সুইচ মোছা নয় — তাই কেউ
             * না বললে আগের মতোই বন্ধ হয়।
             *
             * ⛔ সুইচটা কেবল **পর্দার** — নথিতে লট ধরা পণ্যের নিজের
             * `track_batch` ঘরে, আর মেয়াদের বাধা বা MRP সিলিং এই সুইচ
             * বন্ধ করলেও খাটে (নিচের টীকা)।
             */
            'default' => true,
            'group' => 'entry',
        ],
        [
            /*
             * প্যাকে লেখা যাবে কি না — বাক্স, পাতা, পিস।
             *
             * ডিফল্ট বন্ধ, কারণ বেশিরভাগ ডিপো এক এককেই বেচে, আর তাদের
             * প্রতিটা সারিতে একটা বাড়তি ড্রপডাউন কেবল টাইপিং বাড়াত।
             *
             * সুইচটা কেবল **পর্দার**। বন্ধ থাকলে unit_id পাঠানোর ঘরটাই
             * থাকে না, কিন্তু আগের যেসব লাইন প্যাকে লেখা হয়েছিল সেগুলো
             * কাগজে প্যাকেই ছাপা হয় — নাহলে সুইচ নামানোর দিন পুরনো
             * চালানগুলো হঠাৎ অন্য সংখ্যা দেখাত।
             */
            'key' => 'inventory.pack_entry_enabled',
            'label' => 'inventory::settings.pack_entry_enabled',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            /*
             * ⭐ প্রতিটা পণ্য লট ধরে — ডিফল্ট চালু (মালিক, ৩ অক্টোবর ২০২৬: "লট সবসময়"), তাই লাইভ যেমন ছিল।
             * ⓘ মালিকের পরিকল্পনা ২, ৪ অক্টোবর ২০২৬: বন্ধ করলে প্রতিটা পণ্য নিজে বেছে নেয়
             * (চাল-ডাল-সাবানের মতো মালে লট লাগে না)। ⛔ তবু কোনো লটে মজুদ থাকলে সেই পণ্যের লট বন্ধ হয় না
             * ([[ProductService::update()]])। ইমপোর্টও এই সুইচ মানে ([[ProductImporter]])।
             */
            'key' => 'inventory.lots_always',
            'label' => 'inventory::settings.lots_always',
            'type' => 'boolean',
            // ⭐ লট বাধ্যতামূলক কেবল ডিপো/ডিস্ট্রিবিউশনে (ABOS/আদি); Managio-র দোকানে পণ্য নিজে বাছে (মালিক, ১৯ ডিসেম্বর ২০২৬)
            'default' => config('abos.edition') !== 'managio',
            'group' => 'entry',
        ],
        [
            /*
             * ⭐ পূর্ণ মজুদ পদ্ধতি — Managio-র ছাঁটা মেনু (মালিক, ২০ ডিসেম্বর ২০২৬, [[StockProcess]])। বন্ধ থাকলে গুদাম, তাকে বসানো, মাল
             *   বের করা, লট বসানো, মান যাচাই আর গুদামের রিপোর্টগুলো সরে (দরজাও ৪০৪), আর সরাসরি ক্রয়ের মাল সোজা বিক্রয়যোগ্য ঘরে নামে।
             */
            'key' => 'inventory.full_process',
            'label' => 'inventory::settings.full_process',
            'type' => 'boolean',
            'default' => true, // ⭐ এক সফটওয়্যার, সবখানে সব চালু — কেবল কোনো কোম্পানির নিজের সুইচ বন্ধ করে (মালিক, ২২ ডিসেম্বর ২০২৬)
            'group' => 'entry',
        ],
        [
            /*
             * ⭐ গুদাম বদলে দুজনের কাজ — যিনি পাঠান তিনি গ্রহণ করেন না (Inventory অডিট ম৪; মালিক, ৫ অক্টোবর ২০২৬: ডিফল্ট বন্ধ)।
             * ⓘ বন্ধে আজকের মতো — এক-লোকের ডিপো আটকায় না। চালুতে সুপার অ্যাডমিন পারেন, অডিটে দাগসহ ([[StockTransferService::receive()]])।
             */
            'key' => 'inventory.transfer_two_people',
            // ⛔ কেবল মালিক — টাকার নিয়ম শিথিল করার সুইচ (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, SystemAdmin ⛔৪)
            'super_admin_only' => true,
            'label' => 'inventory::settings.transfer_two_people',
            'type' => 'boolean',
            'default' => false,
            'group' => 'entry',
        ],
        [
            // ব্র্যান্ডের ঘরটা সব ব্যবসায় লাগে না (নিয়ম ৭)
            'key' => 'inventory.brand_enabled',
            'label' => 'inventory::settings.brand_enabled',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],
    ],

    /*
     * মজুদ একটা "দেখার সীমা" দিতে পারে — গুদাম ধরে (ভাগ চ)।
     *
     * ── কেন এই ঘোষণাটা এখানে, ব্যবহারকারীর পর্দায় নয় ───────────────
     * পর্দাটা SystemAdmin-এ, আর সে গুদামের নামগুলো দেখাতে চায়।
     * সরাসরি `Warehouse::class` আমদানি করলে system_admin চিরকাল
     * Inventory ছাড়া চলত না — `BoundariesTest` সাথে সাথেই ধরেছে।
     *
     * `depends_on`-এ লিখে দেওয়া যেত, কিন্তু সেটা মিথ্যা: ব্যবহারকারী
     * ব্যবস্থাপনা মজুদ ছাড়াই চলে। তাই উল্টো দিক — মজুদ নিজে বলে সে
     * কী দিতে পারে, আর পর্দাটা কেবল তালিকাটা পড়ে। মজুদ না থাকলে
     * গুদামের ঘরগুলোই বসে না, আর সেটাই সঠিক আচরণ।
     */
    'data_scopes' => [
        UserDataScope::WAREHOUSE => [
            'model' => Warehouse::class,
            'label' => 'inventory::field.warehouse',
        ],
    ],
    /*
     * যে ঘরগুলো সবাই দেখবে না।
     *
     * ── কী ভাঙা ছিল (২ সেপ্টেম্বর ২০২৬) ─────────────────────────────
     * পণ্যের পাতায় ক্রয়মূল্য **কোনো পাহারা ছাড়াই** দেখানো হত। যিনি
     * পণ্য দেখতে পান — অর্থাৎ কার্যত সবাই — তিনি প্রতিটা পণ্য কত দামে
     * কেনা হয়েছে তা দেখতে পেতেন।
     *
     * বিক্রির সময় প্রথম যে প্রশ্নটা আসে, এটা ঠিক সেটাই: *"আমার
     * সেলসম্যান কি ক্রয়মূল্য দেখতে পাবে?"* উত্তরটা ছিল "হ্যাঁ"।
     *
     * ── খোলা মজুদের দরও ─────────────────────────────────────────────
     * ওই তালিকার `unit_cost` ঘরটাও একই জিনিস — অন্য নামে ক্রয়মূল্য।
     * একটা ঢেকে অন্যটা খোলা রাখলে পাহারাটা অলংকার হয়ে যেত।
     */
    'sensitive_fields' => [
        Product::class => [
            'purchase_price' => 'inventory.cost.view',
        ],
        StockMovement::class => [
            'unit_cost' => 'inventory.cost.view',
        ],
    ],

    'listeners' => [
        // ⭐ শেষ সইয়ে "মাল বের করা" নিজেই শেষ (গ৫)
        ApprovalDecided::class => [
            FinishTheIssueOnTheLastSignature::class,
        ],
    ],

    // ⭐ ফোনের হোম-স্ক্রিন উইজেট — মজুদ সতর্কতা (নকশা ৫), মালিকের আদেশ ২০ অক্টোবর ২০২৬ (ec)
    'phone_widgets' => [
        StockAlertsSummary::class,
    ],
    // ⭐ কোপাইলটের দরজা — কেবল পড়ার, নিজের চাবির পেছনে ([[ToolRegistry]]; ১১ নভেম্বর ২০২৬)
    'assistant_tools' => [
        StockOnHandTool::class,
        // ⭐ পুরো মজুদ — "সব স্টক", "আজকের স্টক" (১৩ নভেম্বর ২০২৬)
        StockSummaryTool::class,
    ],
];
