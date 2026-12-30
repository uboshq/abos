<?php

declare(strict_types=1);

/**
 * স্থায়ী সম্পদ — মডিউল রেলে নিজের জায়গা, সিস্টেম অ্যাডমিনের ঠিক নিচে।
 *
 * ⭐ মালিক, ১০ অক্টোবর ২০২৬: *"notun modiule gulo … live e syestem er niche bosabe"*।
 *
 * ⓘ কেবল রেল আর মেনু — কোড, টেবিল, চাবি, সই আর রিপোর্ট সবই হিসাব মডিউলের (`accounts.asset.*`; IAS 16-এর খাতা হিসাবেরই),
 * তাই এখানে কোনো ক্লাস নেই আর `depends_on`-এ হিসাব। পর্দার ঠিকানা আর চাবি আগের মতোই, কেবল মেনুর সারি হিসাব থেকে এখানে এল
 * (cloud/fixed-assets মেশানো, ১১ অক্টোবর ২০২৬)।
 */
return [
    'code' => 'fixed_assets',

    'name' => [
        'en' => 'Fixed Assets',
        'bn' => 'স্থায়ী সম্পদ',
    ],

    'version' => '0.1.0',

    // ⓘ সিস্টেম অ্যাডমিন ১০-এর নিচে নতুন চার মডিউল: মালিকের কেন্দ্র ১১, ডকুমেন্টস ১২, নোটিফিকেশন ১৩, স্থায়ী সম্পদ ১৪ (fe, ১১ অক্টোবর ২০২৬)
    // ⭐ এক করা মডিউল (মালিক, ২০ নভেম্বর ২০২৬) — কেবল মেনুতে কোথায় বসে; রুট, চাবি, ঠিকানা, ডাটা আগের মতো ([[MenuBuilder::settleGuestsIntoTheirHosts()]])
    // ⓘ হিসাব ও অর্থের ট্যাবে অর্থ (২০)-এর পরে — ২০ ডিসেম্বরের তালিকা (ffa61fb45) কেবল ভাগটা "finance" করেছিল, অর্থ মডিউলের নাম তাতে নেই;
    //   ক্রম ১৪ থেকে যাওয়ায় ট্যাব নিজে থেকে উল্টে গেছিল (অর্থের আগে) — কারো সিদ্ধান্ত নয়, তাই আগের দেখা ক্রমে ফেরা (mnr1: MergedModulesTest)
    'nav' => ['section' => 'finance', 'order' => 22, 'under' => 'accounts'],

    // ⓘ প্রতিটা সারি হিসাবের ঘর ধার করে (`'from' => 'accounts'`) — রুট আর চাবি হিসাবের নামে ([[ModuleDefinition]])
    'depends_on' => ['accounts'],

    'menu' => [
        'dashboard' => [
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_dashboard', 'icon' => 'dashboard', 'route' => 'accounts.asset.dashboard', 'permission' => 'accounts.asset.view'],
        ],
        'master' => [
            // ⭐ সম্পদের শ্রেণি — পাঁচ খাত আর ডিফল্ট আয়ু (স্থায়ী সম্পদ ধাপ ১)
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_categories', 'master_list' => true, 'icon' => 'building', 'route' => 'accounts.asset.category.index', 'permission' => 'accounts.asset.manage'],
        ],
        'transactions' => [
            ['from' => 'accounts', 'label' => 'accounts::menu.assets', 'master_list' => true, 'icon' => 'building', 'route' => 'accounts.asset.index', 'permission' => 'accounts.asset.view'],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_verifications', 'icon' => 'building', 'route' => 'accounts.asset.verify.index', 'permission' => 'accounts.asset.view'],
        ],
        // ⓘ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): নিবন্ধন আর অবচয়ের তফসিল মেনুতে; বাকি আটটা `center_only` — রিপোর্ট
        //   সেন্টারে আগের মতো, ঠিকানাও একই। ⓘ নিজের "রিপোর্ট" সারি নেই: সারিগুলো হিসাবের ধার ('from'), আর ধারের সারি কেবল
        //   হিসাবের রুটে যেতে পারে ([[ModuleDefinition]]); সেন্টার প্রোফাইল মেনু থেকে খোলে
        'reports' => [
            // ⭐ স্থায়ী সম্পদের কাগজ — নিবন্ধন, অবচয়, চলাচল, খাতা বনাম কর (স্থায়ী সম্পদ ধাপ ৫)
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_register', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-register'], 'permission' => 'accounts.report'],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_schedule', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-depreciation'], 'permission' => 'accounts.report'],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_movement', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-movement'], 'permission' => 'accounts.report',
                'center_only' => true],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_nbv', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-nbv'], 'permission' => 'accounts.report',
                'center_only' => true],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_disposals', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-disposals'], 'permission' => 'accounts.report',
                'center_only' => true],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_fully_depreciated', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-fully-depreciated'], 'permission' => 'accounts.report',
                'center_only' => true],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_expiring', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-expiring'], 'permission' => 'accounts.report',
                'center_only' => true],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_variance', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-variance'], 'permission' => 'accounts.report',
                'center_only' => true],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_book_vs_tax', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-book-vs-tax'], 'permission' => 'accounts.report',
                'center_only' => true],
            ['from' => 'accounts', 'label' => 'accounts::menu.asset_maintenance', 'icon' => 'building', 'route' => 'accounts.report.show',
                'route_params' => ['slug' => 'asset-maintenance'], 'permission' => 'accounts.report',
                'center_only' => true],
        ],
    ],

    'moves_money' => [],
];
