<?php

declare(strict_types=1);

return [
    // Owner, 28 Sep 2026: today's sales order is called a Delivery Order
    'orders' => 'Sales Orders',
    'delivery_orders' => 'Delivery Orders',
    'do_list' => 'DO List',
    'dispatch_register' => 'Dispatch Register',
    'delivery_confirmation' => 'Delivery Confirmation',
    'order_track' => 'Order Tracking',
    'receipts' => 'Goods Received',
    'bills' => 'Purchase Bills',
    'pending_orders' => 'Pending Sales Orders',
    'uninvoiced' => 'Received, Not Invoiced',
    'by_supplier' => 'Purchases by Supplier',
    'challans' => 'Delivery Challans',
    // ⭐ inside the "Billing Documents" fold — the owner, 2 Oct 2026
    'challan_list' => 'Delivery challan list',
    'invoices' => 'Invoice List',
    'cancelled_invoices' => 'Cancellation Invoices (CXL)',
    'collections' => 'Collections',
    'undelivered' => 'Delivered, Not Invoiced',
    'by_customer' => 'Sales by Customer',
    'by_product' => 'Profit by Product',
    'by_brand' => 'Sales by Brand',
    'pos' => 'Counter (POS)',
    'direct' => 'Direct Sales',
    'direct_drafts' => 'Draft List',
    'returns' => 'Sales Returns',
    // ⓘ মেনু ছাঁটাই, নিয়ম ক (২২ ডিসেম্বর ২০২৬): সব বিক্রয়ের রিপোর্ট এক সারিতে — রিপোর্ট সেন্টার খোলে
    // ⓘ "সব" — রিপোর্ট সেন্টারে যায়; শুধু "রিপোর্ট" নির্বাহী মেনুর সারির সাথে এক নাম হত (OneNameInTwoMenusAndNobodyKnowsWhichDoorTest)
    'all_reports' => 'All reports',
    'lot_trace' => 'Trace a lot (recall)',
    'shift' => 'Counter shift',
    'print_queue' => 'Papers not printed',
    'shipments' => 'Shipments',

    // ডিলারের কমিশন
    'commission' => 'Dealer commission',
    'deposit_report' => 'Report a deposit',
    'deposit_claims' => 'Payment advice', // ⭐ টাকার পরিকল্পনা ১, ৭ অক্টোবর ২০২৬
    'deposit_match' => 'Bank match (deposits)', // ⭐ deposit report step C, 18 Nov 2026
    'schemes' => 'Schemes & commission rules',
];
