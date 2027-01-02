<?php

declare(strict_types=1);

/**
 * ডিজিটাল কমার্স — অনলাইন দোকান, ধাপ D1: ভিত (মালিকের OK, ১৬ ডিসেম্বর ২০২৬)।
 *
 * পরিকল্পনা: মালিকের-ফাইল/CRM-ও-ডিজিটাল-কমার্স-পরিকল্পনা-১১-ডিসেম্বর · মিলানো: মালিকের-ফাইল/কমার্স-মিলানো-১৬-ডিসেম্বর
 * (NEXUS-এর সাথে, আর Shopify Plus, Adobe Commerce, BigCommerce-এর সাথে)।
 * সূত্র: NEXUS digital-commerce (dc_storefronts …)। নিয়মগুলো PHP-তে নতুন করে লেখা, কোড কপি করা হয়নি।
 *
 * ⛔ মালিকের শর্ত (১৬ ডিসেম্বর): আলাদা পণ্য, তিনভাবে চলে — শুধু কমার্স, কমার্স+CRM, পুরো ABOS — আর ইঞ্জিন একটাই।
 * পণ্য, দাম, মজুদ, অর্ডার, বিল, অফার, কুপন, পয়েন্ট, ডেলিভারি আর গ্রাহক এখানে নতুন করে লেখা হয় না।
 * শুধু কমার্সের সংস্করণে সেগুলোর পর্দা এই মডিউলের মেনুতে অতিথি সারি হয়ে আসে (ধার দেওয়া দরজা,
 * [[RefuseSwitchedOffScreens::lentByAModuleThatIsOn()]])।
 *
 * ⓘ মেনু আর অনুমতি আসবে পর্দার সাথে: প্রতিটা পর্দা আগে নমুনা, তারপর মালিকের OK, তারপর কোড।
 */
