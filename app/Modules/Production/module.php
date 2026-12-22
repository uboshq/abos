<?php

declare(strict_types=1);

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

    'nav' => ['section' => 'business', 'order' => 72],

    'depends_on' => ['master_data', 'accounts', 'inventory'],

    'dashboard' => \App\Modules\Production\Dashboard\ProductionDashboard::class,

    /*
     * ⭐ ধাপ ২ (২২ ডিসেম্বর ২০২৬): তিনটা চাবি — দেখা, BOM সাজানো, আদেশ চালানো। প্রতিটা রুটে যাচাই হয় ([[Routes/web.php]]);
     *   আদেশের প্রতিটা ধাপ (ছাড়া, কাঁচামাল, গ্রহণ, বন্ধ, বাতিল) একই চাবির পেছনে — এক মেঝের লোকই পুরো আদেশ চালান।
     */
    'permissions' => [
        'production.view',
        'production.bom.manage',
        'production.order.manage',
    ],

    'role_templates' => [
        'Manager' => ['production.view', 'production.bom.manage', 'production.order.manage'],
        'Warehouse' => ['production.view', 'production.order.manage'],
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
            ['label' => 'production::menu.mrp', 'icon' => 'swap', 'route' => 'production.mrp.index', 'permission' => 'production.view'],
        ],
        'master' => [
            ['label' => 'production::menu.boms', 'icon' => 'book', 'route' => 'production.bom.index', 'permission' => 'production.view'],
            ['label' => 'production::menu.work_centers', 'icon' => 'settings', 'route' => 'production.workcenter.index', 'permission' => 'production.view'],
        ],
    ],

    'moves_money' => [],

    'doc_types' => [
        'PRD' => 'production::doc.order',
    ],
];
