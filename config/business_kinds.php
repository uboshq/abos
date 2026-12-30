<?php

declare(strict_types=1);

/*
 * ⭐ One list of business kinds (owner's order, 20 Dec 2026). The platform picks one when it opens a company, and the rest
 *   follows from here through [[\App\Modules\SystemAdmin\Support\BusinessKindSetup::apply()]]:
 *   - 'family'   - shop or depot. The "+" menu ([[config/create_menu.php]] 'lists') and the default customer/supplier kinds
 *                  follow it. null = the edition decides (Managio → shop, ABOS → depot).
 *   - 'modules'  - module codes switched on. Every other module that can be switched is switched off. null = every module on
 *                  (full access). A plan with its own module list still limits this.
 *   - 'pos'      - the counter's shop kinds ([[\App\Modules\Pos\Catalogue\KindCatalogue]] keys) switched on for the company.
 *                  The fields come with them, e.g. a mobile shop asks for the IMEI. null = left as they are.
 *   - 'seats'    - default number of users. Used only when neither the company nor its plan already names one; the platform
 *                  admin changes it later on the company page.
 *   - 'roles'    - roles the company starts with. A name from a module's role_templates takes that template; any other name
 *                  takes its permissions from 'made_roles' below. A role the company already has is never changed.
 *   - 'settings' - settings this kind starts with. Each key is declared in a module.php.
 *   - 'plus'     - extra "+" menu rows ([[config/create_menu.php]] 'rows') this kind adds.
 *   - 'offered'  - false = kept only so old companies still read (not in the picker).
 *
 * ⛔ Labels: platform.types.<key>, in both lang files. Role names: core.role.<name>.
 */

