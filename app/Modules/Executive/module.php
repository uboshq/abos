<?php

declare(strict_types=1);

use App\Modules\Executive\Reports\ExecutiveReports;

/**
 * মালিকের কেন্দ্র — গোটা গ্রুপ এক পর্দায় (দলের নকশা, ৬ অক্টোবর ২০২৬)।
 *
 * ── ⭐ কেন আলাদা মডিউল ───────────────────────────────────────────────
 * প্রতিটা মডিউলের নিজের ড্যাশবোর্ড আছে, কিন্তু সবগুলোই **চলতি কোম্পানির**।
 * মালিকের প্রথম প্রশ্ন "আজ গোটা গ্রুপ কেমন চলল" — তার উত্তর পেতে আজ
 * প্রতিটা কোম্পানিতে ঢুকে চারটা ড্যাশবোর্ড খুলতে হয়।
 *
 * ── ⛔ এখানে কোনো সংখ্যা নতুন করে গোনা হয় না ─────────────────────────
 * প্রতিটা ঘর মডিউলের **নিজের** সংজ্ঞা ডাকে ([[Figures]]), ঐ কোম্পানির
 * প্রসঙ্গে বসে ([[CompanyLens]])। ⓘ তাই ঘরের সংখ্যা আর ঐ কোম্পানির নিজের
 * ড্যাশবোর্ডের সংখ্যা কখনো আলাদা হয় না — আর হলে টেস্ট লাল হয়।
 *
 * ⓘ কোনো AI নেই, কোনো অনুমান নেই — প্রতিটা সংখ্যা খাতা, মজুদ বা কাগজ থেকে,
 * আর প্রতিটা সংখ্যায় চাপ দিলে তার উৎসে নামা যায়।
 */
