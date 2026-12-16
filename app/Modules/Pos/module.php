<?php

declare(strict_types=1);

use App\Core\Engines\Print\PaperSize;
use App\Modules\MasterData\Support\PartyKinds;
use App\Modules\Pos\Models\BusinessKind;

$soon = fn (string $page): array => [
    'label' => 'pos::menu.'.$page,
    'icon' => 'list',
    'route' => 'pos.soon',
    'route_params' => ['page' => $page],
    'permission' => 'pos.view',
];

/*
 * ⭐ POS কাউন্টার ও শিল্প-প্যাক (মালিক, ৪ ডিসেম্বর ২০২৬: "আমরা একটা ফজ মডিউল করব … সব ফজ একই টাইপের হবে … ক্যাটাগরিটা আলাদা করে
 * ওপেন হবে"; পরিকল্পনা E:\ABOS\মালিকের-ফাইল\ABOS — POS কাউন্টার ও শিল্প-প্যাক · হালনাগাদ পরিকল্পনা)।
 *
 * একটা কাউন্টার ইঞ্জিন; প্রতিটা ব্যবসার চাহিদা "প্যাক" — ধরন আর তার ঘর সারিতে, কোম্পানি › শাখা › কাউন্টার স্তরে চালু।
 * ⓘ খাতা রাখে না: বিক্রি বিক্রয়ে, মাল মজুদে, টাকা হিসাবে — আজকের মতোই। এই ধাপ (১) কেবল প্যাক ইঞ্জিন; পর্দা আসবে নমুনায় মালিকের "ok"-এর পর।
 */
