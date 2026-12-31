<?php

/*
 * ⭐ The top bar "+" (create) menu - the ONE place that says what it offers (owner's order, MRG live, 20 Dec 2026: "the shop
 *   gets only what a shop needs, the depot what a depot needs"). Read by [[\App\Core\Support\CreateMenu]], drawn by
 *   [[shell.create-menu]] (the phone's bottom-bar "+" opens the same list).
 *
 * To change the menu, change this file only:
 *   - 'rows'  - every row there is: route (+ params), label key, group, icon, permission, module switch, menu setting;
 *   - 'lists' - which rows a shop and a depot see, in this order (groups keep the sales - purchase - inventory - accounts order);
 *   - shop or depot, and the rows one business kind adds (a service centre takes in repair jobs), come from the one list of
 *     business kinds, [[config/business_kinds.php]] ('family', 'plus'); a company with no type (or full access) follows the
 *     edition: Managio → shop, ABOS → depot.
 *
 * ⛔ Hiding a row here only takes it off the menu - its page and route stay open (the side menu and direct links still work).
 * ⓘ A row still needs its permission, its module switched on and (when it names one) its menu setting on - as before.
 *   'can' is a permission name, or [ability, model class] for a policy check - the same check the route's own guard makes.
 */

return [

    'edition' => ['managio' => 'shop', 'abos' => 'depot'],

    'rows' => [
        // sales
        'pos' => ['route' => 'sales.pos.index', 'params' => ['counter' => 1], 'label' => 'pos::menu.pos', 'group' => 'sales', 'icon' => 'cash', 'can' => 'sales.pos', 'module' => 'pos'],
        'direct_sale' => ['route' => 'sales.direct.create', 'label' => 'core.create.direct_sale', 'group' => 'sales', 'icon' => 'sales',
            'can' => 'sales.challan.create', 'module' => 'sales', 'setting' => 'sales.screen_direct'],
        // ⓘ সেলসের মেনু থেকে + বোতামে (মেনু ছাঁটাই, নিয়ম ক — মালিক, ২২ ডিসেম্বর ২০২৬)
        'quotation' => ['route' => 'sales.quotation.create', 'label' => 'sales::planned.quotation_new', 'group' => 'sales', 'icon' => 'book',
            'can' => 'sales.quotation.create', 'module' => 'sales', 'setting' => 'sales.screen_quotations'],
        'sales_order' => ['route' => 'sales.order.create', 'label' => 'core.create.sales_order', 'group' => 'sales', 'icon' => 'sales',
            'can' => ['create', 'App\Modules\Sales\Models\SalesOrder'], 'module' => 'sales'],
        'challan' => ['route' => 'sales.challan.create', 'label' => 'core.create.challan', 'group' => 'sales', 'icon' => 'truck',
            'can' => ['create', 'App\Modules\Sales\Models\DeliveryChallan'], 'module' => 'sales'],
        'invoice' => ['route' => 'sales.invoice.create', 'label' => 'core.create.invoice', 'group' => 'sales', 'icon' => 'receipt',
            'can' => ['create', 'App\Modules\Sales\Models\SalesInvoice'], 'module' => 'sales'],
        'collection' => ['route' => 'sales.collection.create', 'label' => 'core.create.collection', 'group' => 'sales', 'icon' => 'inbox',
            'can' => ['create', 'App\Modules\Sales\Models\Collection'], 'module' => 'sales'],
        'deposit_report' => ['route' => 'sales.claim.request.create', 'label' => 'sales::menu.deposit_report', 'group' => 'sales', 'icon' => 'wallet',
            'can' => 'sales.claim.submit', 'module' => 'sales'],
        // ⓘ রিটেইলের মেনু থেকে + বোতামে (মেনু ছাঁটাই, নিয়ম ক — মালিক, ২২ ডিসেম্বর ২০২৬)
        'price_change' => ['route' => 'sales.price_change.create', 'label' => 'pos::menu.price_change', 'group' => 'sales', 'icon' => 'swap',
            'can' => 'sales.price_change.create', 'module' => 'sales'],
        'endless_aisle' => ['route' => 'commerce.aisle.create', 'label' => 'pos::menu.endless_aisle', 'group' => 'sales', 'icon' => 'list',
            'can' => 'commerce.order.manage', 'module' => 'commerce'],
        'sales_return' => ['route' => 'sales.return.create', 'label' => 'core.create.sales_return', 'group' => 'sales', 'icon' => 'arrow_down',
            'can' => ['create', 'App\Modules\Sales\Models\SalesReturn'], 'module' => 'sales'],
        'repair_job' => ['route' => 'service.job.create', 'label' => 'core.create.repair_job', 'group' => 'sales', 'icon' => 'service',
            'can' => ['create', 'App\Modules\Service\Models\JobCard'], 'module' => 'service'],
        // ⓘ সার্ভিসের মেনু থেকে + বোতামে (মেনু ছাঁটাই, নিয়ম ক — মালিক, ২২ ডিসেম্বর ২০২৬): এক প্রতিষ্ঠানের অনেক যন্ত্র একসাথে
        'repair_batch' => ['route' => 'service.batch.create', 'label' => 'service::menu.batch_new', 'group' => 'sales', 'icon' => 'service',
            'can' => 'service.job.create', 'module' => 'service'],
        // ⓘ অফারের মেনু থেকে + বোতামে (মেনু ছাঁটাই, নিয়ম ক — মালিক, ২২ ডিসেম্বর ২০২৬); অফার বিক্রির দলে
        'promotion' => ['route' => 'promotion.create', 'label' => 'promotion::action.new', 'group' => 'sales', 'icon' => 'star',
            'can' => 'promotion.create', 'module' => 'promotion'],
        // ⭐ তৈরির সারি মেনু থেকে "+"-এ (মালিক, ৩০ ডিসেম্বর ২০২৬: "প্লাস বাটন ক্রিয়েটগুলো প্লাস বাটনে ঢুকবে") — সেলুনের বুকিং, মাঠের চার এন্ট্রি
        'beauty_booking' => ['route' => 'beauty.booking.create', 'label' => 'beauty::menu.new_booking', 'group' => 'sales', 'icon' => 'calendar',
            'can' => 'beauty.appointment.create', 'module' => 'beauty'],
        'si_secondary' => ['route' => 'sales_intel.entries.create', 'params' => ['kind' => 'secondary'], 'label' => 'sales_intel::menu.new_secondary', 'group' => 'sales',
            'icon' => 'list', 'can' => 'sales_intel.entry.create', 'module' => 'sales_intel'],
        'si_delivery' => ['route' => 'sales_intel.entries.create', 'params' => ['kind' => 'delivery'], 'label' => 'sales_intel::menu.new_delivery', 'group' => 'sales',
            'icon' => 'challan', 'can' => 'sales_intel.entry.create', 'module' => 'sales_intel'],
        'si_return' => ['route' => 'sales_intel.entries.create', 'params' => ['kind' => 'return'], 'label' => 'sales_intel::menu.new_return', 'group' => 'sales',
            'icon' => 'arrow_down', 'can' => 'sales_intel.entry.create', 'module' => 'sales_intel'],
        'si_primary' => ['route' => 'sales_intel.entries.create', 'params' => ['kind' => 'primary'], 'label' => 'sales_intel::menu.new_primary', 'group' => 'sales',
            'icon' => 'truck', 'can' => 'sales_intel.entry.create', 'module' => 'sales_intel'],
        'customer' => ['route' => 'customer.create', 'label' => 'core.create.customer', 'group' => 'sales', 'icon' => 'customer',
            'can' => 'customer.create', 'module' => 'customer'],
        // ⓘ CRM-এর মেনু থেকে + বোতামে (মেনু ছাঁটাই, নিয়ম ক — মালিক, ২২ ডিসেম্বর ২০২৬): ভিজিটিং কার্ড থেকে লিড
        'crm_card' => ['route' => 'crm.card.create', 'label' => 'crm::card.title', 'group' => 'sales', 'icon' => 'documents',
            'can' => 'crm.card.scan', 'module' => 'crm'],

        // purchase
        'purchase_counter' => ['route' => 'pos.purchase', 'label' => 'pos::menu.purchase_counter', 'group' => 'purchase', 'icon' => 'purchase',
            'can' => 'pos.purchase', 'module' => 'pos'],
        'direct_purchase' => ['route' => 'purchase.direct.create', 'label' => 'purchase::menu.direct', 'group' => 'purchase', 'icon' => 'purchase',
            'can' => 'purchase.bill.create', 'module' => 'purchase', 'setting' => 'purchase.screen_direct'],
        'purchase_order' => ['route' => 'purchase.order.create', 'label' => 'core.create.purchase_order', 'group' => 'purchase', 'icon' => 'purchase',
            'can' => ['create', 'App\Modules\Purchase\Models\PurchaseOrder'], 'module' => 'purchase'],
        'goods_receipt' => ['route' => 'purchase.receipt.create', 'label' => 'core.create.goods_receipt', 'group' => 'purchase', 'icon' => 'truck',
            'can' => ['create', 'App\Modules\Purchase\Models\PurchaseReceipt'], 'module' => 'purchase'],
        'purchase_bill' => ['route' => 'purchase.bill.create', 'label' => 'core.create.purchase_bill', 'group' => 'purchase', 'icon' => 'receipt',
            'can' => ['create', 'App\Modules\Purchase\Models\PurchaseBill'], 'module' => 'purchase'],
        'purchase_payment' => ['route' => 'purchase.payment.create', 'label' => 'core.create.payment', 'group' => 'purchase', 'icon' => 'outbox',
            'can' => ['create', 'App\Modules\Purchase\Models\Payment'], 'module' => 'purchase'],
        'purchase_return' => ['route' => 'purchase.return.create', 'label' => 'core.create.purchase_return', 'group' => 'purchase', 'icon' => 'arrow_up',
            'can' => ['create', 'App\Modules\Purchase\Models\PurchaseReturn'], 'module' => 'purchase'],
        'supplier' => ['route' => 'supplier.create', 'label' => 'core.create.supplier', 'group' => 'purchase', 'icon' => 'supplier',
            'can' => 'supplier.create', 'module' => 'supplier'],

        // inventory
        'product' => ['route' => 'inventory.product.create', 'label' => 'core.create.product', 'group' => 'inventory', 'icon' => 'inventory',
            'can' => 'inventory.product.create', 'module' => 'inventory'],
        'stock_adjust' => ['route' => 'inventory.stock.adjust', 'label' => 'core.create.stock_adjust', 'group' => 'inventory', 'icon' => 'swap',
            'can' => 'inventory.stock.adjust', 'module' => 'inventory'],
        'stock_transfer' => ['route' => 'inventory.transfer.create', 'label' => 'core.create.stock_transfer', 'group' => 'inventory', 'icon' => 'truck',
            'can' => ['create', 'App\Modules\Inventory\Models\StockTransfer'], 'module' => 'inventory'],
        // ⭐ উৎপাদন (প্রোডাকশন স্যুট ধাপ ২, ২২ ডিসেম্বর ২০২৬) — "নতুন উৎপাদন আদেশ" মেনুর সারি নয়, + বোতামে (নিয়ম ক); কারখানার ধরনে ([[business_kinds]] factory 'plus')
        'production_order' => ['route' => 'production.order.create', 'label' => 'production::action.new_order', 'group' => 'inventory', 'icon' => 'plus',
            'can' => 'production.order.manage', 'module' => 'production'],

        // accounts
        'receipt' => ['route' => 'accounts.voucher.create', 'params' => ['type' => 'receipt'], 'label' => 'accounts::approval.receipt', 'group' => 'accounts',
            'icon' => 'inbox', 'can' => 'accounts.voucher.create', 'module' => 'accounts'],
        'payment' => ['route' => 'accounts.voucher.create', 'params' => ['type' => 'payment'], 'label' => 'accounts::approval.payment', 'group' => 'accounts',
            'icon' => 'outbox', 'can' => 'accounts.voucher.create', 'module' => 'accounts'],
        'expense' => ['route' => 'accounts.voucher.create', 'params' => ['type' => 'expense'], 'label' => 'accounts::approval.expense', 'group' => 'accounts',
            'icon' => 'wallet', 'can' => 'accounts.voucher.create', 'module' => 'accounts'],
        'journal' => ['route' => 'accounts.voucher.create', 'params' => ['type' => 'journal'], 'label' => 'accounts::approval.journal', 'group' => 'accounts',
            'icon' => 'book', 'can' => 'accounts.voucher.create', 'module' => 'accounts'],
        'contra' => ['route' => 'accounts.voucher.create', 'params' => ['type' => 'contra'], 'label' => 'accounts::approval.contra', 'group' => 'accounts',
            'icon' => 'swap', 'can' => 'accounts.voucher.create', 'module' => 'accounts'],
        'debit_note' => ['route' => 'accounts.note.dn.create', 'label' => 'accounts::note.debit_note', 'group' => 'accounts', 'icon' => 'arrow_up',
            'can' => 'accounts.note.manage', 'module' => 'accounts'],
        'credit_note' => ['route' => 'accounts.note.cn.create', 'label' => 'accounts::note.credit_note', 'group' => 'accounts', 'icon' => 'arrow_down',
            'can' => 'accounts.note.manage', 'module' => 'accounts'],
        'day_close' => ['route' => 'executive.dayclose', 'label' => 'accounts::dayclose.create_menu', 'group' => 'accounts', 'icon' => 'check-circle',
            'can' => 'accounts.day_close.close', 'module' => 'accounts'],
    ],

    /*
     * ⭐ Below the chosen rows the "+" lists every other create page of every module, read from the routes
     *   ([[\App\Core\Support\EveryCreate]]; owner, 31 Dec 2026). A page takes its name from its list's menu row; these have no such row.
     */
    'labels' => [
        'accounts.asset.category.create' => 'accounts::asset.category_new',
        'accounts.asset.create' => 'accounts::action.new_asset',
        'crm.canned.create' => 'crm::inbox.new_canned',
        'finance.withdrawal.create' => 'finance::field.record_a_withdrawal',
        'sales.opportunity.create' => 'sales::crm.new_opportunity',
        'sales.scheme.create' => 'sales::action.new_scheme',
    ],

    // create pages that are never offered, each with its reason
    'closed' => [
        'sales.challan.create' => 'a challan is born from an order or a direct sale (owner, 19 Sep 2026)',
        'sales.invoice.create' => 'a bill is born from a challan or a direct sale (owner, 19 Sep 2026)',
        'sales.collection.create' => 'money comes in by a receipt voucher',
        'purchase.bill.create' => 'a bill is born from goods received or a direct purchase (owner, 19 Sep 2026)',
        'purchase.payment.create' => 'money goes out by a payment voucher',
        'accounts.note.create' => 'an old address that only forwards to the credit or debit note page',
        'accounts.voucher.create' => 'one page for five vouchers - each kind has its own row above',
        'sales.portal.claim.create' => 'the customer portal, not the office',
        'sales.portal.do.create' => 'the customer portal, not the office',
        'sales.portal.order.create' => 'the customer portal, not the office',
        'crm.portal.create' => 'the customer portal, not the office',
        'platform.catalog.create' => 'the platform operator\'s own site',
        'platform.company.create' => 'the platform operator\'s own site',
    ],

    'lists' => [
        // a shop: sell at the counter, buy at the counter, take back, count stock, pay the day's costs
        'shop' => ['pos', 'sales_return', 'price_change', 'endless_aisle', 'promotion', 'customer', 'purchase_counter', 'supplier', 'product', 'stock_adjust', 'expense', 'receipt', 'day_close'],

        // a depot: order → challan → bill → collection; order → goods in → bill → payment; and the books
        // ⛔ খালি চালান, খালি বিল আর পুরনো আদায়ের ফর্ম নেই — চালান আর বিল জন্মায় আদেশ/সরাসরি বিক্রি থেকে, টাকা নেওয়া হিসাবের
        //   আদায় ভাউচারে ('receipt'); "সব চালু"-র পরে (9f25a3346) সারি তিনটা আবার দেখা দিয়েছিল (sp1: AnInvoiceHasOnlyTwoDoors …)
        'depot' => ['direct_sale', 'quotation', 'sales_order', 'deposit_report', 'sales_return', 'promotion', 'customer', 'crm_card', 'si_secondary', 'si_delivery', 'si_return', 'si_primary',
            // ⛔ খালি ক্রয় বিল আর ক্রয়ের পেমেন্ট পাতা নেই — বিল জন্মায় মাল গ্রহণে/সরাসরি ক্রয়ে (১৯ সেপ্টেম্বর ২০২৬), টাকা যায় হিসাবের
            //   পেমেন্ট ভাউচারে ('payment'); আমার ২০ ডিসেম্বরের তালিকা দুটোকে আবার খুলে দিয়েছিল (Mac run rt21re)
            'direct_purchase', 'purchase_order', 'goods_receipt', 'purchase_return', 'supplier',
            'product', 'stock_transfer', 'stock_adjust',
            'receipt', 'payment', 'expense', 'journal', 'contra', 'debit_note', 'credit_note', 'day_close'],
    ],
];
