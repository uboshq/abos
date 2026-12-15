<?php

declare(strict_types=1);

/**
 * ⭐ প্ল্যাটফর্ম ম্যানেজমেন্ট — নিজের মডিউল, রেল আর ⊞ তালিকায় (মালিক, ১৫ ডিসেম্বর ২০২৬: "প্ল্যাটফর্ম ম্যানেজমেন্ট নামে একটা
 * নতুন মডিউল হওয়ার কথা"; আগে কেবল প্রোফাইল মেনুর একটা সারি ছিল)।
 *
 * ⛔ সারির অনুমতি `platform.*` — Spatie-র অনুমতি নয়, তাই এখানে `permissions` খালি: ঘোষণা করলে কোম্পানির super_admin সব পেতেন।
 *   উত্তর কেবল `users.platform_role` থেকে ([[\App\Core\Platform\PlatformRole]], Gate::define — AppServiceProvider)।
 *   [[ModuleDefinition]] এই মডিউলকেই কেবল অঘোষিত `platform.*` চাবি নিতে দেয়।
 * ⓘ `essential` — দোকানের মডিউল-সুইচে ওঠে না ([[MenuSwitches::tree()]] বাদ দেয়), বন্ধও হয় না; দেখেন কেবল প্ল্যাটফর্মের কর্মী।
 */
return [
    'code' => 'platform',

    'name' => [
        'en' => 'Platform Management',
        'bn' => 'প্ল্যাটফর্ম ম্যানেজমেন্ট',
    ],

    'version' => '1.0.0',

    'nav' => ['section' => 'system', 'order' => 5,
        // ⭐ বাঁয়ের মেনু ছয় ভাগে (মালিক, ১৬ ডিসেম্বর ২০২৬: "এতগুলো মেনু … ছোট করে কয়েকটা গ্রুপে ভাগ করা"); উপরের মেনুও একই ভাগে
        'panel_sections' => ['home', 'companies', 'money', 'support', 'control', 'reports', 'settings'],
        'lone_rows_plain' => true],

    'depends_on' => [],

    'essential' => true,

    // ⭐ লাইন ক্রম — আপনার চূড়ান্ত পরিকল্পনা (Nexus ১০.২) ধরে, এই ধাপে যা বানানো (১৫ ডিসেম্বর ২০২৬)
    'menu' => [
        'dashboard' => [
            ['label' => 'platform.dashboard', 'icon' => 'dashboard', 'route' => 'platform.dashboard', 'section' => 'home', 'permission' => 'platform.view'],
        ],

        'transactions' => [
            ['label' => 'platform.companies', 'icon' => 'building', 'route' => 'platform.index', 'section' => 'companies', 'permission' => 'platform.view'],
            ['label' => 'platform.new_company', 'icon' => 'plus', 'route' => 'platform.company.create', 'section' => 'companies', 'permission' => 'platform.open'],
            ['label' => 'platform.subs.title', 'icon' => 'refresh', 'route' => 'platform.subscriptions.index', 'section' => 'companies', 'permission' => 'platform.view'],
            ['label' => 'platform.bill.title', 'icon' => 'receipt', 'route' => 'platform.billing.index', 'section' => 'money', 'permission' => 'platform.view'],
            ['label' => 'platform.ticket.title', 'icon' => 'receipt', 'route' => 'platform.tickets.index', 'section' => 'support', 'permission' => 'platform.view'],
            ['label' => 'platform.ann.title', 'icon' => 'globe', 'route' => 'platform.announcements.index', 'section' => 'support', 'permission' => 'platform.view'],
            ['label' => 'platform.catalog', 'icon' => 'book', 'route' => 'platform.catalog.index', 'section' => 'companies', 'permission' => 'platform.view'],
        ],

        'reports' => [
            ['label' => 'platform.activity.title', 'icon' => 'clock', 'route' => 'platform.activity.index', 'section' => 'control', 'permission' => 'platform.view'],
            ['label' => 'platform.rep.title', 'icon' => 'dashboard', 'route' => 'platform.reports', 'section' => 'reports', 'permission' => 'platform.view'],
            ['label' => 'platform.health.title', 'icon' => 'dashboard', 'route' => 'platform.health', 'section' => 'reports', 'permission' => 'platform.view'],
        ],

        'settings' => [
            ['label' => 'platform.plans', 'icon' => 'card', 'route' => 'platform.plan.index', 'section' => 'companies', 'permission' => 'platform.view'],
            ['label' => 'platform.staff', 'icon' => 'people', 'route' => 'platform.staff.index', 'section' => 'control', 'permission' => 'platform.staff'],
            ['label' => 'platform.feat.title', 'icon' => 'grid', 'route' => 'platform.features.index', 'section' => 'companies', 'permission' => 'platform.view'],
            ['label' => 'platform.two.title', 'icon' => 'people', 'route' => 'platform.approvals.index', 'section' => 'control', 'permission' => 'platform.view'],
            ['label' => 'platform.coupon.title', 'icon' => 'card', 'route' => 'platform.coupons.index', 'section' => 'money', 'permission' => 'platform.view'],
            ['label' => 'platform.legal.title', 'icon' => 'book', 'route' => 'platform.legal.index', 'section' => 'control', 'permission' => 'platform.view'],
            ['label' => 'platform.settings.title', 'icon' => 'edit', 'route' => 'platform.settings.edit', 'section' => 'settings', 'permission' => 'platform.plans'],
            // ⭐ গোটা ব্যবস্থার রূপ আর ব্যাকআপ — সিস্টেম অ্যাডমিন থেকে সরে এল (১৬ ডিসেম্বর ২০২৬; [[PlatformOwnsThisPage]])
            ['label' => 'core.look.title', 'icon' => 'palette', 'route' => 'system_admin.look.index', 'section' => 'settings', 'permission' => 'platform.shape'],
            ['label' => 'backup::menu.backups', 'icon' => 'download', 'route' => 'backup.index', 'section' => 'settings', 'permission' => 'platform.shape'],
        ],
    ],

    'permissions' => [],

    'role_templates' => [],

    'doc_types' => [],
    'drill_sources' => [],
    'settings' => [],
];