return [
    'code' => 'pos',

    // ⭐ সব জায়গায় "রিটেইল ম্যানেজমেন্ট" — ABOS, আদি, Managio (মালিক, ১৬ ডিসেম্বর ২০২৬)
    'name' => [
        'en' => 'Retail Management',
        'bn' => 'রিটেইল ম্যানেজমেন্ট',
    ],

    /*
     * ⭐ Managio-তে এই মডিউলই "রিটেইল ম্যানেজমেন্ট" — POS, পারচেজ, সাপ্লায়ার, কাস্টমার, রিপোর্ট এক পর্দায় (মালিক, ১২ ডিসেম্বর ২০২৬)।
     * ⓘ ABOS/আদিতে নাম "POS"-ই — ওখানে বাকিগুলো আলাদা মডিউল। কোড `pos` দুই জায়গাতেই এক ([[ModuleDefinition::editionName()]])।
     */
    'editions' => [
        'managio' => [
            'name' => [
                'en' => 'Retail Management',
                'bn' => 'রিটেইল ম্যানেজমেন্ট',
            ],

            /*
             * ⭐ রিটেইল ম্যানেজমেন্টের ৮ মেনু — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২ ok, E:\ABOS\মালিকের-ফাইল\রিটেইল-ম্যানেজমেন্ট-নমুনা-১২-ডিসেম্বর):
             * "এত মডিউলে এত মেনু বাড়াবো না" — প্রতিটা মেনু এক পর্দা, ভিতরে ট্যাব। যে পাতা অন্য মডিউলে আছে তা অতিথি সারি (`from`),
             * তাই অনুমতি আর সুইচ সেই মডিউলেরই — নতুন দরজা নয়। ⓘ নতুন পর্দা (ড্যাশবোর্ড, ক্রয় কাউন্টার, রিপোর্ট, সেটিং) তৈরি
             * হওয়ার সাথে সাথে সারিটা "শীঘ্রই"/পুরনো পাতা থেকে সেখানে সরে।
             */
            /*
             * ⭐ ভিতরের মেনু — মালিক, ১২ ডিসেম্বর ২০২৬ (ক্রয় কাউন্টারের নমুনা "ওকে"): পারচেজ, সাপ্লায়ার, পণ্য ও দাম চাপলে নিচে
             * ভিতরের সারিগুলো খোলে; একা সারির ভাগ (ড্যাশবোর্ড, POS, কাস্টমার, রিপোর্ট, সেটিং) সরাসরি সারি
             * ([[ModuleDefinition::editionNav()]])। ⓘ মাপ ও রং, দাম বদল — পর্দা তৈরি হলে এখানে আসবে।
             */
            'panel_sections' => ['dashboard', 'pos', 'buying', 'suppliers', 'customers', 'products', 'reports', 'settings'],
            'menu' => [
                'dashboard' => [['label' => 'pos::menu.dashboard', 'icon' => 'dashboard', 'route' => 'pos.dashboard', 'permission' => 'pos.view',
                    'section' => 'dashboard']],
                'transactions' => [
                    ['label' => 'pos::menu.pos', 'icon' => 'cash', 'route' => 'sales.pos.index', 'permission' => 'sales.pos',
                        'from' => 'sales', 'setting' => 'sales.screen_pos', 'section' => 'pos'],
                    // ⓘ আসল রিটেইল ক্রয় কাউন্টার (নমুনার পর্দা ২, [[DirectPurchaseController::counter()]]) — আগে সাধারণ সরাসরি ক্রয়ে যেত
                    ['label' => 'pos::menu.purchase_counter', 'icon' => 'purchase', 'route' => 'pos.purchase',
                        'permission' => 'pos.purchase', 'section' => 'buying'],
                    ['label' => 'pos::menu.purchase_list', 'icon' => 'list', 'route' => 'purchase.bill.index',
                        'permission' => 'purchase.bill.view', 'from' => 'purchase', 'section' => 'buying'],
                    ['label' => 'pos::menu.purchase_orders', 'icon' => 'receipt', 'route' => 'purchase.order.index',
                        'permission' => 'purchase.order.view', 'from' => 'purchase', 'section' => 'buying'],
                    ['label' => 'pos::menu.purchase_returns', 'icon' => 'swap', 'route' => 'purchase.return.index',
                        'permission' => 'purchase.return.view', 'from' => 'purchase', 'section' => 'buying'],
                    ['label' => 'pos::menu.supplier_payments', 'icon' => 'outbox', 'route' => 'purchase.payment.index',
                        'permission' => 'purchase.payment.view', 'from' => 'purchase', 'section' => 'suppliers'],
                ],
                'master' => [
                    ['label' => 'pos::menu.suppliers', 'icon' => 'supplier', 'route' => 'supplier.index', 'permission' => 'supplier.view',
                        'from' => 'supplier', 'section' => 'suppliers'],
                    // ⭐ ধরন ধরে তালিকা (মালিক, ১৬ ডিসেম্বর ২০২৬, [[PartyKinds]]) — কোম্পানিতে চালু ধরনগুলোই
                    ['label' => 'supplier::menu.kinds.VENDOR', 'icon' => 'supplier', 'route' => 'supplier.index', 'route_params' => ['kind' => 'VENDOR'],
                        'permission' => 'supplier.view', 'from' => 'supplier', 'section' => 'suppliers', 'shown_when' => [PartyKinds::class, 'isOn', ['VENDOR']]],
                    ['label' => 'supplier::menu.kinds.GENERAL', 'icon' => 'supplier', 'route' => 'supplier.service.index', 'route_params' => ['kind' => 'GENERAL'],
                        'permission' => 'supplier.view', 'from' => 'supplier', 'section' => 'suppliers', 'shown_when' => [PartyKinds::class, 'isOn', ['GENERAL']]],
                    ['label' => 'supplier::menu.kinds.INDIV', 'icon' => 'supplier', 'route' => 'supplier.service.index', 'route_params' => ['kind' => 'INDIV'],
                        'permission' => 'supplier.view', 'from' => 'supplier', 'section' => 'suppliers', 'shown_when' => [PartyKinds::class, 'isOn', ['INDIV']]],
                    ['label' => 'supplier::menu.kinds.SERVICE', 'icon' => 'supplier', 'route' => 'supplier.service.index', 'route_params' => ['kind' => 'SERVICE'],
                        'permission' => 'supplier.view', 'from' => 'supplier', 'section' => 'suppliers', 'shown_when' => [PartyKinds::class, 'isOn', ['SERVICE']]],
                    ['label' => 'supplier::menu.kinds.TRANSPORT', 'icon' => 'supplier', 'route' => 'supplier.service.index', 'route_params' => ['kind' => 'TRANSPORT'],
                        'permission' => 'supplier.view', 'from' => 'supplier', 'section' => 'suppliers', 'shown_when' => [PartyKinds::class, 'isOn', ['TRANSPORT']]],
                    ['label' => 'pos::menu.customers', 'icon' => 'customer', 'route' => 'customer.index', 'permission' => 'customer.view',
                        'from' => 'customer', 'section' => 'customers'],
                    // ⭐ ধরন ধরে তালিকা (মালিক, ১৬ ডিসেম্বর ২০২৬, [[PartyKinds]]) — কোম্পানিতে চালু ধরনগুলোই
                    ['label' => 'customer::menu.kinds.CONSUMER', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'CONSUMER'],
                        'permission' => 'customer.view', 'from' => 'customer', 'section' => 'customers', 'shown_when' => [PartyKinds::class, 'isOn', ['CONSUMER']]],
                    ['label' => 'customer::menu.kinds.CORP', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'CORP'],
                        'permission' => 'customer.view', 'from' => 'customer', 'section' => 'customers', 'shown_when' => [PartyKinds::class, 'isOn', ['CORP']]],
                    ['label' => 'customer::menu.kinds.WHOLEBUY', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'WHOLEBUY'],
                        'permission' => 'customer.view', 'from' => 'customer', 'section' => 'customers', 'shown_when' => [PartyKinds::class, 'isOn', ['WHOLEBUY']]],
                    ['label' => 'customer::menu.kinds.RETAIL', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'RETAIL'],
                        'permission' => 'customer.view', 'from' => 'customer', 'section' => 'customers', 'shown_when' => [PartyKinds::class, 'isOn', ['RETAIL']]],
                    ['label' => 'customer::menu.kinds.WHOLE', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'WHOLE'],
                        'permission' => 'customer.view', 'from' => 'customer', 'section' => 'customers', 'shown_when' => [PartyKinds::class, 'isOn', ['WHOLE']]],
                    ['label' => 'customer::menu.kinds.DISTRIB', 'icon' => 'customer', 'route' => 'customer.index', 'route_params' => ['kind' => 'DISTRIB'],
                        'permission' => 'customer.view', 'from' => 'customer', 'section' => 'customers', 'shown_when' => [PartyKinds::class, 'isOn', ['DISTRIB']]],
                    // ⭐ পয়েন্ট খাতা — কার কত পয়েন্ট, হাতে যোগ/বিয়োগ (মালিক, ১৫ ডিসেম্বর ২০২৬, পয়েন্ট-মেম্বারশিপের নমুনা "ওকে")
                    ['label' => 'pos::menu.points', 'icon' => 'wallet', 'route' => 'promotion.loyalty.index',
                        'permission' => 'promotion.loyalty', 'from' => 'promotion', 'section' => 'customers'],
                    ['label' => 'pos::menu.products', 'icon' => 'inventory', 'route' => 'inventory.product.index',
                        'permission' => 'inventory.product.view', 'from' => 'inventory', 'section' => 'products'],
                    ['label' => 'pos::menu.labels', 'icon' => 'printer', 'route' => 'inventory.label.index',
                        'permission' => 'inventory.product.view', 'from' => 'inventory', 'section' => 'products'],
                    // ⭐ গুদাম — নতুন গুদাম খোলা এখান থেকেই (মালিক, ১৫ ডিসেম্বর ২০২৬: "গোডাউন কোথায় খুলবে নতুন … Managio তে")
                    ['label' => 'pos::menu.warehouses', 'icon' => 'building', 'route' => 'inventory.warehouse.index',
                        'permission' => 'inventory.warehouse.view', 'from' => 'inventory', 'section' => 'products'],
                    ['label' => 'pos::menu.offers', 'icon' => 'star', 'route' => 'promotion.index',
                        'permission' => 'promotion.view', 'from' => 'promotion', 'section' => 'products'],
                    // ⭐ দাম বদল — মালিকের ok করা নমুনা (১২ ডিসেম্বর ২০২৬, [[PriceChangeController]]); তোলার পর্দাই খোলে, তাই তোলার চাবি
                    ['label' => 'pos::menu.price_change', 'icon' => 'swap', 'route' => 'sales.price_change.create',
                        'permission' => 'sales.price_change.create', 'from' => 'sales', 'section' => 'products'],
                ],
                'reports' => [
                    ['label' => 'pos::menu.supplier_dues', 'icon' => 'wallet', 'route' => 'supplier.report.show',
                        'route_params' => ['slug' => 'payable-list'], 'permission' => 'supplier.report', 'from' => 'supplier', 'section' => 'suppliers'],
                    ['label' => 'pos::menu.supplier_ageing', 'icon' => 'clock', 'route' => 'supplier.report.show',
                        'route_params' => ['slug' => 'ageing'], 'permission' => 'supplier.report', 'from' => 'supplier', 'section' => 'suppliers'],
                    ['label' => 'pos::menu.supplier_ledger', 'icon' => 'list', 'route' => 'accounts.report.show',
                        'route_params' => ['slug' => 'supplier-ledger'], 'permission' => 'accounts.report', 'from' => 'accounts', 'section' => 'suppliers'],
                    ['label' => 'pos::menu.reports', 'icon' => 'reports', 'route' => 'pos.reports', 'permission' => 'pos.view', 'section' => 'reports'],
                ],
                'settings' => [['label' => 'pos::menu.settings', 'icon' => 'settings', 'route' => 'pos.settings', 'permission' => 'pos.settings.manage',
                    'section' => 'settings']],
            ],
        ],
    ],

    'version' => '0.1.0',

    // ⓘ customer (রিটেইল ড্যাশবোর্ডের ক্রেতার কার্ড) আর purchase (রিটেইল ক্রয় কাউন্টার) — ১২ ডিসেম্বর ২০২৬
    'depends_on' => ['master_data', 'accounts', 'inventory', 'sales', 'customer', 'purchase'],

    // ⓘ বিক্রয়ের ভাগে, রেস্টুরেন্টের (৬০) আগে — POS আর রেস্টুরেন্ট একই কাউন্টার ইঞ্জিন ভাগ করে
    'nav' => ['section' => 'business', 'order' => 30],

    // ⭐ সেটিং বদলের চাবি এল সেটিং-এর পর্দার সাথে (১২ ডিসেম্বর ২০২৬, [[RetailSettingsController]]) — ডিফল্টে কেবল মালিক
    'permissions' => [
        'pos.view',
        'pos.settings.manage',
        // ⭐ রিটেইল ক্রয় কাউন্টার (নমুনার পর্দা ২, ১২ ডিসেম্বর ২০২৬) — সাথে ক্রয় বিল বানানোর অনুমতিও লাগে
        'pos.purchase',
    ],

    // ⓘ আপাতত "শীঘ্রই আসছে" — পরিকল্পনার ধাপ অনুযায়ী; আসল পর্দা এলে সারিটা সেখানে যায়
    'menu' => [
        'transactions' => [
            // ⛔ "কাউন্টার" আর "শিফট" আগে "শীঘ্রই আসছে" পাতায় যেত — মালিক, ১৩ ডিসেম্বর ২০২৬ রাত: "পজ কাউন্টারটা খুলতেছে না"।
            // ⭐ এখন আসল পর্দা — বিক্রয়ের কাউন্টার আর তার শিফট (রিটেইল ম্যানেজমেন্টের মেনুর মতোই, `from` => sales)
            // ⛔ নাম `pos::menu.counter`-ই থাকবে — বাঁয়ের মেনুর দল নাম ধরে বসে (resources/menu-look.php); "POS" নামে সারিটা দল
            //   না পেয়ে নিচে আলগা পড়ত (মালিক, ১৩ ডিসেম্বর ২০২৬ রাত: "একটা এক জায়গায় চলে গেছে")
            ['label' => 'pos::menu.counter', 'icon' => 'cash', 'route' => 'sales.pos.index', 'permission' => 'sales.pos',
                'from' => 'sales', 'setting' => 'sales.screen_pos'],
            // ⭐ রিটেইল ক্রয় কাউন্টার — আসল পর্দা (নমুনার পর্দা ২)
            ['label' => 'pos::menu.purchase_counter', 'icon' => 'list', 'route' => 'pos.purchase', 'permission' => 'pos.purchase'],
            ['label' => 'pos::menu.shift', 'icon' => 'clock', 'route' => 'sales.shift.index', 'permission' => 'sales.pos',
                'from' => 'sales', 'setting' => 'sales.screen_pos'],
        ],
        'settings' => [$soon('kinds'), ['label' => 'pos::menu.settings', 'icon' => 'settings', 'route' => 'pos.settings', 'permission' => 'pos.settings.manage']],
    ],

    /*
     * ⭐ কাউন্টারের টাকার সীমা — মালিকের ok করা নমুনার "পার্থক্যের সীমা ৳50" আর "ড্রয়ারে নগদের সীমা ৳50,000" ([[CounterDesk]])।
     * ⓘ আগে কেবল পড়া হত, ঘোষণা ছিল না — তাই কোম্পানি বদলাতেই পারত না (SettingsService::set() অঘোষিত চাবি নেয় না)।
     */
    'settings' => [
        /*
         * ⭐ কাউন্টারের রসিদের কাগজ — রিটেইল সেটিং (নমুনা ২, পর্দা ৬)। ⓘ আগে কাউন্টার সবসময় 80mm ধরে নিত; এখন দোকান বাছে
         * 58mm রোল, A5 বা A4। ⓘ সব POS সেটিং `owned_by` এই পর্দা — সেটিংসের পাতা আঁকে না, এক ঘর দুই পাতা থেকে বদলায় না।
         */
        ['key' => 'pos.receipt.paper', 'label' => 'pos::settings.receipt_paper', 'type' => 'choice',
            // ⭐ ছোট থেকে বড় সব রোল — ৩৮mm থেকে ১১২mm (মালিক, ১৩ ডিসেম্বর ২০২৬), তারপর A5 আর A4
            'options' => [...PaperSize::receiptRolls(), PaperSize::A5, PaperSize::A4],
            'default' => PaperSize::THERMAL_80, 'group' => 'receipt', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        /*
         * ⭐ বারকোড লেবেল — দোকানের নিজের ডিফল্ট (মালিক, ১২ ডিসেম্বর ২০২৬, নমুনা ২ পর্দা ৬ "সব ডিভাইসের সেটিং"): লেবেলের পাতা খুললে
         * এই কাগজ আর "দামসহ" আগে থেকে বাছা; ছাপার সময় বদলানো যায়। ⓘ ডিফল্ট A4 আর দাম ছাড়া — আগের লেবেল পাতা যেমন ছিল।
         */
        ['key' => 'pos.label.paper', 'label' => 'pos::settings.label_paper', 'type' => 'choice',
            // ⭐ সব স্টিকার মাপ — ১৫×১০mm থেকে ১০০×১৫০mm (মালিক, ১৩ ডিসেম্বর ২০২৬), তারপর A4 শীট আর একটানা রোল
            'options' => [...PaperSize::labelSizes(), PaperSize::A4, ...PaperSize::receiptRolls()],
            'default' => PaperSize::A4, 'group' => 'labels', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        /*
         * ⭐ ক্রেতার দিকের ডিসপ্লে (মালিক, ১২ ডিসেম্বর ২০২৬, নমুনা "ওকে") — "কেউ নেই" পর্দার খোলার সময় আর Wi-Fi, আর
         * "পরিশোধ শেষ" কত সেকেন্ড থাকবে। ⓘ ফাঁকা লেখা মানে সেই ঘর পর্দায় আসে না।
         */
        ['key' => 'pos.display.hours', 'label' => 'pos::settings.display_hours', 'type' => 'string', 'default' => '',
            'group' => 'display', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.display.wifi', 'label' => 'pos::settings.display_wifi', 'type' => 'string', 'default' => '',
            'group' => 'display', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.display.paid_seconds', 'label' => 'pos::settings.display_paid_seconds', 'type' => 'integer', 'default' => 15,
            'group' => 'display', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.label.price', 'label' => 'pos::settings.label_price', 'type' => 'boolean',
            'default' => false, 'group' => 'labels', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        [
            'key' => 'pos.shift.difference_limit',
            'label' => 'pos::settings.difference_limit',
            'type' => 'number',
            'default' => 50,
            'group' => 'limits', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where',
        ],
        [
            'key' => 'pos.shift.drawer_limit',
            'label' => 'pos::settings.drawer_limit',
            'type' => 'number',
            'default' => 50000,
            'group' => 'limits', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where',
        ],

        /*
         * ⭐ ওজনের মেশিনের বারকোড ([[ScaleBarcode]]) — দোকান ভেদে মেশিনের গড়ন বদলায়, তাই কোম্পানির সেটিং।
         * ডিফল্ট আন্তর্জাতিক সাধারণ রূপ: 2 + ৬ অঙ্ক পণ্যের কোড + ৫ অঙ্ক গ্রামে ওজন + যাচাই অঙ্ক (DIGI/Mettler)।
         */
        ['key' => 'pos.scale.prefix', 'label' => 'pos::settings.scale_prefix', 'type' => 'string', 'default' => '2', 'group' => 'scale', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.scale.code_digits', 'label' => 'pos::settings.scale_code_digits', 'type' => 'integer', 'default' => 6, 'group' => 'scale', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.scale.value', 'label' => 'pos::settings.scale_value', 'type' => 'select', 'options' => ['weight', 'price'],
            'option_label' => 'pos::settings.scale_value_is.', 'default' => 'weight', 'group' => 'scale', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        /*
         * ⭐ কাউন্টারের যন্ত্র — Web Serial (Chrome/Edge)। ডিফল্টে বন্ধ: যন্ত্র না থাকলে কিছু খোঁজে না, ওজন হাতে লেখা যায়।
         * ড্রয়ার খোলে রসিদ প্রিন্টারের ESC/POS কমান্ডে (ESC p 0 25 250); ওজন আসে মেশিনের পাঠানো লেখা থেকে।
         */
        ['key' => 'pos.drawer.port', 'label' => 'pos::settings.drawer_port', 'type' => 'select', 'options' => ['none', 'serial'],
            'option_label' => 'pos::settings.port_is.', 'default' => 'none', 'group' => 'devices', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.drawer.baud', 'label' => 'pos::settings.drawer_baud', 'type' => 'integer', 'default' => 9600, 'group' => 'devices', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.scale.port', 'label' => 'pos::settings.scale_port', 'type' => 'select', 'options' => ['none', 'serial'],
            'option_label' => 'pos::settings.port_is.', 'default' => 'none', 'group' => 'devices', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.scale.baud', 'label' => 'pos::settings.scale_baud', 'type' => 'integer', 'default' => 9600, 'group' => 'devices', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.scale.decimals', 'label' => 'pos::settings.scale_decimals', 'type' => 'integer', 'default' => 3, 'group' => 'scale', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
    ],

    // ব্যবসার ধরনের নাম দুবার নয় (বীজের ১০৪টা আর কোম্পানির নিজের যোগ করা ধরন একসাথে)
    'duplicates' => [
        ['model' => BusinessKind::class, 'name' => ['name_en', 'name_bn']],
    ],
];