return [
    'code' => 'executive',

    'name' => [
        'en' => "Owner's centre",
        'bn' => 'মালিকের কেন্দ্র',
    ],

    'version' => '1.0.0',

    /*
     * ⭐ আলাদা ভাঁজ, সিস্টেম প্রশাসনের ঠিক নিচে — মালিক, ১০ অক্টোবর ২০২৬: "সম্পূর্ণ আলাদা হবে", আর নতুন মডিউলগুলো
     * "live e syestem er niche bosabe"। ⓘ নতুন চার মডিউল: মালিকের কেন্দ্র ১১, ডকুমেন্টস ১২, নোটিফিকেশন ১৩,
     * স্থায়ী সম্পদ ১৪ — ব্যাকআপের (২০) আগে। হোম পাতা যেমন আছে তেমনই।
     */
    'nav' => ['section' => 'system', 'order' => 1],

    /*
     * ⓘ যাদের সংখ্যা পড়া হয় — প্রতিটা মডিউলের নিজের সংজ্ঞা, নিজের ক্লাস।
     * ⚠️ চক্র হয় না: এদের কেউ মালিকের কেন্দ্রের উপর দাঁড়ায় না।
     */
    // ⓘ credit_control — মালিকের কেন্দ্রে বাকির চার সংখ্যা ([[CreditHeadlines]], বাকি নিয়ন্ত্রণ ধাপ ৩.৩)
    // ⓘ finance আর purchase — প্রতিদিনের সারাংশে বাকি ভাড়া আর মাল আসা (৮ নভেম্বর ২০২৬)
    // ⓘ hr — মাস শেষের হিসাবে মাসের বেতন ([[MonthClosePack]], ১৭ নভেম্বর ২০২৬); ⚠️ চক্র নেই: hr দাঁড়ায় কেবল accounts আর master_data-র উপর
    'depends_on' => ['accounts', 'sales', 'customer', 'supplier', 'inventory', 'approval', 'governance', 'credit_control', 'finance', 'purchase', 'hr'],

    /*
     * ⭐ হোমের গোটা-ব্যবসার বোর্ড — গ্রাফ আগে, তারপর ঘর, তালিকা, প্রতিষ্ঠানের টেবিল, আজ যা করতে হবে (মালিকের অনুমোদিত নমুনা,
     * ১৯ নভেম্বর ২০২৬)। ⓘ কোর প্রশ্নটা রাখে ([[\App\Core\Contracts\HomeBoard]]), উত্তর এখানে — প্রতিটা সংখ্যা মডিউলের নিজের সংজ্ঞায়।
     */
    'bindings' => [
        \App\Core\Contracts\HomeBoard::class => \App\Modules\Executive\Services\HomeBoard::class,
        // ⭐ দলের হিসাব থেকে নিজেদের কেনাবেচা বাদ (IFRS 10)
        \App\Core\Contracts\SisterTrades::class => \App\Modules\Executive\Services\SisterTradesFromLinks::class,
    ],

    'menu' => [
        'dashboard' => [
            ['label' => 'executive::menu.today', 'icon' => 'dashboard', 'route' => 'executive.today', 'permission' => 'executive.view'],
        ],

        'reports' => [
            ['label' => 'executive::menu.daily_summary', 'report_fold' => false, 'icon' => 'calendar', 'route' => 'executive.daily_summary', 'permission' => 'executive.view'],
            ['label' => 'executive::menu.compare', 'icon' => 'scale', 'route' => 'executive.compare', 'permission' => 'executive.view'],
            ['label' => 'executive::menu.analysis', 'icon' => 'reports', 'route' => 'executive.analysis', 'permission' => 'executive.view'],
            ['label' => 'executive::menu.alerts', 'report_fold' => false, 'icon' => 'alert-triangle', 'route' => 'executive.alerts', 'permission' => 'executive.view'],
            ['label' => 'executive::menu.history', 'icon' => 'clock', 'route' => 'executive.history', 'permission' => 'executive.view'],
            ['label' => 'executive::menu.reports', 'icon' => 'book', 'route' => 'executive.reports', 'permission' => 'executive.view'],
            ['label' => 'executive::analysis.profit_by_customer', 'icon' => 'customer', 'route' => 'executive.report.show',
                'route_params' => ['slug' => 'profit-by-customer'], 'permission' => 'executive.view'],
        ],

        'settings' => [
            ['label' => 'executive::menu.links', 'icon' => 'building', 'route' => 'executive.links', 'permission' => 'executive.links.manage'],
        ],

    ],

    'permissions' => [
        /*
         * ⭐ একটাই চাবি — মালিকের উত্তর, প্রশ্ন ৬।
         *
         * ⓘ মালিক প্রতিটা কোম্পানিতে super_admin, তাই নিজের সব কোম্পানি দেখেন।
         * বাকিরা চাবি পেলে কেবল যে কোম্পানিগুলোর সদস্য (`company_user`), আর
         * প্রতিটার ভিতরে কেবল যে শাখাগুলো তাঁদের সীমায়। ⛔ অন্যের কোম্পানি
         * পর্দায় আসে না — নামটাও না।
         */
        'executive.view',

        /*
         * ভাই-কোম্পানির পক্ষ জোড়া দেওয়া — দেখার চাবি থেকে আলাদা: একটা জোড়া গ্রুপের বিক্রির সংখ্যা বদলায়,
         * তাই যিনি পর্দা দেখেন তিনিই সংখ্যা বদলাতে পারবেন, এমন নয়।
         */
        'executive.links.manage',
    ],

    'reports' => [
        ExecutiveReports::class,
    ],

    /*
     * ⭐ প্রতিদিনের সারাংশের রাতের ইমেইল — কোম্পানি ধরে চালু/বন্ধ আর কার কাছে (মালিক, ৭ নভেম্বর ২০২৬, ইমেইলের নমুনা "ok";
     * [[DailySummaryMailCommand]])। ⓘ ঠিকানা খালি হলে .env-এর ঠিকানা, তা-ও না থাকলে মালিকের লগইনের ইমেইল।
     */
    'settings' => [
        [
            'key' => 'executive.daily_mail_enabled',
            'super_admin_only' => true,
            'label' => 'executive::settings.daily_mail_enabled',
            'type' => 'boolean',
            'default' => true,
            'group' => 'general',
        ],
        [
            'key' => 'executive.daily_mail_to',
            'super_admin_only' => true,
            'label' => 'executive::settings.daily_mail_to',
            'type' => 'string',
            'default' => '',
            'group' => 'general',
        ],
    ],

    // ⭐ ফোনের হোম-স্ক্রিনে মালিকের পূর্ণ-পর্দা উইজেট (মালিকের আদেশ, ২০ অক্টোবর ২০২৬)
    'phone_widgets' => [
        \App\Modules\Executive\Widgets\OwnerBoardSummary::class,
    ],
];
