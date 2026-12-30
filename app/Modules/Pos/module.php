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
$retail = [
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
        /*
         * ⭐ মালিক, ১৬ ডিসেম্বর ২০২৬: গ্রাহক, সরবরাহকারী, ক্রয় (তালিকা/অর্ডার/ফেরত/পেমেন্ট), পণ্য ও গুদাম — নিজ নিজ মডিউলে।
         *   রিটেইল ম্যানেজমেন্টে কেবল দোকানের কাজ: ড্যাশবোর্ড, বিক্রয় কাউন্টার, এক্সচেঞ্জ ও পুরাতন কেনা (এক পর্দা — শীঘ্রই),
         *   ক্রয় কাউন্টার (দোকানের, সরাসরি ক্রয়ের সঙ্গে আলাদা), শিফট, পয়েন্ট, অফার, দাম বদল, লেবেল, রিপোর্ট, সেটিং।
         */
        'panel_sections' => ['dashboard', 'pos', 'selling', 'buying', 'store_stock', 'shift', 'loyalty', 'pricing', 'omnichannel', 'compliance', 'control', 'staff', 'devices', 'reports', 'settings'],
        'menu' => [
            'dashboard' => [['label' => 'pos::menu.dashboard', 'icon' => 'dashboard', 'route' => 'pos.dashboard', 'permission' => 'pos.view',
                'section' => 'dashboard']],
            'transactions' => [
                // ⭐ "POS কাউন্টার খুলুন" — ভরাট বোতাম, নতুন ট্যাবে পুরো পর্দা (মালিক, ১৬ ডিসেম্বর ২০২৬: Odoo-র "Open Register"-এর মতো)
                ['label' => 'pos::menu.open_counter', 'icon' => 'cash', 'route' => 'sales.pos.index', 'route_params' => ['counter' => 1], 'permission' => 'sales.pos',
                    'from' => 'sales', 'setting' => 'sales.screen_pos', 'section' => 'pos', 'cta' => true,
                    // ⭐ কাউন্টারের ভেতরের দরজা — সেলস বন্ধ থাকলেও রিটেইলের কাউন্টার চলে (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৩)
                    'opens' => ['sales.pos.*', 'sales.print.invoice', 'sales.invoice.show', 'sales.doctor.quick'],
                    // ⛔ সুইচ বন্ধে কাউন্টারের সব দরজা বন্ধ (খোঁজা, গিফট কার্ড, খোলা) — সারিটা `counter=1` বলে দরজা কেবল ঐ হুবহু ঠিকানা
                    //   চিনত; উপসর্গটা আগে সেলস মেনুর "কাউন্টার" সারি বন্ধ করত, সেটা এক কাউন্টারে সরে গেছে (মালিক, ২৪ ডিসেম্বর ২০২৬;
                    //   [[RefuseSwitchedOffScreens]], ম্যাক রান oc2: SwitchedOffScreensTest, TheCounterLooksUpAGiftCardTest)
                    'also_closes' => ['sales.pos.']],
                // ⓘ আলাদা "বদল ও পুরাতন কেনা" সারি নেই — কাউন্টারের ভিতরেই বিক্রি/বদল/পুরাতন কেনা (মালিক, ১৮ ডিসেম্বর ২০২৬: "একই কাউন্টারে … ঠিক করো")
                /*
                 * ⭐ আন্তর্জাতিক রিটেইলের পূর্ণ মেনু (মালিক, ১৬ ডিসেম্বর ২০২৬: "আন্তর্জাতিক স্ট্যান্ডার্ড … যা যা লাগবে সব ঢোকাও") —
                 *   Lightspeed/Shopify POS/Square/LS Retail-এর মিল। পর্দা না আসা পর্যন্ত `planned` ("শীঘ্রই", নিভে থাকে)।
                 */
                ['label' => 'pos::menu.receipts', 'icon' => 'receipt', 'route' => 'pos.receipts', 'permission' => 'pos.view', 'section' => 'selling'],
                ['label' => 'pos::menu.returns', 'icon' => 'swap', 'route' => 'sales.return.index', 'permission' => 'sales.return.view', 'from' => 'sales', 'section' => 'selling'],
                ['label' => 'pos::menu.held_bills', 'icon' => 'clock', 'route' => 'pos.held_bills', 'permission' => 'pos.view', 'section' => 'selling'],
                ['label' => 'pos::menu.layaway', 'icon' => 'calendar', 'route' => 'pos.layaway', 'permission' => 'pos.view', 'section' => 'selling', 'setting' => 'pos.advance_screens'],
                ['label' => 'pos::menu.preorders', 'icon' => 'book', 'route' => 'pos.preorders', 'permission' => 'pos.view', 'section' => 'selling', 'setting' => 'pos.advance_screens'],
                ['label' => 'pos::menu.gift_cards', 'icon' => 'wallet', 'route' => 'pos.gift_cards', 'permission' => 'pos.view', 'section' => 'selling',
                    'shown_when' => [\App\Modules\Pos\Support\MoreRewards::class, 'on']],
                ['label' => 'pos::menu.store_credit', 'icon' => 'wallet', 'route' => 'pos.store_credit', 'permission' => 'pos.view', 'section' => 'selling'],
                ['label' => 'pos::menu.credit_sales', 'report_fold' => true, 'icon' => 'receipt', 'route' => 'customer.report.show', 'route_params' => ['slug' => 'ageing'], 'permission' => 'customer.report', 'from' => 'customer', 'section' => 'selling'],
                ['label' => 'pos::menu.installments', 'icon' => 'calendar', 'route' => 'pos.installments', 'permission' => 'pos.view', 'section' => 'selling', 'setting' => 'pos.device_screens'],
                ['label' => 'pos::menu.e_receipts', 'icon' => 'share', 'route' => 'pos.e_receipts', 'permission' => 'pos.view', 'section' => 'selling'],
                // ⭐ পুরনো পণ্যের বিক্রেতা — ফোন-গ্যাজেটের দোকানে (মালিক, ২৯ ডিসেম্বর ২০২৬; [[UsedSellerController]])
                ['label' => 'pos::menu.used_sellers', 'icon' => 'people', 'route' => 'sales.used_seller.index', 'permission' => 'sales.pos', 'from' => 'sales', 'section' => 'selling',
                    'shown_when' => [\App\Modules\Pos\Support\DeviceScreens::class, 'on']],
                // ⭐ ফার্মেসির ডাক্তারের তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬) — কেবল ফার্মেসি-ধরনের দোকানে
                ['label' => 'pos::menu.doctors', 'master_list' => true, 'icon' => 'list', 'route' => 'sales.doctor.index', 'permission' => 'sales.doctor.view', 'from' => 'sales', 'section' => 'selling',
                    'shown_when' => [\App\Modules\Sales\Models\Doctor::class, 'shownInMenu']],
                ['label' => 'pos::menu.serial_lookup', 'icon' => 'list', 'route' => 'inventory.serial.index', 'permission' => 'inventory.serial.view', 'from' => 'inventory', 'section' => 'selling',
                    'shown_when' => [\App\Modules\Pos\Support\DeviceScreens::class, 'on']],
                ['label' => 'pos::menu.warranty', 'icon' => 'check', 'route' => 'pos.warranty', 'permission' => 'pos.view', 'section' => 'selling', 'setting' => 'pos.device_screens'],
                // ⓘ দোকানের ক্রয় কাউন্টার ([[DirectPurchaseController::counter()]]) — ক্রয় মডিউলের সরাসরি ক্রয় থেকে আলাদা
                // ⭐ "সরাসরি ক্রয়" — মেনু তালিকা খোলে, তালিকার "+ নতুন" দোকানের পুরনো কাউন্টার (pos.purchase) (মালিক, ১৬ ডিসেম্বর ২০২৬)
                // ⭐ ক্রয় কাউন্টার (IMEI/সিরিয়াল সহ কেনা) রিটেইল মেনুতেই — মালিক, ১৮ ডিসেম্বর ২০২৬: "counter purches dite bolechilam"
                ['label' => 'pos::menu.purchase_counter', 'icon' => 'purchase', 'route' => 'pos.purchase', 'permission' => 'pos.purchase', 'section' => 'buying',
                    'shown_when' => [\App\Core\Support\Edition::class, 'is', ['managio']]],
                ['label' => 'purchase::menu.store_direct', 'icon' => 'purchase', 'route' => 'purchase.bill.index', 'route_params' => ['channel' => 'store_counter'],
                    'permission' => 'purchase.bill.view', 'from' => 'purchase', 'section' => 'buying',
                    'shown_when' => [\App\Core\Support\Edition::class, 'is', ['managio']]],
                ['label' => 'pos::menu.shift', 'icon' => 'clock', 'route' => 'sales.shift.index', 'permission' => 'sales.pos',
                    'from' => 'sales', 'setting' => 'sales.screen_pos', 'section' => 'shift'],
                ['label' => 'pos::menu.cash_in_out', 'icon' => 'cash', 'route' => 'pos.cash_in_out', 'permission' => 'pos.view', 'section' => 'shift'],
                // ⭐ কার্ড ও বিকাশের টাকা মেলানো — clearing থেকে ব্যাংকে (CO, ২১ ডিসেম্বর ২০২৬; [[CardSettle]]); কমার্স বন্ধেও চলে
                ['label' => 'pos::menu.card_settle', 'icon' => 'wallet', 'route' => 'pos.card_settle', 'permission' => 'pos.card_settle', 'section' => 'shift',
                    'shown_when' => [\App\Modules\Pos\Support\CardSettle::class, 'shown']],
                ['label' => 'pos::menu.stock_count', 'icon' => 'list', 'route' => 'inventory.count.index', 'permission' => 'inventory.count.view', 'from' => 'inventory', 'section' => 'store_stock'],
                ['label' => 'pos::menu.stock_transfer', 'icon' => 'swap', 'route' => 'inventory.transfer.index', 'permission' => 'inventory.transfer.view', 'from' => 'inventory', 'section' => 'store_stock'],
                ['label' => 'pos::menu.reorder', 'icon' => 'inventory', 'route' => 'pos.reorder', 'permission' => 'pos.view', 'section' => 'store_stock'],
            ],
            'master' => [
                // ⭐ পয়েন্ট খাতা (মালিক, ১৫ ডিসেম্বর ২০২৬, পয়েন্ট-মেম্বারশিপের নমুনা "ওকে")
                ['label' => 'pos::menu.points', 'icon' => 'wallet', 'route' => 'promotion.loyalty.index',
                    'permission' => 'promotion.loyalty', 'from' => 'promotion', 'section' => 'loyalty'],
                ['label' => 'pos::menu.offers', 'icon' => 'star', 'route' => 'promotion.index',
                    'permission' => 'promotion.view', 'from' => 'promotion', 'section' => 'loyalty'],
                ['label' => 'pos::menu.coupons', 'icon' => 'star', 'route' => 'promotion.coupon.index', 'permission' => 'promotion.coupon', 'from' => 'promotion', 'section' => 'loyalty'],
                /*
                 * ⭐ ছাঁটা পুরস্কারের ভাগ (Managio, মালিক ২০ ডিসেম্বর ২০২৬; [[MoreRewards]]) — অফার, কুপন, পয়েন্টের সাথে গিফট কার্ড আর
                 *   একটা রিপোর্ট। ⓘ কেবল "আরও পুরস্কার" বন্ধ থাকলে দেখায়, তাই ABOS/আদির মেনু আগের মতোই (গিফট কার্ড সেখানে বিক্রির ভাগে)।
                 */
                // ⓘ একই পর্দা, অন্য ভাগে (কেবল "আরও পুরস্কার" বন্ধ থাকলে) — নিজের সুইচ পেতে ছোট একটা `via` (পর্দা এটা পড়ে না);
                //   নইলে দুই সারির একই সুইচ হত (Mac run rt21x, ২১ ডিসেম্বর ২০২৬; [[EveryMenuRowHasItsOwnSwitchTest]])
                // ⓘ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): গিফট কার্ডের দ্বিতীয় সারি সরল — "বিক্রি" দলের সারিটাই থাকে
                ['label' => 'pos::menu.offer_report', 'report_fold' => true, 'icon' => 'reports', 'route' => 'promotion.report.show', 'route_params' => ['slug' => 'discounts'],
                    'permission' => 'promotion.report', 'from' => 'promotion', 'section' => 'loyalty', 'shown_when' => [\App\Modules\Pos\Support\MoreRewards::class, 'off'],
                    // ⓘ মেনু ছাঁটাই, নিয়ম ক: রিপোর্ট সেন্টারে থাকে, মেনুতে নয় (মালিক, ২২ ডিসেম্বর ২০২৬)
                    'center_only' => true],
                ['label' => 'pos::menu.memberships', 'master_list' => true, 'icon' => 'people', 'route' => 'pos.memberships', 'permission' => 'pos.view', 'section' => 'loyalty', 'needs_setting' => 'pos.more_rewards'],
                ['label' => 'pos::menu.gift_with_purchase', 'icon' => 'star', 'route' => 'promotion.gift.index', 'permission' => 'promotion.gift', 'from' => 'promotion', 'section' => 'loyalty',
                    'shown_when' => [\App\Modules\Pos\Support\MoreRewards::class, 'on']],
                ['label' => 'pos::menu.stamp_cards', 'master_list' => true, 'icon' => 'star', 'route' => 'pos.stamp_cards', 'permission' => 'pos.view', 'section' => 'loyalty', 'needs_setting' => 'pos.more_rewards'],
                ['label' => 'pos::menu.cashback', 'master_list' => true, 'icon' => 'wallet', 'route' => 'pos.cashback', 'permission' => 'pos.view', 'section' => 'loyalty', 'needs_setting' => 'pos.more_rewards'],
                ['label' => 'pos::menu.referrals', 'master_list' => true, 'icon' => 'people', 'route' => 'pos.referrals', 'permission' => 'pos.view', 'section' => 'loyalty', 'needs_setting' => 'pos.more_rewards'],
                ['label' => 'pos::menu.birthday_rewards', 'master_list' => true, 'icon' => 'calendar', 'route' => 'pos.birthday_rewards', 'permission' => 'pos.view', 'section' => 'loyalty', 'needs_setting' => 'pos.more_rewards'],
                ['label' => 'pos::menu.bundles', 'master_list' => true, 'icon' => 'inventory', 'route' => 'pos.bundles', 'permission' => 'pos.view', 'section' => 'loyalty', 'needs_setting' => 'pos.more_rewards'],
                ['label' => 'pos::menu.happy_hours', 'master_list' => true, 'icon' => 'clock', 'route' => 'pos.happy_hours', 'permission' => 'pos.view', 'section' => 'loyalty', 'needs_setting' => 'pos.more_rewards'],
                ['label' => 'pos::menu.special_discounts', 'master_list' => true, 'icon' => 'people', 'route' => 'pos.special_discounts', 'permission' => 'pos.view', 'section' => 'loyalty', 'needs_setting' => 'pos.more_rewards'],
                ['label' => 'pos::menu.feedback', 'icon' => 'star', 'route' => 'pos.feedback', 'permission' => 'pos.view', 'section' => 'loyalty', 'needs_setting' => 'pos.more_rewards'],
                // ⭐ দাম বদল — মালিকের ok করা নমুনা (১২ ডিসেম্বর ২০২৬, [[PriceChangeController]])
                // ⓘ মেনু ছাঁটাই, নিয়ম ক: "দাম বদল" বানানোর পাতা — এখন উপরের + বোতামে ([[config/create_menu.php]] price_change) আর দাম বদলের তালিকার "নতুন"-এ
                ['label' => 'pos::menu.labels', 'icon' => 'printer', 'route' => 'inventory.label.index',
                    'permission' => 'inventory.product.view', 'from' => 'inventory', 'section' => 'pricing'],
                ['label' => 'pos::menu.markdowns', 'master_list' => true, 'icon' => 'swap', 'route' => 'pos.markdowns', 'permission' => 'pos.view', 'section' => 'pricing'],
                ['label' => 'pos::menu.click_collect', 'icon' => 'inventory', 'route' => 'commerce.order.pickup', 'permission' => 'commerce.view', 'from' => 'commerce', 'section' => 'omnichannel'],
                ['label' => 'pos::menu.home_delivery', 'icon' => 'share', 'route' => 'commerce.order.delivery', 'permission' => 'commerce.view', 'from' => 'commerce', 'section' => 'omnichannel'],
                ['label' => 'pos::menu.online_orders', 'icon' => 'list', 'route' => 'commerce.order.index', 'permission' => 'commerce.view', 'from' => 'commerce', 'section' => 'omnichannel'],
                // ⓘ মেনু ছাঁটাই, নিয়ম ক: "অন্য শাখার মাল দেখে বিক্রি" — এখন + বোতামে (অনলাইন শপ চালু থাকলে; create_menu endless_aisle)
                ['label' => 'pos::menu.mushak_63', 'icon' => 'receipt', 'route' => 'pos.mushak_63', 'permission' => 'pos.view', 'section' => 'compliance'],
                ['label' => 'pos::menu.efd_link', 'icon' => 'printer', 'route' => 'pos.efd_link', 'permission' => 'pos.view', 'section' => 'compliance'],
                ['label' => 'pos::menu.tax_free', 'icon' => 'receipt', 'route' => 'pos.tax_free', 'permission' => 'pos.view', 'section' => 'compliance'],
                ['label' => 'pos::menu.void_audit', 'icon' => 'list', 'route' => 'pos.void_audit', 'permission' => 'pos.settings.manage', 'section' => 'control'],
                ['label' => 'pos::menu.manager_override', 'icon' => 'check', 'route' => 'pos.manager_override', 'permission' => 'pos.settings.manage', 'section' => 'control'],
                ['label' => 'pos::menu.cash_variance', 'icon' => 'cash', 'route' => 'pos.cash_variance', 'permission' => 'pos.settings.manage', 'section' => 'control'],
                ['label' => 'pos::menu.loss_prevention', 'icon' => 'list', 'route' => 'pos.loss_prevention', 'permission' => 'pos.settings.manage', 'section' => 'control'],
                ['label' => 'pos::menu.cashiers', 'master_list' => true, 'icon' => 'people', 'route' => 'pos.cashiers', 'permission' => 'pos.settings.manage', 'section' => 'staff'],
                ['label' => 'pos::menu.commission', 'icon' => 'wallet', 'route' => 'sales.commission.index', 'permission' => 'sales.commission.view', 'from' => 'sales', 'section' => 'staff'],
                ['label' => 'pos::menu.targets', 'icon' => 'star', 'route' => 'sales.target.index', 'permission' => 'sales.target.view', 'from' => 'sales', 'section' => 'staff'],
                ['label' => 'pos::menu.registers', 'master_list' => true, 'icon' => 'cash', 'route' => 'pos.registers', 'permission' => 'pos.view', 'section' => 'devices'],
                // ⓘ একই সেটিং-পাতা দুই সারিতে — যন্ত্রের সারি নিজের প্যারামিটারে, তাই নিজের সুইচ (fc22b: দুই সারি এক সুইচে)
                ['label' => 'pos::menu.hardware', 'icon' => 'printer', 'route' => 'pos.settings', 'route_params' => ['part' => 'devices'], 'permission' => 'pos.settings.manage', 'section' => 'devices'],
                ['label' => 'pos::menu.customer_display', 'icon' => 'dashboard', 'route' => 'pos.display', 'permission' => 'pos.view', 'section' => 'devices'],
            ],
            'reports' => [
                ['label' => 'pos::menu.reports', 'report_catalogue' => \App\Modules\Pos\Reports\RetailReportCatalogue::class, 'icon' => 'reports', 'route' => 'pos.reports', 'permission' => 'pos.view', 'section' => 'reports'],
            ],
            'settings' => [
                // ⭐ ব্যবসার ধরন আর EMI প্ল্যান — "শীঘ্রই" থেকে আসল পাতা (মালিক, ১৭ ডিসেম্বর ২০২৬)
                ['label' => 'pos::menu.kinds', 'icon' => 'list', 'route' => 'pos.kinds', 'permission' => 'pos.settings.manage', 'section' => 'settings'],
                ['label' => 'pos::menu.emi_plans', 'master_list' => true, 'icon' => 'wallet', 'route' => 'pos.emi_plans', 'permission' => 'pos.settings.manage', 'section' => 'settings', 'setting' => 'pos.device_screens'],
                ['label' => 'pos::menu.settings', 'icon' => 'settings', 'route' => 'pos.settings', 'permission' => 'pos.settings.manage',
                    'section' => 'settings'],
            ],
        ],
];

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
    /*
     * ⭐ মালিক, ১৬ ডিসেম্বর ২০২৬: "রিটেল ম্যানেজমেন্টে ক্লিক করলে … পজ কাউন্টার খুলে যায়" — ABOS/আদির পুরনো মেনুতে ড্যাশবোর্ড
     *   ছিল না, প্রথম সারি কাউন্টার। এখন দুই সংস্করণে একই পূর্ণ মেনু (প্রথমে ড্যাশবোর্ড); কেবল দোকানের "সরাসরি ক্রয়" Managio-তে।
     */
    'editions' => [
        'managio' => $retail,
        'abos' => $retail,
    ],

    'version' => '0.1.0',

    // ⓘ customer (রিটেইল ড্যাশবোর্ডের ক্রেতার কার্ড) আর purchase (রিটেইল ক্রয় কাউন্টার) — ১২ ডিসেম্বর ২০২৬
    // ⓘ promotion — সদস্যপদের স্তর আর খুচরার অফারের পর্দা Promotion-এর মডেলে দাঁড়ানো (fc20, BoundariesTest)
    'depends_on' => ['master_data', 'accounts', 'inventory', 'sales', 'customer', 'purchase', 'promotion'],

    // ⓘ বিক্রয়ের ভাগে, রেস্টুরেন্টের (৬০) আগে — POS আর রেস্টুরেন্ট একই কাউন্টার ইঞ্জিন ভাগ করে
    'nav' => ['section' => 'business', 'order' => 30],

    // ⭐ সেটিং বদলের চাবি এল সেটিং-এর পর্দার সাথে (১২ ডিসেম্বর ২০২৬, [[RetailSettingsController]]) — ডিফল্টে কেবল মালিক
    'permissions' => [
        'pos.view',
        'pos.settings.manage',
        // ⭐ রিটেইল ক্রয় কাউন্টার (নমুনার পর্দা ২, ১২ ডিসেম্বর ২০২৬) — সাথে ক্রয় বিল বানানোর অনুমতিও লাগে
        'pos.purchase',
        // ⭐ সদস্যপদের স্তর সাজানো আর হাতে বদল চাওয়া; EFD যন্ত্র সাজানো আর লগে হাতে নম্বর বসানো (১৭ ডিসেম্বর ২০২৬)
        'pos.membership.manage',
        'pos.efd.manage',
        // ⭐ পুরনো ব্যবস্থার গিফট কার্ড আমদানি — খাতায় খোলা জের (১৯ ডিসেম্বর ২০২৬; [[GiftCardOpeningImporter]])
        'pos.gift_card.import',
        // ⭐ কাউন্টারের কার্ড/MFS টাকা clearing থেকে ব্যাংকে — settlement কাগজ তোলা (২১ ডিসেম্বর ২০২৬; [[CardSettleController]])
        'pos.card_settle',
        // ⛔ কাউন্টারের তত্ত্বাবধায়ক-অনুমোদন — গাইডের বেশি দামে পুরনো ফোন, হাতে-লেখা কার্ড স্লিপ (২৩ ডিসেম্বর ২০২৬; [[CounterOverride]])
        'pos.override.approve',
    ],

    // ⓘ টাকা মেলানো হিসাবের কাজ — ম্যানেজার আর হিসাবরক্ষক; ক্যাশিয়ার নয় (যে টাকা নিল, সে-ই ব্যাংকে মেলায় না)
    'role_templates' => [
        'Manager' => ['pos.card_settle', 'pos.override.approve'],
        'Accountant' => ['pos.card_settle'],
    ],

    'imports' => [
        'pos_gift_cards' => \App\Modules\Pos\Imports\GiftCardOpeningImporter::class,
    ],

    // ⓘ আপাতত "শীঘ্রই আসছে" — পরিকল্পনার ধাপ অনুযায়ী; আসল পর্দা এলে সারিটা সেখানে যায়
    'menu' => [
        'transactions' => [
            // ⛔ "কাউন্টার" আর "শিফট" আগে "শীঘ্রই আসছে" পাতায় যেত — মালিক, ১৩ ডিসেম্বর ২০২৬ রাত: "পজ কাউন্টারটা খুলতেছে না"।
            // ⭐ এখন আসল পর্দা — বিক্রয়ের কাউন্টার আর তার শিফট (রিটেইল ম্যানেজমেন্টের মেনুর মতোই, `from` => sales)
            // ⛔ নাম `pos::menu.counter`-ই থাকবে — বাঁয়ের মেনুর দল নাম ধরে বসে (resources/menu-look.php); "POS" নামে সারিটা দল
            //   না পেয়ে নিচে আলগা পড়ত (মালিক, ১৩ ডিসেম্বর ২০২৬ রাত: "একটা এক জায়গায় চলে গেছে")
            ['label' => 'pos::menu.counter', 'icon' => 'cash', 'route' => 'sales.pos.index', 'route_params' => ['counter' => 1], 'permission' => 'sales.pos',
                'from' => 'sales', 'setting' => 'sales.screen_pos'],
            // ⭐ রিটেইল ক্রয় কাউন্টার — আসল পর্দা (নমুনার পর্দা ২)
            ['label' => 'pos::menu.purchase_counter', 'icon' => 'list', 'route' => 'pos.purchase', 'permission' => 'pos.purchase'],
            ['label' => 'pos::menu.shift', 'icon' => 'clock', 'route' => 'sales.shift.index', 'permission' => 'sales.pos',
                'from' => 'sales', 'setting' => 'sales.screen_pos'],
            // ⭐ ফার্মেসির ডাক্তারের তালিকা (মালিক, ১৮ ডিসেম্বর ২০২৬) — কেবল ফার্মেসি-ধরনের দোকানে
            ['label' => 'pos::menu.doctors', 'master_list' => true, 'icon' => 'list', 'route' => 'sales.doctor.index', 'permission' => 'sales.doctor.view', 'from' => 'sales',
                'shown_when' => [\App\Modules\Sales\Models\Doctor::class, 'shownInMenu']],
        ],
        'settings' => [['label' => 'pos::menu.kinds', 'icon' => 'list', 'route' => 'pos.kinds', 'permission' => 'pos.settings.manage'], ['label' => 'pos::menu.settings', 'icon' => 'settings', 'route' => 'pos.settings', 'permission' => 'pos.settings.manage']],
    ],

    /*
     * ⭐ কাউন্টারের টাকার সীমা — মালিকের ok করা নমুনার "পার্থক্যের সীমা ৳50" আর "ড্রয়ারে নগদের সীমা ৳50,000" ([[CounterDesk]])।
     * ⓘ আগে কেবল পড়া হত, ঘোষণা ছিল না — তাই কোম্পানি বদলাতেই পারত না (SettingsService::set() অঘোষিত চাবি নেয় না)।
     */
    'settings' => [
        /*
         * ⭐ the device-shop screens (IMEI / serial lookup, warranty, EMI plans, instalments) and the advance-sale screens (layaway,
         *   pre-orders) - on by default (no kind, old companies, live: as before); a business kind sets them from its counter kinds:
         *   device screens only where the counter sells devices, advance sales off in a restaurant
         *   ([[\App\Modules\SystemAdmin\Support\BusinessKindSetup]], CO 20 Dec 2026). The rows name them, so menu and door agree.
         */
        ['key' => 'pos.device_screens', 'label' => 'pos::settings.device_screens', 'type' => 'boolean', 'default' => true, 'group' => 'screens'],
        ['key' => 'pos.advance_screens', 'label' => 'pos::settings.advance_screens', 'type' => 'boolean', 'default' => true, 'group' => 'screens'],
        // ⭐ আরও পুরস্কার পদ্ধতি — Managio-তে বন্ধ, ভাগে পাঁচটা সারি (মালিক, ২০ ডিসেম্বর ২০২৬; [[MoreRewards]])
        ['key' => 'pos.more_rewards', 'label' => 'pos::settings.more_rewards', 'type' => 'boolean', 'default' => true /* ⭐ এক সফটওয়্যার, সব চালু (২২ ডিসেম্বর ২০২৬) */, 'group' => 'screens'],
        /*
         * ⭐ কাউন্টারের রসিদের কাগজ — রিটেইল সেটিং (নমুনা ২, পর্দা ৬)। ⓘ আগে কাউন্টার সবসময় 80mm ধরে নিত; এখন দোকান বাছে
         * 58mm রোল, A5 বা A4। ⓘ সব POS সেটিং `owned_by` এই পর্দা — সেটিংসের পাতা আঁকে না, এক ঘর দুই পাতা থেকে বদলায় না।
         */
        // ⭐ বিক্রির পর রসিদ নিজে থেকে ছাপা — বন্ধ করলে কেবল চাইলে ছাপে (৩০ ডিসেম্বর ২০২৬)
        ['key' => 'pos.receipt.auto', 'label' => 'pos::settings.receipt_auto', 'type' => 'boolean',
            'default' => true, 'group' => 'receipt', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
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
            // ⭐ ডিফল্ট 38×25 স্টিকার (মালিক, MRG, ২০ ডিসেম্বর ২০২৬ — আগে A4); A4 শীট বাছা যায়
            'default' => 'label-38x25', 'group' => 'labels', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        /*
         * ⭐ ক্রেতার দিকের ডিসপ্লে (মালিক, ১২ ডিসেম্বর ২০২৬, নমুনা "ওকে") — "কেউ নেই" পর্দার খোলার সময় আর Wi-Fi, আর
         * "পরিশোধ শেষ" কত সেকেন্ড থাকবে। ⓘ ফাঁকা লেখা মানে সেই ঘর পর্দায় আসে না।
         */
        // ⭐ কাউন্টারের বারে কোম্পানির লোগোর পেছনের রং — স্বচ্ছ/সাদা লোগো বারের সবুজে হারায় না (মালিক, ১৮ ডিসেম্বর ২০২৬ "Ok")
        ['key' => 'pos.logo.background', 'label' => 'pos::settings.logo_bg', 'type' => 'select', 'options' => ['white', 'dark', 'none'],
            'option_label' => 'pos::settings.logo_bg_is.', 'default' => 'white', 'group' => 'look', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        // ⭐ কাউন্টারের দুই বারের রং — "চেহারার মতো" (রূপের মূল রং, রূপ বদলালে বদলায়) বা "নিজের রং" (যেকোনো রং; কড়া রঙের সারি সাজেশনে)
        //   (মালিক, ১৮ ডিসেম্বর ২০২৬: "কড়া কড়া রং … সব ধরনের কালার … ওইখান থেকে এটা সিঙ্ক করে চেঞ্জ করা যায়")
        // ⭐ কাউন্টার খুললে কোন ধরনে — বিক্রি / এক্সচেঞ্জ / পুরনো কেনা; আলাদা কাউন্টারের বোতাম নয় (মালিক, ১৮ ডিসেম্বর ২০২৬ "পরামর্শ মতোই করো")
        //   ⓘ এক্সচেঞ্জ/কেনা কেবল যে কাউন্টারে পুরনো-মালের কাজ চালু ([[CounterFeatures]]); নাহলে বিক্রিতেই খোলে
        ['key' => 'pos.counter.start_mode', 'label' => 'pos::settings.start_mode', 'type' => 'select', 'options' => ['sale', 'swap', 'buy'],
            'option_label' => 'pos::settings.start_mode_is.', 'default' => 'sale', 'group' => 'look', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.bar.colour', 'label' => 'pos::settings.bar_colour', 'type' => 'string', 'default' => 'look',
            'group' => 'look', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.display.hours', 'label' => 'pos::settings.display_hours', 'type' => 'string', 'default' => '',
            'group' => 'display', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.display.wifi', 'label' => 'pos::settings.display_wifi', 'type' => 'string', 'default' => '',
            'group' => 'display', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.display.paid_seconds', 'label' => 'pos::settings.display_paid_seconds', 'type' => 'integer', 'default' => 15,
            'group' => 'display', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.label.price', 'label' => 'pos::settings.label_price', 'type' => 'boolean',
            'default' => false, 'group' => 'labels', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        /*
         * ⭐ লেবেলের কোড — বারকোড না QR (মালিক, ২০ ডিসেম্বর ২০২৬, সব কোম্পানির): লেবেলের পাতা খুললে এটাই বাছা; পাতায় বদলালে কেবল সেই
         * ছাপায় (ঠিকানার `code`), কোম্পানির সেটিং বদলায় এখান থেকেই। ⓘ QR-এর ভেতরে কেবল নম্বর — পণ্যের বারকোড/কোড বা পিসের IMEI/সিরিয়াল
         */
        ['key' => 'pos.label.code', 'label' => 'pos::settings.label_code', 'type' => 'choice', 'options' => ['barcode', 'qr'],
            'option_label' => 'pos::settings.label_code_', 'default' => 'barcode', 'group' => 'labels', 'owned_by' => 'pos.settings',
            'owned_where' => 'pos::settings.owned_where'],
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
        /*
         * ⭐ কাউন্টারের বিলে গিফট কার্ড (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[BillGiftCards]]) — পণ্যের কোড নিজে বসে (প্রথম দরকারে খোলা
         *   সেবা-পণ্য), কোনো পর্দায় দেখানো হয় না; মেয়াদ দিনে (০ = মেয়াদ নেই), রিটেইল সেটিংয়ে।
         */
        ['key' => 'pos.gift_card.product', 'label' => 'pos::settings.gift_product', 'type' => 'string', 'default' => '',
            'group' => 'gift', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.gift_card.valid_days', 'label' => 'pos::settings.gift_valid_days', 'type' => 'integer', 'default' => 0,
            'group' => 'gift', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
        ['key' => 'pos.scale.decimals', 'label' => 'pos::settings.scale_decimals', 'type' => 'integer', 'default' => 3, 'group' => 'scale', 'owned_by' => 'pos.settings', 'owned_where' => 'pos::settings.owned_where'],
    ],

    // ব্যবসার ধরনের নাম দুবার নয় (বীজের ১০৪টা আর কোম্পানির নিজের যোগ করা ধরন একসাথে)
    'duplicates' => [
        ['model' => BusinessKind::class, 'name' => ['name_en', 'name_bn']],
    ],

    /*
     * ⭐ EFD/SDC (NBR) — কাউন্টারের বিল পাকা হলেই যন্ত্রে, আর রসিদে যন্ত্রের নম্বর/QR (১৭ ডিসেম্বর ২০২৬; [[EfdLink]])।
     */
    'bindings' => [
        \App\Core\Contracts\ReceiptFiscalMark::class => \App\Modules\Pos\Services\EfdLink::class,
        \App\Core\Contracts\CounterKinds::class => \App\Modules\Pos\Services\PosCounterKinds::class,
        // ⭐ the platform's business kind turns the company's shop kinds on ([[CompanyShopKinds]], 20 Dec 2026)
        \App\Core\Contracts\ChoosesShopKinds::class => \App\Modules\Pos\Services\CompanyShopKinds::class,
        \App\Core\Contracts\CounterGiftCards::class => \App\Modules\Pos\Services\PosGiftCards::class,
        // ⭐ আগাম-ইঞ্জিনের এক-জায়গার হিসাবে গ্রাহকের কার্ডের জের ([[PosCustomerGiftCards]])
        \App\Core\Contracts\CustomerGiftCards::class => \App\Modules\Pos\Services\PosCustomerGiftCards::class,
        // ⭐ অনলাইন অর্ডারের গিফট কার্ড — কমার্স Pos চেনে না ([[PosOnlineGiftCards]])
        \App\Core\Contracts\OnlineGiftCards::class => \App\Modules\Pos\Services\PosOnlineGiftCards::class,
        // gift cards sold online by other modules from the buyer's advance (Beauty D5, 19 Dec 2026)
        \App\Core\Contracts\GiftCardIssuer::class => \App\Modules\Pos\Services\PosGiftCardIssuer::class,
    ],

    'listeners' => [
        \App\Modules\Sales\Events\InvoiceConfirmed::class => [\App\Modules\Pos\Listeners\SendTheBillToTheEfd::class,
            // ⭐ বিলে বেচা গিফট কার্ড (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[BillGiftCards]])
            \App\Modules\Pos\Listeners\IssueGiftCardsSoldOnTheBill::class],
        // ⭐ বিনামূল্যের গিফট কার্ডের শেষ সই ([[ApplyTheSignedFreeGiftCard]])
        \App\Core\Events\ApprovalDecided::class => [\App\Modules\Pos\Listeners\ApplyTheSignedFreeGiftCard::class],
    ],

    // ⭐ বিনামূল্যের গিফট কার্ড (প্রচার/ক্ষতিপূরণ) — সই লাগবে (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[GiftCardService::giveFree()]])
    'approvals' => [
        'gift_card_free' => 'pos::gift.free_approval_action',
    ],

    // ⛔ বিনামূল্যের গিফট কার্ড খাতায় দায় বসায় (ডেবিট 5300 / ক্রেডিট 2151) — একসাথে অনুমোদনে নয়, একটা একটা দেখে ([[BulkApproval::movesMoney()]])
    'moves_money' => ['gift_card_free'],
];