return [
    'code' => 'commerce',

    'name' => [
        'en' => 'Digital Commerce',
        'bn' => 'ডিজিটাল কমার্স',
    ],

    'version' => '0.1.0',

    'nav' => ['section' => 'business', 'order' => 35],

    'depends_on' => ['master_data', 'inventory', 'sales', 'customer'],

    /*
     * ⭐ D1 মেনু (নমুনায় মালিকের "ok", ১৬ ডিসেম্বর ২০২৬)। নিজের পর্দা: দোকান, অনলাইন পণ্য।
     * ⓘ বাকি সারি ধার-নেওয়া (`from`) — রুট আর চাবি আসল মডিউলের; `opens` = সেই পাতার ভেতরের পাতা
     *    (নতুন/বদল/দেখা), "শুধু কমার্স" সংস্করণে সারির সাথেই খোলে ([[ModuleDefinition]] যাচাই করে)।
     * ⓘ D2 (18 Dec 2026): অনলাইন অর্ডার — কমার্সের খোলস, ভেতরে ABOS-এর বিক্রয় আদেশ।
     */
    'menu' => [
        'master' => [
            ['label' => 'commerce::menu.shops', 'master_list' => true, 'icon' => 'building', 'route' => 'commerce.shop.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.online_products', 'master_list' => true, 'icon' => 'list', 'route' => 'commerce.listing.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.listing_import', 'icon' => 'share', 'route' => 'commerce.listing.import', 'permission' => 'commerce.listing.manage'],
            // ⭐ E3 — কিট
            ['label' => 'commerce::menu.bundles', 'master_list' => true, 'icon' => 'inventory', 'route' => 'commerce.bundle.index', 'permission' => 'commerce.view'],
            ['from' => 'inventory', 'label' => 'commerce::menu.products', 'icon' => 'inventory', 'route' => 'inventory.product.index',
                'permission' => 'inventory.product.view', 'opens' => ['inventory.product.*']],
            ['from' => 'master_data', 'label' => 'commerce::menu.categories', 'icon' => 'list', 'route' => 'master_data.product_category.index',
                'permission' => 'master_data.view', 'opens' => ['master_data.product_category.*']],
            ['from' => 'master_data', 'label' => 'commerce::menu.brands', 'icon' => 'star', 'route' => 'master_data.brand.index',
                'permission' => 'master_data.view', 'opens' => ['master_data.brand.*']],
            // ⭐ D6 মাল্টি-কারেন্সি — মুদ্রা আর হার মাস্টার ডেটার নিজের পর্দায়
            ['from' => 'master_data', 'label' => 'commerce::menu.currencies', 'icon' => 'cash', 'route' => 'master_data.currency.index',
                'permission' => 'master_data.view', 'setting' => 'master_data.multi_currency_enabled', 'opens' => ['master_data.currency.*']],
            ['from' => 'master_data', 'label' => 'commerce::menu.price_lists', 'icon' => 'receipt', 'route' => 'master_data.price_list.index',
                'permission' => 'master_data.view', 'opens' => ['master_data.price_list.*']],
            ['from' => 'inventory', 'label' => 'commerce::menu.stock', 'icon' => 'inventory', 'route' => 'inventory.stock.index',
                'permission' => 'inventory.stock.view'],
        ],
        'transactions' => [
            // ⭐ D2 (18 Dec 2026) — অনলাইন অর্ডার; প্রতিটা অর্ডার আসলে বিক্রয় আদেশ (source = online), [[OnlineOrders]]
            ['label' => 'commerce::menu.orders', 'icon' => 'transactions', 'route' => 'commerce.order.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.pickup', 'icon' => 'handover', 'route' => 'commerce.order.pickup', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.delivery', 'icon' => 'truck', 'route' => 'commerce.order.delivery', 'permission' => 'commerce.view'],
            // ⭐ D3-২ — অনলাইনে নেওয়া টাকা, ফেরত, settlement মিলানো
            ['label' => 'commerce::menu.payments', 'icon' => 'wallet', 'route' => 'commerce.payment.index', 'permission' => 'commerce.view'],
            // ⭐ D4 (20 Dec 2026) — কুরিয়ারের পার্সেল, ধাপ আর কুরিয়ারের কাছে পড়ে থাকা COD
            ['label' => 'commerce::menu.shipments', 'icon' => 'truck', 'route' => 'commerce.shipment.index', 'permission' => 'commerce.view'],
            // ⭐ D5ক (21 Dec 2026) — অনলাইন ফেরত (RMA)
            // ⭐ গ্যাপ ৪৯ — ছেড়ে যাওয়া চেকআউট (Shopify abandoned checkouts)
            ['label' => 'commerce::menu.abandoned', 'icon' => 'receipt', 'route' => 'commerce.abandoned.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.returns', 'icon' => 'receipt', 'route' => 'commerce.return.index', 'permission' => 'commerce.view'],
            // ⭐ D5ঙ (24 Dec 2026) — সাবস্ক্রিপশন (নিয়মিত অর্ডার)
            // ⭐ D5চ (24 Dec 2026) — ফ্ল্যাশ সেল
            ['label' => 'commerce::menu.flash_sales', 'master_list' => true, 'icon' => 'star', 'route' => 'commerce.flash.index', 'permission' => 'commerce.view'],
            // ⭐ ফ্রি ডেলিভারির নিয়ম (সই হয়ে চালু)
            ['label' => 'commerce::menu.free_delivery', 'master_list' => true, 'icon' => 'truck', 'route' => 'commerce.free_delivery.index', 'permission' => 'commerce.view'],
            // ⭐ D5ছ (25 Dec 2026) — রেফারাল
            ['label' => 'commerce::menu.referrals', 'icon' => 'customer', 'route' => 'commerce.referral.index', 'permission' => 'commerce.view'],
            // ⭐ D6ঘ (28 Dec 2026) — Daraz/Shopify/WooCommerce জোড়া
            ['label' => 'commerce::menu.marketplaces', 'icon' => 'globe', 'route' => 'commerce.marketplace.index', 'permission' => 'commerce.view'],
            // ⭐ D6 Flow (29 Dec 2026) — স্বয়ংক্রিয় নিয়ম
            // ⭐ D6 A/B (30 Dec 2026) — দোকানের পাতার দুই রূপ
            ['label' => 'commerce::menu.experiments', 'icon' => 'columns', 'route' => 'commerce.experiment.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.flows', 'icon' => 'refresh', 'route' => 'commerce.flow.index', 'permission' => 'commerce.view'],
            // ⭐ D7 (29 Dec 2026) — কুইক কমার্স: তোলার সারি আর রাইডার; হাব/রাইডার/পাওনা
            ['label' => 'commerce::menu.quick', 'icon' => 'clock', 'route' => 'commerce.quick.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.quick_setup', 'master_list' => true, 'icon' => 'settings', 'route' => 'commerce.quick.setup', 'permission' => 'commerce.quick.manage'],
            ['label' => 'commerce::menu.quick_pay', 'icon' => 'cash', 'route' => 'commerce.quick.pay', 'permission' => 'commerce.quick.manage'],
            // ⭐ D6ঙ (28 Dec 2026) — রিপোর্ট আর লাইভ ভিউ
            // ⭐ E2 — দোকান থেকে চাওয়া দর
            ['label' => 'commerce::menu.quotes', 'icon' => 'book', 'route' => 'commerce.quote.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.reports', 'report_fold' => true, 'icon' => 'reports', 'route' => 'commerce.report.index', 'permission' => 'commerce.view'],
            // ⭐ D6ক (26 Dec 2026) — রিভিউ ও রেটিং
            ['label' => 'commerce::menu.reviews', 'icon' => 'chat', 'route' => 'commerce.review.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.pages', 'master_list' => true, 'icon' => 'book', 'route' => 'commerce.content.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.trade_people', 'icon' => 'people', 'route' => 'commerce.trade.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.trade_catalogs', 'master_list' => true, 'icon' => 'book', 'route' => 'commerce.trade_catalog.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.search_words', 'master_list' => true, 'icon' => 'book', 'route' => 'commerce.search_word.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.pick_list', 'icon' => 'receipt', 'route' => 'commerce.order.pick_list', 'permission' => 'commerce.order.manage'],
            ['label' => 'commerce::menu.order_export', 'icon' => 'share', 'route' => 'commerce.order.export', 'permission' => 'commerce.order.manage'],
            ['label' => 'commerce::menu.shop_pauses', 'icon' => 'calendar', 'route' => 'commerce.shop_pause.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.shop_notices', 'icon' => 'inbox', 'route' => 'commerce.shop_notice.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.cod_blocks', 'icon' => 'lock', 'route' => 'commerce.cod_block.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.questions', 'icon' => 'chat', 'route' => 'commerce.question.index', 'permission' => 'commerce.view'],
            ['label' => 'commerce::menu.subscriptions', 'icon' => 'calendar', 'route' => 'commerce.subscription.index', 'permission' => 'commerce.view'],
            // ⓘ অন্য শাখার মজুদে বিক্রি — মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): এখন উপরের + বোতামে ([[config/create_menu.php]] 'endless_aisle')
            ['from' => 'customer', 'label' => 'commerce::menu.customers', 'icon' => 'customer', 'route' => 'customer.index',
                'permission' => 'customer.view', 'opens' => ['customer.create', 'customer.store', 'customer.show', 'customer.edit', 'customer.update']],
            ['from' => 'promotion', 'label' => 'commerce::menu.coupons', 'icon' => 'receipt', 'route' => 'promotion.coupon.index',
                'permission' => 'promotion.coupon', 'opens' => ['promotion.coupon.*']],
            ['from' => 'promotion', 'label' => 'commerce::menu.points', 'icon' => 'wallet', 'route' => 'promotion.loyalty.index',
                'permission' => 'promotion.loyalty', 'opens' => ['promotion.loyalty.*']],
        ],
    ],

    /*
     * ⛔ মালিকের আদেশ, 17 Dec 2026: ডিফল্টে চালু (ABOS/Adi), কেবল Managio-তে ডিফল্টে বন্ধ
     *    (`.env` ABOS_EDITION=managio)। কন্ট্রোল প্যানেল বা Platform Admin থেকে যেকোনো কোম্পানিতে বদলানো যায়।
     *    ডাটায় কিছু লেখা হয় না — কেবল ঘোষিত ডিফল্ট (Sales-এর edition-ডিফল্টের ছাঁচ; [[SettingsService::get()]]-এ
     *    ঘোষিত ডিফল্টই উত্তর দেয়)।
     */
    'settings' => [
        // whether the sample shop is in ([[CommerceDemoSeeder::MARK]]) - only `commerce:demo` writes it, never a box on the settings page
        ['key' => 'commerce.demo_seeded_at', 'label' => 'commerce::settings.demo_seeded_at', 'type' => 'string', 'default' => '', 'group' => 'limits',
            'owned_by' => 'artisan:commerce:demo', 'owned_where' => 'commerce::settings.demo_seeded_where'],
        // whether the sample shop's second batch is in ([[CommerceDemoExtras::MARK]]) - the same: only `commerce:demo` writes it
        ['key' => 'commerce.demo_extras_at', 'label' => 'commerce::settings.demo_extras_at', 'type' => 'string', 'default' => '', 'group' => 'limits',
            'owned_by' => 'artisan:commerce:demo', 'owned_where' => 'commerce::settings.demo_seeded_where'],
        // and its third batch ([[CommerceDemoBuyers::MARK]]) - the buyer-side screens; only `commerce:demo` writes it
        ['key' => 'commerce.demo_buyers_at', 'label' => 'commerce::settings.demo_buyers_at', 'type' => 'string', 'default' => '', 'group' => 'limits',
            'owned_by' => 'artisan:commerce:demo', 'owned_where' => 'commerce::settings.demo_seeded_where'],
        [
            'key' => 'commerce.enabled',
            'label' => 'commerce::settings.enabled',
            'type' => 'boolean',
            'default' => true, // ⭐ এক সফটওয়্যার, সবখানে সব চালু — কেবল কোনো কোম্পানির নিজের সুইচ বন্ধ করে (মালিক, ২২ ডিসেম্বর ২০২৬)
            'group' => 'screens',
        ],
        /*
         * ⭐ অনলাইন অর্ডারে বাকির সীমা — মালিক চূড়ান্ত করেছেন ক (17 Dec 2026, CO মারফত): আগাম টাকায় দেখা হয় না,
         *    ক্যাশ অন ডেলিভারিতে হয়। খ = সবসময়, গ = কখনো না ([[OnlineOrders::limitSkipped()]])। ⛔ সীমা ঢিলা করে, তাই কেবল সুপার অ্যাডমিন।
         */
        [
            'key' => 'commerce.online_credit_rule',
            'super_admin_only' => true,
            'label' => 'commerce::settings.online_credit_rule',
            'type' => 'select',
            'options' => ['prepaid_free', 'always', 'never'],
            'option_label' => 'commerce::settings.credit_rule.',
            'default' => 'prepaid_free',
            'group' => 'limits',
        ],
        /*
         * ⭐ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (COD) — CO, 20 Dec 2026: নিয়ম ক বহাল, COD এখনো সীমায় মাপা হয়; কেবল ওয়েবে নতুন
         *    ক্রেতা বানানোর সময় তাঁর সীমা এই অঙ্কে বসে (পরে অফিস বদলাতে পারে, অডিটসহ) ([[WebBuyers::forPhone()]])।
         *    ⓘ ডিফল্ট 0 = আগের মতোই; ⛔ বাকি দেয়, তাই কেবল সুপার অ্যাডমিন।
         */
        [
            'key' => 'commerce.new_buyer_credit_limit',
            'super_admin_only' => true,
            'label' => 'commerce::settings.new_buyer_credit_limit',
            'type' => 'number',
            'default' => 0,
            'group' => 'limits',
        ],
        // ⭐ D5ক — হাতে পৌঁছানোর কত দিনের মধ্যে অনলাইন ফেরত চাওয়া যায়; 0 = অনলাইনে ফেরত চাওয়া বন্ধ ([[OnlineReturns::returnable()]])
        [
            'key' => 'commerce.return_days',
            'label' => 'commerce::settings.return_days',
            'type' => 'integer',
            'default' => 7,
            'group' => 'limits',
        ],
    ],

    /*
     * ⭐ ফেরতে সই — মালিকের নিয়ম "সব জায়গায় সই, কোম্পানির সুইচে চালু/বন্ধ" (CO, 17 Dec 2026)। ছক না বসানো পর্যন্ত ফেরত সরাসরি।
     *    শেষ সইয়ে [[ApplyTheSignedRefund]]; টাকা বাইরে যায়, তাই একসাথে সই নয় (`moves_money`)।
     */
    'approvals' => [
        'refund' => 'commerce::payment.refund_approval',
        // ⭐ D5চ — ফ্ল্যাশ সেল একটা ছাড়: মালিকের নিয়মে সই (ছক বন্ধ থাকলে সরাসরি চালু)
        'flash_sale' => 'commerce::flash.approval',
        // ⭐ ফ্রি ডেলিভারি একটা ছাড়: নিয়ম চালু বা অঙ্ক বদলে সই ([[FreeDelivery]])
        'free_delivery' => 'commerce::free_delivery.approval',
    ],

    'moves_money' => ['refund'],

    /*
     * ⭐ D4 (20 Dec 2026) — অনলাইন অর্ডারের জোনের ডেলিভারি চার্জ, বিক্রয় আদেশ থেকে বিল হলে Sales জিজ্ঞেস করে
     *    ([[OnlineOrderFreight]]); মডিউল না থাকলে কোরের খালি বাস্তবায়ন।
     */
    // ⭐ নকল-পাহারা — একই নামের দুটো দোকান নয় (sv23 লাল; DuplicationEngine)
    'duplicates' => [
        ['model' => \App\Modules\Commerce\Models\Storefront::class, 'name' => ['name_en', 'name_bn']],
        // ⓘ কিট (ba1, 20 Dec 2026) — একই নামের দুই কিট দোকানে গোলমাল করে
        ['model' => \App\Modules\Commerce\Models\Bundle::class, 'name' => ['name_en', 'name_bn']],
    ],

    'bindings' => [
        \App\Core\Contracts\SalesOrderFreight::class => \App\Modules\Commerce\Services\OnlineOrderFreight::class,
        // ⭐ দোকানের রাখা দর বিলের মান দাম (CO, 20 Dec 2026) — আদেশে হাতে বদলালে নয় ([[ShopAgreedRates]])
        \App\Core\Contracts\OrderLinePricedElsewhere::class => \App\Modules\Commerce\Services\ShopAgreedRates::class,
        // ⭐ গ্যাপ ২৯-এর রিভিউ — আটকানো অনলাইন অর্ডারের চালান/বিল নয়
        \App\Core\Contracts\SalesOrderHolds::class => \App\Modules\Commerce\Services\OnlineOrderSalesHolds::class,
        // the gateway engine lent to other modules (Beauty deposits and pay links, 19 Dec 2026)
        \App\Core\Contracts\OnlinePaymentGateways::class => \App\Modules\Commerce\Services\CommerceGatewaysForOthers::class,
        \App\Core\Contracts\OnlinePaymentRecheck::class => \App\Modules\Commerce\Services\CommerceGatewaysForOthers::class,
        // the courier engine lent to other modules (ordinary challans, 2 Jan 2027)
        \App\Core\Contracts\ParcelCouriers::class => \App\Modules\Commerce\Services\CommerceCouriersForOthers::class,
    ],

    'listeners' => [
        \App\Core\Events\ApprovalDecided::class => [
            \App\Modules\Commerce\Listeners\ApplyTheSignedRefund::class,
            \App\Modules\Commerce\Listeners\ApplyTheSignedFlashSale::class,
            \App\Modules\Commerce\Listeners\ApplyTheSignedFreeDelivery::class,
        ],
    ],

    // ⓘ অডিটের বাইরে — কারণ হুবহু EveryChangeableRowRemembersWhoChangedItTest-এর EXEMPT থেকে (দুই পাহারা একই তালিকা পড়ে)
    'audit_exempt' => [
        \App\Modules\Commerce\Models\Cart::class => 'ক্রেতার ফেলে যাওয়া কার্টের ছবি — প্রতি চেকআউটে নতুন করে লেখা; টাকা বা মাল নড়ে না, অর্ডার হলে অর্ডারটাই অডিটে',
        \App\Modules\Commerce\Models\WishlistShare::class => 'ক্রেতার পছন্দের তালিকা শেয়ারের লিংক — টোকেনটাই গোপন, অডিটে গেলে ফাঁস হত; লেখেন কেবল ক্রেতা নিজে',
        \App\Modules\Commerce\Models\BuyerCode::class => 'লগইনের এককালীন কোডের সারি — কেবল HMAC, ১০ মিনিট; সারিতেই কখন, কতবার চেষ্টা, কোন IP; অডিটে গেলে কোডের ছাপ ছড়াত',
        \App\Modules\Commerce\Models\FlowRun::class => 'নিয়ম চলার খাতা (কোন অর্ডারে কোন নিয়ম কখন) — কেবল যোগ হয়; নিয়ম নিজে অডিটে',
        \App\Modules\Commerce\Models\ShipmentEvent::class => 'কুরিয়ারের খবরের খাতা — কেবল যোগ হয়, বদলায় না; চালানের অবস্থা চালানের অডিটে',
    ],

    'permissions' => [
        'commerce.view',
        // ⓘ দোকান খোলা/বন্ধ, ঠিকানা, গুদাম, দামের তালিকা
        'commerce.shop.manage',
        // ⓘ কোন পণ্য অনলাইনে, কবে থেকে কবে, পণ্যের পাতা (শিরোনাম, বিবরণ, ছবি)
        'commerce.listing.manage',
        // ⓘ অনলাইন অর্ডার নেওয়া, তৈরি, হাতে দেওয়া, বাতিল (D2)
        'commerce.order.manage',
        // ⓘ অনলাইনে নেওয়া টাকা ফেরত (D3-২) — আলাদা, কারণ টাকা বাইরে যায়
        'commerce.payment.refund',
        // ⓘ গেটওয়ের settlement মিলিয়ে কাগজ তোলা (D3-২) — টাকা clearing থেকে ব্যাংকে যাওয়ার শুরু
        'commerce.payment.reconcile',
        // ⓘ কুরিয়ারে পার্সেল বুক, ধাপ জিজ্ঞেস, আংশিক পৌঁছানোয় তোলা টাকা লেখা (D4)
        'commerce.shipment.manage',
        // ⓘ অনলাইন ফেরত চাওয়া (ক্রেতার হয়ে), মানা/ফেরানো, মাল নেওয়া (D5ক)
        'commerce.return.manage',
        // ⓘ ফ্ল্যাশ সেল বানানো, সইয়ে পাঠানো, থামানো (D5চ) — ছাড়, তাই আলাদা
        'commerce.flash.manage',
        'commerce.free_delivery.manage',
        // ⓘ রিভিউ প্রকাশ, লুকানো, উত্তর (D6ক)
        'commerce.review.moderate',
        // ⓘ পণ্যের প্রশ্নের উত্তর দেওয়া, লুকানো (E8) — দোকানে দেখায়, তাই আলাদা
        'commerce.question.answer',
        // ⓘ হাব, রাইডার আর রাইডারের পাওনা (D7)
        'commerce.quick.manage',
        // ⓘ স্বয়ংক্রিয় নিয়ম বানানো/বদলানো (D6 Flow) — ক্রেতাকে SMS যায়, তাই আলাদা
        'commerce.flow.manage',
    ],

    /*
     * ⭐ "Commerce Manager" — একই নামের ভূমিকা প্রতিটা মডিউল নিজের চাবি দিয়ে গড়ে ([[RoleTemplateRegistry]] মেলায়):
     *    এখানে কমার্সের, Inventory/MasterData/Customer/Promotion-এর module.php-তে তাদের নিজের।
     */
    'role_templates' => [
        'Commerce Manager' => ['commerce.view', 'commerce.shop.manage', 'commerce.listing.manage', 'commerce.order.manage', 'commerce.payment.refund', 'commerce.payment.reconcile', 'commerce.shipment.manage', 'commerce.return.manage', 'commerce.flash.manage', 'commerce.free_delivery.manage', 'commerce.review.moderate', 'commerce.question.answer', 'commerce.quick.manage', 'commerce.flow.manage'],
        'Commerce Staff' => ['commerce.view', 'commerce.listing.manage', 'commerce.order.manage', 'commerce.shipment.manage'],
    ],

    // ⓘ এই দুই ভূমিকা কমার্সের নিজের — কেবল যে কোম্পানিতে কমার্স লাইসেন্সে আর চালু, সেখানেই বসে ([[PermissionSyncer]])
    'own_roles' => ['Commerce Manager', 'Commerce Staff'],

];
