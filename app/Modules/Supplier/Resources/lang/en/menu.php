<?php

declare(strict_types=1);

return [
    'payment_schedule' => 'Payment schedule',

    // ⭐ মূল তালিকায় এখন কেবল প্রিন্সিপাল — মালিক, ৬ অক্টোবর ২০২৬
    'suppliers' => 'Principals',
    'service_providers' => 'Service Providers',
    'payable_list' => 'Payable List',
    'ageing' => 'Payable Ageing',

    'party' => 'Supplier',
    'service_provider' => 'service provider',

    // কোম্পানির নিষ্পত্তির কাগজ
    'settlement' => 'Principal Settlement',

    // পুঁজির উপর ফেরত
    'return_on_capital' => 'Return on capital',
    // ⭐ ধরন ধরে তালিকা (১৬ ডিসেম্বর ২০২৬, [[PartyKinds]])
    // Managio's one supplier list row (owner, 20 Dec 2026)
    'managio_list' => 'Supplier',
    'kinds' => [
        'VENDOR' => 'Principal',
        'MANUF' => 'Manufacturer',
        'GENERAL' => 'Direct Supplier',
        'INDIV' => 'Individual Seller',
        'SERVICE' => 'Service Provider',
        'TRANSPORT' => 'Carrier',
    ],
    // ⓘ মেনু ছাঁটাই, নিয়ম ক (২২ ডিসেম্বর ২০২৬) — রিপোর্ট সেন্টার খোলে
    'all_reports' => 'All reports',
];
