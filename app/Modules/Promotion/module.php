<?php

declare(strict_types=1);

/**
 * Trade Promotion & Incentive Management — মডিউলের পরিচয়পত্র।
 *
 * ── ⭐ মালিকের স্পেক ও সিদ্ধান্ত, ২৫ সেপ্টেম্বর ২০২৬ ─────────────────
 * *"eta alada module hobe"* · *"100% plan onuzayi korbe"*।
 *
 * ── ⚠️ কেন এটা Sales-এর ভিতরে নয় ───────────────────────────────────
 * ⓘ স্পেকের ১ নম্বর ধারা: অফার একদিন কেবল বিক্রয়ের জিনিস থাকবে না —
 * পরিবেশকের স্কিম, বিক্রয়কর্মীর ইনসেনটিভ, ক্রেতার লয়্যালটি, বিপণনের
 * ক্যাম্পেইন, অর্থের খরচ আর মজুদের উপহার — সব একটাই ইঞ্জিনে।
 *
 * ⛔ আর ২২ নম্বর ধারা সরাসরি নিষেধ করে: হিসাবটা কখনো Sales Invoice,
 * Sales Order বা Direct Sales পর্দার ভিতরে লেখা যাবে না।
 *
 * ── ⓘ তাহলে ইঞ্জিনটা কোরে কেন নয় ───────────────────────────────────
 * ⚠️ কোর কোনো মডিউলের নাম জানে না (`BoundariesTest`, §১৯.৭), অথচ এই
 * ইঞ্জিনকে পণ্য, ক্রেতা ও মজুদ চিনতে হয়। ⭐ তাই ইঞ্জিনটা এই মডিউলেরই,
 * আর `sales` এর **উপর নির্ভর করে** — উল্টোটা নয়, নাহলে চক্র হত।
 *
 * ── ⚠️ যা এখানে ঘোষিত নেই, আর কেন ───────────────────────────────────
 * ⓘ স্পেকের §৩-এ প্রায় ত্রিশটা মেনু সারি। ⛔ কিন্তু যে রুট সত্যিই নেই
 * তার সারি ঘোষণা করা এখানে নিষেধ (`ModuleMenuTest`) — আর কারণটা ভালো:
 * মেনুতে মৃত সারি বসলে মানুষ ক্লিক করেন, কিছুই হয় না, আর কাজটা *"আছে"*
 * বলে দেখায়। ⓘ পর্দা তৈরি হওয়ার দিনেই সারিটা এখানে যোগ হবে।
 */

use App\Core\Contracts\FreeGoodsOffers;
use App\Core\Contracts\SalesOffers;
use App\Core\Events\ApprovalDecided;
use App\Modules\Promotion\Dashboard\PromotionDashboard;
use App\Modules\Promotion\Listeners\ApplyTheSignedPointAdjustment;
use App\Modules\Promotion\Listeners\ApplyTheSignedTierChange;
use App\Modules\Promotion\Models\MemberTier;
use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Reports\PromotionReports;
use App\Modules\Promotion\Services\PromotionFreeGoods;
use App\Modules\Promotion\Services\PromotionSalesOffers;
use App\Modules\Promotion\Widgets\OffersSummary;

