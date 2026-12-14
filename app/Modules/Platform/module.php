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

    'nav' => ['section' => 'system', 'order' => 5],

    'depends_on' => [],

    'essential' => true,

    'menu' => [
        'transactions' => [
            ['label' => 'platform.companies', 'icon' => 'building-2', 'route' => 'platform.index', 'permission' => 'platform.view'],
            ['label' => 'platform.catalog', 'icon' => 'library', 'route' => 'platform.catalog.index', 'permission' => 'platform.view'],
        ],

        'settings' => [
            ['label' => 'platform.plans', 'icon' => 'credit-card', 'route' => 'platform.plan.index', 'permission' => 'platform.view'],
            ['label' => 'platform.staff', 'icon' => 'users', 'route' => 'platform.staff.index', 'permission' => 'platform.staff'],
        ],
    ],

    'permissions' => [],

    'role_templates' => [],

    'doc_types' => [],
    'drill_sources' => [],
    'settings' => [],
];