$shop = ['pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'approval', 'documents', 'notification', 'messaging', 'mail'];
$shopRoles = ['Manager', 'Counter', 'Warehouse', 'Accountant'];

// ⭐ beauty and wellness (owner's plan v3.0, 19 Dec 2026): the bill is held at the counter ("take the money at the counter"), so the
//   counter screen starts on - off, a new salon stuck on its first bill (demo DEMOSALON, CO 19 Dec 2026)
$beauty = ['beauty', 'pos', 'sales', 'customer', 'inventory', 'purchase', 'supplier', 'promotion', 'hr', 'approval', 'documents', 'notification', 'messaging', 'mail'];
$beautyRoles = ['Beauty Manager', 'Beauty Reception', 'Stylist / Therapist', 'Accountant'];
$beautySettings = ['sales.screen_pos' => true, 'inventory.lots_always' => false];

return [

    'kinds' => [
        'grocery' => ['family' => 'shop', 'modules' => $shop, 'pos' => ['supershop'], 'seats' => 5, 'roles' => $shopRoles,
            'settings' => ['inventory.lots_always' => false]],

        'electronics' => ['family' => 'shop', 'modules' => $shop, 'pos' => ['electronics'], 'seats' => 5, 'roles' => $shopRoles,
            'settings' => ['inventory.lots_always' => false]],

        'mobile' => ['family' => 'shop', 'modules' => $shop, 'pos' => ['mobile_phone'], 'seats' => 5, 'roles' => $shopRoles,
            'settings' => ['inventory.lots_always' => false]],

        'gadget_shop' => ['family' => 'shop', 'modules' => $shop, 'pos' => ['electronics', 'mobile_phone', 'computer_it'], 'seats' => 5,
            'roles' => $shopRoles, 'settings' => ['inventory.lots_always' => false]],

        'service_centre' => ['family' => 'shop', 'modules' => ['service', ...$shop], 'pos' => ['device_repair', 'mobile_phone', 'electronics'], 'seats' => 6,
            'roles' => ['Manager', 'Counter', 'Service Desk', 'Technician', 'Warehouse', 'Accountant'],
            'settings' => ['inventory.lots_always' => false], 'plus' => ['repair_job', 'repair_batch']],

        'pharmacy' => ['family' => 'shop', 'modules' => array_values(array_diff($shop, ['promotion'])), 'pos' => ['pharmacy'], 'seats' => 5,
            'roles' => $shopRoles, 'settings' => ['inventory.lots_always' => true, 'inventory.batch_enabled' => true, 'inventory.expiry_alert_days' => 90]],

        'cosmetics' => ['family' => 'shop', 'modules' => $shop, 'pos' => ['cosmetics'], 'seats' => 5, 'roles' => $shopRoles,
            'settings' => ['inventory.lots_always' => false, 'inventory.batch_enabled' => true]],

        // ⛔ 'sales' থাকে — POS কাউন্টার Sales-এর; বাদ দিলে টেবিলের বিল "কাউন্টারে অপেক্ষায়" থাকত, অথচ কাউন্টারই খোলে না (404),
        //   টাকা নেওয়ার কোনো জায়গা নেই (গভীর অডিট, ২১ ডিসেম্বর ২০২৬, ডেমো DEMOREST)। Sales-এর মেনু লুকানো থাকে (`sales.menu_hidden`, MRG-র মতো)।
        'restaurant' => ['family' => 'shop', 'modules' => ['restaurant', ...array_values(array_diff($shop, ['promotion']))], 'pos' => ['restaurant'],
            'seats' => 8, 'roles' => ['Manager', 'Counter', 'Waiter', 'Kitchen', 'Warehouse', 'Accountant'],
            'settings' => ['inventory.lots_always' => false, 'sales.menu_hidden' => true, 'sales.screen_pos' => true, 'purchase.part_restaurant' => true]],

        'salon' => ['family' => 'shop', 'modules' => $beauty, 'pos' => ['salon'], 'seats' => 6, 'roles' => $beautyRoles, 'settings' => $beautySettings, 'plus' => ['beauty_booking']],

        'wholesale' => ['family' => 'shop', 'modules' => ['credit_control', ...$shop], 'pos' => ['wholesale'], 'seats' => 8,
            'roles' => ['Manager', 'Counter', 'Warehouse', 'Accountant', 'Delivery'],
            // ⓘ a wholesaler delivers to shops on credit: it keeps the routes, schemes and shipments a depot has (CO, 20 Dec 2026)
            'settings' => ['inventory.lots_always' => true, 'customer.credit_limit_enabled' => true,
                'sales.distribution_screens' => true, 'sales.screen_shipments' => true]],

        'distributor' => ['family' => 'depot',
            'modules' => ['sales', 'customer', 'credit_control', 'promotion', 'purchase', 'supplier', 'inventory', 'finance', 'approval', 'hr',
                'sales_intel', 'documents', 'notification', 'messaging', 'mail', 'executive'],
            'pos' => null, 'seats' => 15, 'roles' => ['Manager', 'Accountant', 'Warehouse', 'Field Sales', 'Delivery'],
            'settings' => ['inventory.lots_always' => true, 'customer.credit_limit_enabled' => true]],

        // ⭐ কারখানা (মালিক, ২২ ডিসেম্বর ২০২৬: একটা ফ্যাক্টরির গ্রাহক পাকা) — ক্রয়ের ফ্যাক্টরি ভাগ চালু; উৎপাদন মডিউল (BOM, আদেশ — প্রোডাকশন স্যুট ধাপ ২) আর + বোতামে "নতুন উৎপাদন আদেশ"
        'factory' => ['family' => 'depot',
            'modules' => ['purchase', 'supplier', 'inventory', 'production', 'sales', 'customer', 'finance', 'approval', 'hr', 'documents', 'notification', 'messaging', 'mail', 'executive'],
            'pos' => null, 'seats' => 12, 'roles' => ['Manager', 'Accountant', 'Warehouse'],
            'settings' => ['inventory.lots_always' => true, 'purchase.part_factory' => true], 'plus' => ['production_order']],

        'ecommerce' => ['family' => 'shop', 'modules' => ['commerce', 'crm', ...$shop], 'pos' => ['online_pickup'], 'seats' => 6,
            'roles' => ['Manager', 'Commerce Manager', 'Commerce Staff', 'Warehouse', 'Accountant', 'Delivery'],
            // ⓘ CRM-এর কার্ড থেকে লিড + বোতামে (মেনু ছাঁটাই, নিয়ম ক, ২২ ডিসেম্বর ২০২৬)
            'settings' => ['inventory.lots_always' => false], 'plus' => ['crm_card']],

        // ⭐ শুধু CRM (CRM চেকলিস্ট, "পণ্য" ভাগ; ২৯ ডিসেম্বর ২০২৬) — লাইসেন্সের 'crm' সংস্করণের ([[config/abos.php]] editions) একই
        //   তালিকা, এবার প্ল্যাটফর্ম থেকে ভাড়াটেকে দেওয়া যায়। বিক্রি বন্ধ থাকলেও CRM একা চলে; পরে ধরন বদলালে বাকিটা খোলে।
        'crm_only' => ['family' => 'shop', 'modules' => ['crm', 'customer', 'approval', 'notification', 'messaging', 'mail'], 'pos' => null,
            'seats' => 5, 'roles' => ['Manager', 'Field Sales'], 'settings' => [], 'plus' => ['crm_card']],

        // ⓘ the six beauty kinds of the owner's plan v3.0 - same modules as a salon; the demo opens one of each
        'barber' => ['family' => 'shop', 'modules' => $beauty, 'pos' => ['salon'], 'seats' => 5, 'roles' => $beautyRoles, 'settings' => $beautySettings, 'plus' => ['beauty_booking']],
        'beauty_parlour' => ['family' => 'shop', 'modules' => $beauty, 'pos' => ['salon'], 'seats' => 6, 'roles' => $beautyRoles, 'settings' => $beautySettings, 'plus' => ['beauty_booking']],
        'spa' => ['family' => 'shop', 'modules' => $beauty, 'pos' => ['spa'], 'seats' => 6, 'roles' => $beautyRoles, 'settings' => $beautySettings, 'plus' => ['beauty_booking']],
        'nail_studio' => ['family' => 'shop', 'modules' => $beauty, 'pos' => ['salon'], 'seats' => 5, 'roles' => $beautyRoles, 'settings' => $beautySettings, 'plus' => ['beauty_booking']],
        'beauty_clinic' => ['family' => 'shop', 'modules' => $beauty, 'pos' => ['salon'], 'seats' => 8, 'roles' => $beautyRoles, 'settings' => $beautySettings, 'plus' => ['beauty_booking']],
        'beauty_chain' => ['family' => 'shop', 'modules' => $beauty, 'pos' => ['salon'], 'seats' => 15,
            'roles' => [...$beautyRoles, 'Franchise Admin', 'Beauty Auditor'], 'settings' => $beautySettings, 'plus' => ['beauty_booking']],

        'full' => ['family' => null, 'modules' => null, 'pos' => null, 'seats' => 10, 'roles' => $shopRoles, 'settings' => []],

        // ⓘ the old "other" - companies opened before the list; reads as full access, not offered any more
        'other' => ['family' => null, 'modules' => null, 'pos' => null, 'seats' => 10, 'roles' => [], 'settings' => [], 'offered' => false],
    ],

    // roles a kind names that no module's role_templates starts: name => permissions (only the ones that exist are given)
    'made_roles' => [
        'Waiter' => ['restaurant.view', 'restaurant.order.manage', 'restaurant.table.manage', 'restaurant.reservation.manage', 'customer.view',
            'inventory.product.view', 'assistant.use', 'hr.attendance.self', 'hr.leave.self', 'hr.payslip.self', 'hr.claim.self'],
        'Delivery' => ['sales.delivery.view', 'sales.delivery.update', 'sales.challan.view', 'sales.gate_pass.view', 'customer.view',
            'assistant.use', 'hr.attendance.self', 'hr.leave.self', 'hr.payslip.self', 'hr.claim.self'],
    ],
];