return [
    'code' => 'promotion',

    'name' => [
        'en' => 'Trade Promotion',
        'bn' => 'অফার ও প্রণোদনা',
    ],

    'version' => '0.1.0',

    /*
     * সাইডবারে কোথায়।
     *
     * ⓘ ৫২ — বিক্রয়ের (৫০) ঠিক পরে, কারণ অফার বিক্রয়ের পাশে বসে আর
     * মানুষ ওটা বিক্রয়ের সাথেই খোঁজেন। ⚠️ নির্ভরতার ক্রম নয়, মানুষের ক্রম।
     */
    // ⭐ এক করা মডিউল (মালিক, ২০ নভেম্বর ২০২৬) — কেবল মেনুতে কোথায় বসে; রুট, চাবি, ঠিকানা, ডাটা আগের মতো ([[MenuBuilder::settleGuestsIntoTheirHosts()]])
    // ⭐ Managio-তে মেনু, টাইল আর মডিউলের তালিকায় নেই, তবু চালু — কাউন্টারের অফার আর পয়েন্ট এটাই চালায়; পর্দাগুলো রিটেইল ম্যানেজমেন্টের
    //   পুরস্কারের ভাগে অতিথি সারি (মালিক, ২০ ডিসেম্বর ২০২৬)
    'nav' => ['section' => 'business', 'order' => 37, 'under' => 'sales', 'tab' => 'promotion::menu.tab', 'headless_in' => ['managio']],

    /*
     * ⚠️ `sales` এখানে **নেই**, আর সেটাই মূল স্থাপত্য।
     *
     * ⓘ অফার জানে পণ্য, ক্রেতা ও মজুদ — তিনটাই মাস্টারের দিক। ⛔ বিক্রয়
     * এই মডিউলকে ডাকবে, এই মডিউল বিক্রয়কে নয়। ⚠️ উল্টোটা লিখলে নির্ভরতার
     * চক্র হত, আর তখন কোন মডিউল আগে বুট করবে তার কোনো উত্তর থাকত না।
     */
    // ⓘ accounts — উপহারের খরচ খাতায় ([[GiftIssuer]], ৪ অক্টোবর ২০২৬); accounts নিজে কারো উপর দাঁড়ায় না, তাই চক্র নেই
    'depends_on' => ['master_data', 'inventory', 'customer', 'accounts'],

    /*
     * ⭐ বিক্রয়ের কাগজে অফার — Sales এই মডিউল চেনে না, চুক্তি চেনে (২৯ সেপ্টেম্বর ২০২৬)।
     * ⓘ মডিউল বন্ধ থাকলে কোরের খালি বাস্তবায়ন বসে ([[NoSalesOffers]])।
     */
    'bindings' => [
        SalesOffers::class => PromotionSalesOffers::class,
        // ⭐ অর্ডারের লাইনে কয়টা ফ্রি — ১ অক্টোবর ২০২৬ ([[PromotionFreeGoods]])
        FreeGoodsOffers::class => PromotionFreeGoods::class,
    ],

    'menu' => [
        'dashboard' => [
            ['label' => 'promotion::dashboard.title', 'icon' => 'dashboard', 'route' => 'module.dashboard',
                'route_params' => ['module' => 'promotion'], 'permission' => 'promotion.view'],
        ],

        'master' => [
            /*
             * ⚠️ আইকনটা `star`, `tag` নয় — আর এটা সহকর্মীর ধরা।
             *
             * ⓘ `tag` নামে কোনো আইকন আঁকা নেই, আর [[x-ui.icon]] অচেনা
             * নাম পেলে **চুপ করে কিছুই আঁকে না**, ভাঙে না। ⛔ ফল হত
             * মেনুতে একটা ফাঁকা ঘর — দেখতে সাজানো, অর্থহীন।
             */
            ['label' => 'promotion::menu.promotions', 'master_list' => true, 'icon' => 'star', 'route' => 'promotion.index',
                'permission' => 'promotion.view'],

            // ⓘ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): "নতুন অফার" — অফারের তালিকার "নতুন" বোতাম আর উপরের + বোতাম
            //   ([[config/create_menu.php]] promotion); পাতা আর ঠিকানা আগের মতো

            /* ⓘ স্পেক §৩ Gift Issue — পাওনা উপহার গুদাম থেকে বের করা */
            ['label' => 'promotion::menu.gifts', 'icon' => 'promotion', 'route' => 'promotion.gift.index',
                'permission' => 'promotion.gift'],

            /* ⓘ কুপনের কোড আর ক্রেতার পয়েন্ট — প্রতিটা নিজের চাবিতে */
            ['label' => 'promotion::coupon_screen.menu', 'master_list' => true, 'icon' => 'receipt', 'route' => 'promotion.coupon.index',
                'permission' => 'promotion.coupon'],
            ['label' => 'promotion::loyalty_screen.title', 'icon' => 'wallet', 'route' => 'promotion.loyalty.index',
                'permission' => 'promotion.loyalty'],
            // ⭐ পয়েন্ট প্রোগ্রাম — হার, খরচ, মেয়াদ, বোনাস, ক্যাম্পেইন (CO/মালিক, ২০ ডিসেম্বর ২০২৬)
            ['label' => 'promotion::points.title', 'icon' => 'settings', 'route' => 'promotion.points.edit',
                'permission' => 'promotion.loyalty'],
            // ⭐ পয়েন্টের দায় — IFRS 15 (P2; [[PromotionPointsLiabilityController]])
            ['label' => 'promotion::points.liability.title', 'icon' => 'wallet', 'route' => 'promotion.points.liability',
                'permission' => 'promotion.loyalty'],

            /* ⓘ স্পেক §১৬ Promotion Calendar */
            ['label' => 'promotion::calendar.title', 'icon' => 'calendar', 'route' => 'promotion.calendar',
                'permission' => 'promotion.view'],
        ],

        /* ⓘ স্পেক §১৭ — ১৩টা পর্দা, সবই [[PromotionReports]]-এর সংজ্ঞা, চাবি `promotion.report` */
        'reports' => [
            // ⭐ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): ১১টা রিপোর্ট মেনুতে নয়, রিপোর্ট সেন্টারে (`center_only`) — এই এক সারি
            //   সেখানে নেয়; রোজের দুটো — চালু অফার আর অফারের ব্যবহার — মেনুতেই থাকে
            ['label' => 'promotion::menu.all_reports', 'icon' => 'reports', 'route' => 'reports.center', 'route_params' => ['module' => 'promotion'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_register', 'icon' => 'list', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'register'], 'permission' => 'promotion.report'],
            ['label' => 'promotion::report.title_active', 'icon' => 'star', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'active'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_expired', 'icon' => 'clock', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'expired'], 'permission' => 'promotion.report'],
            ['label' => 'promotion::report.title_utilization', 'icon' => 'reports', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'utilization'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_by_customer', 'icon' => 'customer', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'by-customer'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_by_product', 'icon' => 'inventory', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'by-product'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_discounts', 'icon' => 'receipt', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'discounts'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_gifts', 'icon' => 'promotion', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'gifts'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_gift_stock', 'icon' => 'inventory', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'gift-stock'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_budgets', 'icon' => 'wallet', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'budgets'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_overrides', 'icon' => 'edit', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'overrides'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_reversals', 'icon' => 'swap', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'reversals'], 'permission' => 'promotion.report'],
            ['center_only' => true, 'label' => 'promotion::report.title_cancelled_offers', 'icon' => 'alert-triangle', 'route' => 'promotion.report.show',
                'route_params' => ['slug' => 'cancelled-offers'], 'permission' => 'promotion.report'],
        ],
    ],

    /*
     * স্পেকের §১৯ Permission Matrix — আজ তেরোটা, প্রতিটা কোনো না কোনো দরজায় যাচাই হয়।
     *
     * ⚠️ `apply` আর `override` আলাদা, আর তফাতটা দামি: ⓘ প্রথমটা
     * বিক্রয়কর্মীর রোজকার কাজ (অফারটা বিলে বসানো), দ্বিতীয়টা নিয়ম
     * ভাঙা (সুবিধার পরিমাণ হাতে বদলানো)। ⛔ এক চাবি হলে যিনি অফার
     * বসাতে পারেন তিনি ছাড়ের অঙ্কও বদলাতে পারতেন।
     */
    'permissions' => [
        'promotion.view',
        'promotion.create',
        'promotion.update',
        'promotion.submit',
        'promotion.approve',
        'promotion.activate',
        'promotion.pause',
        'promotion.cancel',
        'promotion.apply',

        /*
         * ⭐ হাতে বদল — দরজাটা [[PromotionOverrideController]], কারণ বাধ্যতামূলক।
         * ⓘ দরজার সাথে একই দিনে ফিরল, আগে নয় — নিচের নোটটা দেখুন।
         */
        'promotion.override',

        /*
         * ⭐ ছাদ বসানো ও বাড়ানো — দরজাটা [[PromotionBudgetController]]।
         * ⓘ `update` থেকে আলাদা, কারণ ছাদ বাড়ানো মানে আরও টাকা দেওয়া।
         */
        'promotion.budget',

        /*
         * ⭐ উপহার বের করা — দরজাটা [[PromotionGiftController]]।
         * ⓘ গুদামের কাজ; অফার বসানোর চাবি (`apply`) মাল বের করতে দেয় না।
         */
        'promotion.gift',

        /* ⭐ §১৭-এর প্রতিবেদন দেখা — দরজাটা [[PromotionReportController]]; ছাপা ও রপ্তানিও এই চাবিতেই */
        'promotion.report',

        /*
         * ⭐ কুপনের কোড বানানো ও দেখা — দরজাটা [[PromotionCouponController]] (২৮ সেপ্টেম্বর ২০২৬)।
         * ⓘ কাউন্টারে কোড যাচাই `apply`-তেই; কোড বানানো মানে ছাড় ছড়ানো, তাই আলাদা চাবি।
         */
        'promotion.coupon',

        /* ⭐ ক্রেতার পয়েন্ট দেখা — দরজাটা [[PromotionLoyaltyController]] */
        'promotion.loyalty',

        /* ⭐ হাতে পয়েন্ট যোগ/বিয়োগ, কারণ সহ — দরজাটা [[PromotionLoyaltyController::adjust()]] (১৫ ডিসেম্বর ২০২৬) */
        'promotion.loyalty_adjust',

        /*
         * ⓘ এক সময় তিনটা চাবি দরজা ছাড়া ঘোষিত ছিল (`gift.issue`, `budget.view`, `report`)।
         * ⓘ বাজেট দেখা `view`-এর ভিতরে — অফারের পাতাতেই দেখায়।
         *
         * ⓘ প্রথম খসড়ায় ঘোষিত ছিল, কিন্তু কোনো দরজা ওদের যাচাই করত না।
         * ⚠️ মৃত চাবি পরের জনকে বিভ্রান্ত করে: মানুষ ভাবেন অনুমতিটা কিছু
         * পাহারা দিচ্ছে, অথচ দেয় না — ঘোষিত অথচ অচল অফার-ধরনের একই আকার।
         * ⭐ দরজাটা তৈরির দিনেই চাবিটা ফিরবে, দরজার সাথে একই কমিটে।
         */
    ],

    /*
     * নতুন ইনস্টলে কোন রোল কী পায় — শুরুর সারি, তালা নয়।
     *
     * ⛔ `approve` বা `override` কোনো ছাঁচেই নেই, আর সেটা ইচ্ছাকৃত:
     * ⓘ দুইটাই টাকার সিদ্ধান্ত, আর *"কে সই দিতে পারবেন"* ব্যবসার কথা —
     * নীরবে ধরে নেওয়ার চেয়ে খারাপ কিছু নেই।
     */
    'role_templates' => [
        // ⭐ ডিজিটাল কমার্সের ভূমিকা — এই মডিউলের নিজের চাবি; ভূমিকার পর্দায় "কমার্স"-এর নিচে, পাশে এই মডিউলের নাম (১৬ ডিসেম্বর ২০২৬)
        'Commerce Manager' => ['promotion.view', 'promotion.coupon', 'promotion.loyalty'],
        'Commerce Staff' => ['promotion.view', 'promotion.coupon', 'promotion.loyalty'],
        'Field Sales' => ['promotion.view', 'promotion.apply'],
        'Manager' => ['promotion.view', 'promotion.create', 'promotion.update', 'promotion.report'],

        /* ⓘ সমন্বয়কের নির্দেশ (২৭ সেপ্টেম্বর): প্রতিবেদন দেখেন নিরীক্ষক আর হিসাবরক্ষকও */
        'Auditor' => ['promotion.view', 'promotion.report'],
        'Accountant' => ['promotion.view', 'promotion.report'],
    ],

    /*
     * ⛔ যে কাজগুলোতে **টাকা নড়ে**।
     *
     * ⚠️ তালিকাটা আজ খালি, আর সেটা একটা **ঘোষণা**, অনুপস্থিতি নয়:
     * ⓘ আজ এই মডিউল কেবল অফারের কাগজ রাখে — কোনো খাতায় কিছু বসে না।
     *
     * ⭐ কিন্তু উপহার দেওয়া শুরু হলেই এটা বদলাবে: উপহারের পণ্য মজুদ
     * থেকে কমে, আর তার দাম কোথাও না কোথাও বসতে হয় (§৮, §১৭ Promotion
     * Cost)। ⓘ সেদিন এখানে সারিটা যোগ হবে — আর
     * [[EveryModuleSaysWhereMoneyMovesTest]] সেটা মনে করিয়ে দেবে।
     */
    // ⓘ হাতে দেওয়া পয়েন্ট টাকার মূল্য বহন করে (কাউন্টারে খরচ হয়) — একসাথে অনুমোদনে নয়, একটা একটা দেখে
    // ⓘ হাতে পয়েন্ট বদল (points_adjust) টাকার কাজ নয় — ভাউচার লেখে না; এখানে বসালে deploy-এর abos:sync-money-flows সক্রিয় ছকের
    //   প্রতিটা কোম্পানিতে নিজে থেকে হিসাবরক্ষকের ছক বসাত (সেটিং শুরুতে বন্ধ — মালিকের নিয়ম)। ছক চাইলে কোম্পানি নিজে বসায়।
    'moves_money' => [],

    /*
     * নম্বরের সিরিজ — স্পেক §২১।
     *
     * ⓘ তিনটাই ঘোষিত, যদিও আজ কেবল প্রথমটা ব্যবহার হয়। ⚠️ পরে যোগ
     * করলে চলতি প্রতিষ্ঠানে সিরিজটা নিজে থেকে তৈরি হত না, আর প্রথম
     * উপহারের দিন নম্বর বসাতে গিয়ে আটকে যেত।
     */
    'doc_types' => [
        'PROM' => 'promotion::doc.promotion',
        'GIFT' => 'promotion::doc.gift',
        'COUP' => 'promotion::doc.coupon',
    ],

    /*
     * ⚠️ নকলের পাহারা — স্পেক §২০: *"Duplicate Promotion → Warning"*।
     *
     * ⓘ একই নামে দুইটা অফার থাকলে বিক্রয়কর্মী ভুলটা বাছতেন, আর একটা
     * চলত আরেকটা পড়ে থাকত। ⭐ ইঞ্জিনটা এখানকার সাধারণ
     * [[DuplicationEngine]] — সে সতর্ক করে, আর মানুষ ঠিক করেন।
     * ⓘ ঘোষণা না থাকায় [[EveryMasterNamesItsDuplicateGuardTest]] লাল ছিল।
     */
    'duplicates' => [
        ['model' => Promotion::class, 'name' => ['name_en', 'name_bn']],
        // ⓘ দুইটা "গোল্ড" স্তর থাকলে কাউন্টারে কোনটা কোনটা বোঝা যেত না
        ['model' => MemberTier::class, 'name' => ['name_en', 'name_bn']],
    ],

    'dashboard' => PromotionDashboard::class,

    /*
     * ⭐ অনুমোদনের ছক — Approval Centre-এর পর্দায় কাজটা দেখায় (স্পেক §১৪)।
     * ⓘ স্তরগুলো প্রতিটা কোম্পানি নিজে বসায়; ছক না থাকলে এক সইয়েই চলে।
     */
    'approvals' => [
        'approve' => 'promotion::approval.action',
        // ⭐ সদস্যপদের স্তর হাতে বদল — মালিক: "হাতে বদলালে স্বাক্ষর লাগবে" ([[MemberTiers::requestChange()]])
        'tier_change' => 'promotion::tiers.approval_action',
        // ⭐ হাতে পয়েন্ট যোগ/বিয়োগ — ছক বসালে অনুমোদনের পরে খাতায় (রিওয়ার্ড পয়েন্ট P2; [[PointAdjustments]])
        'points_adjust' => 'promotion::points.adjust.approval_action',
    ],

    /* ⭐ স্তর বদলের শেষ সই পড়লে নতুন স্তর বসে ([[ApplyTheSignedTierChange]]) */
    'listeners' => [
        ApprovalDecided::class => [ApplyTheSignedTierChange::class, ApplyTheSignedPointAdjustment::class],
    ],

    /* ⓘ প্রতিবেদনের সংজ্ঞা — ReportEngine এখান থেকে নিবন্ধন করে */
    'reports' => [
        PromotionReports::class,
    ],

    'settings' => [
        [
            /*
             * ⭐ নতুন অফারের **শুরুর মান** — সিদ্ধান্ত নয়।
             *
             * ── ⓘ মালিকের সিদ্ধান্ত, ২৬ সেপ্টেম্বর ২০২৬ ─────────────
             * *"offer ghosonar somoyei tik korbe"* — অর্থাৎ প্রতিটা অফার
             * নিজে বলে সে একা চলবে, যোগ হবে, নাকি সবচেয়ে ভালোটা।
             *
             * ⛔ তাই এই সুইচটা আর কোনো সিদ্ধান্ত নেয় না। ⚠️ নিলে গতকাল
             * বানানো অফারের আচরণ আজ সুইচ বদলালেই বদলে যেত, আর যিনি
             * অফারটা বানিয়েছিলেন তিনি জানতেনও না — নীরবে।
             *
             * ⓘ সে কেবল তৈরির পর্দায় ঘরটা আগে থেকে ভরে দেয়।
             */
            'key' => 'promotion.combines_default',
            'label' => 'promotion::settings.combines_default',
            'type' => 'select',
            'options' => ['best', 'adds', 'alone'],
            'option_label' => 'promotion::combines.',
            'default' => 'best',
            'group' => 'entry',
        ],
        [
            /*
             * ⛔ অনুমোদন ছাড়া অফার চালু হবে কি না।
             *
             * ⓘ ডিফল্ট `true` — স্পেক §১৪-এর গোটা কর্মপ্রবাহটাই এই
             * ধারণার উপর। ⚠️ ছোট দোকানে যেখানে মালিক নিজেই সব করেন,
             * ওখানে সুইচটা বন্ধ করলে খসড়া থেকে সোজা চালু করা যাবে।
             */
            'key' => 'promotion.needs_approval',
            'label' => 'promotion::settings.needs_approval',
            'type' => 'boolean',
            'default' => true,
            'group' => 'entry',
        ],
        /*
         * ⭐ পয়েন্টের নিয়ম — পয়েন্ট-মেম্বারশিপের নমুনা "ওকে" (মালিক, ১৫ ডিসেম্বর ২০২৬)। ⓘ চালু থাকলে অফার ছাড়াই প্রতি বিলে
         * পয়েন্ট ([[BillPointRule]]); ⛔ হাতের এক্সট্রা ছাড় শেষ সীমার বেশি হলে ঐ বিলে পয়েন্ট নেই। ⓘ ০ মানে সীমা নেই / মেয়াদ নেই।
         */
        [
            'key' => 'promotion.points_auto',
            'super_admin_only' => true,
            'label' => 'promotion::settings.points_auto',
            'type' => 'boolean',
            'default' => false,
            'group' => 'points',
            'owned_by' => 'promotion.points.edit',
            'owned_where' => 'promotion::points.owned_where',
        ],
        [
            'key' => 'promotion.points_per_amount',
            'super_admin_only' => true,
            'label' => 'promotion::settings.points_per_amount',
            'type' => 'number',
            'default' => 100,
            'group' => 'points',
            'owned_by' => 'promotion.points.edit',
            'owned_where' => 'promotion::points.owned_where',
        ],
        [
            'key' => 'promotion.loyalty_point_value',
            'super_admin_only' => true,
            'label' => 'promotion::settings.loyalty_point_value',
            'type' => 'number',
            'default' => 1,
            'group' => 'points',
            'owned_by' => 'promotion.points.edit',
            'owned_where' => 'promotion::points.owned_where',
        ],
        // ⭐ ক্যাশব্যাকের স্টোর ক্রেডিট কত দিন চলে (০ = মেয়াদ নেই; Retail, ১৮ ডিসেম্বর ২০২৬; [[GiftCardService::cashback()]])
        [
            'key' => 'promotion.cashback_days',
            'super_admin_only' => true,
            'label' => 'promotion::settings.cashback_days',
            'type' => 'integer',
            'default' => 90,
            'group' => 'points',
            'owned_by' => 'promotion.points.edit',
            'owned_where' => 'promotion::points.owned_where',
        ],
        [
            'key' => 'promotion.loyalty_valid_days',
            'super_admin_only' => true,
            'label' => 'promotion::settings.loyalty_valid_days',
            'type' => 'integer',
            'default' => 0,
            'group' => 'points',
            'owned_by' => 'promotion.points.edit',
            'owned_where' => 'promotion::points.owned_where',
        ],
        [
            'key' => 'promotion.points_min_redeem',
            'super_admin_only' => true,
            'label' => 'promotion::settings.points_min_redeem',
            'type' => 'number',
            'default' => 0,
            'group' => 'points',
            'owned_by' => 'promotion.points.edit',
            'owned_where' => 'promotion::points.owned_where',
        ],
        [
            'key' => 'promotion.points_max_bill_percent',
            'super_admin_only' => true,
            'label' => 'promotion::settings.points_max_bill_percent',
            'type' => 'number',
            'default' => 100,
            'group' => 'points',
            'owned_by' => 'promotion.points.edit',
            'owned_where' => 'promotion::points.owned_where',
        ],
        [
            'key' => 'promotion.points_no_earn_above_discount',
            'super_admin_only' => true,
            'label' => 'promotion::settings.points_no_earn_above_discount',
            'type' => 'number',
            'default' => 10,
            'group' => 'points',
            'owned_by' => 'promotion.points.edit',
            'owned_where' => 'promotion::points.owned_where',
        ],
        /*
         * ⭐ রিওয়ার্ড পয়েন্টের প্রোগ্রাম (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[PointsProgram]]) — ⛔ সব শুরুতে বন্ধ/শূন্য।
         * ⓘ সব পয়েন্টের ঘর এক পাতায় ("পয়েন্ট প্রোগ্রাম", [[PromotionPointsController]]) — সেটিংসের পাতা আঁকে না।
         */
        ['key' => 'promotion.points_excluded_categories', 'super_admin_only' => true, 'label' => 'promotion::settings.points_excluded_categories', 'type' => 'json', 'default' => null, 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
        ['key' => 'promotion.points_campaign_multiplier', 'super_admin_only' => true, 'label' => 'promotion::settings.points_campaign_multiplier', 'type' => 'number', 'default' => 1, 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
        ['key' => 'promotion.points_campaign_from', 'super_admin_only' => true, 'label' => 'promotion::settings.points_campaign_from', 'type' => 'string', 'default' => '', 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
        ['key' => 'promotion.points_campaign_to', 'super_admin_only' => true, 'label' => 'promotion::settings.points_campaign_to', 'type' => 'string', 'default' => '', 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
        ['key' => 'promotion.points_join_bonus', 'super_admin_only' => true, 'label' => 'promotion::settings.points_join_bonus', 'type' => 'integer', 'default' => 0, 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
        ['key' => 'promotion.points_birthday_bonus', 'super_admin_only' => true, 'label' => 'promotion::settings.points_birthday_bonus', 'type' => 'integer', 'default' => 0, 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
        ['key' => 'promotion.points_referral_bonus', 'super_admin_only' => true, 'label' => 'promotion::settings.points_referral_bonus', 'type' => 'integer', 'default' => 0, 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
        // ⭐ IFRS 15 — পয়েন্টের দায় (P2): শুরুতে বন্ধ; হার = কতটা পয়েন্ট খরচ হবে বলে আশা (%) ([[PointsLiability]])
        ['key' => 'promotion.points_defer', 'super_admin_only' => true, 'label' => 'promotion::settings.points_defer', 'type' => 'boolean', 'default' => false, 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
        ['key' => 'promotion.points_redemption_rate', 'super_admin_only' => true, 'label' => 'promotion::settings.points_redemption_rate', 'type' => 'number', 'default' => 100, 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
        ['key' => 'promotion.points_expiry_warn_days', 'super_admin_only' => true, 'label' => 'promotion::settings.points_expiry_warn_days', 'type' => 'integer', 'default' => 0, 'group' => 'points', 'owned_by' => 'promotion.points.edit', 'owned_where' => 'promotion::points.owned_where'],
    ],

    // ⭐ ফোনের হোম-স্ক্রিনে চলতি, সই হওয়া অফার (উইজেটের চুক্তি §১৮; মালিকের আদেশ, ২০ অক্টোবর ২০২৬)
    'phone_widgets' => [
        OffersSummary::class,
    ],
];
