<?php

use App\Modules\Production\Demo\FactoryDemoStep;
use App\Modules\Sales\Demo\FactoryGoodsSoldStep;

/*
 * ⭐ ফ্যাক্টরির ডেমো — একটা বিস্কুট-কেকের কারখানা (প্রোডাকশন স্যুট, ২২ ডিসেম্বর ২০২৬; CO-র কাজ)।
 *
 * ⓘ সাধারণ ধাপ (মাস্টার, খোলার দিন, গল্প) কাঁচামাল কেনে আর তৈরি মাল বেচে না (তখনো তৈরি হয়নি); উৎপাদনের পুরো ছবি —
 *   কাজের জায়গা, কয়েক স্তরের BOM, নানা অবস্থার আদেশ, সময়, বাইরে কাজ, পরিদর্শন — [[App\Modules\Production\Demo\FactoryDemoStep]]-এ।
 * ⛔ কেবল ডেমো কোম্পানিতে (কোড DEMO…); আসল কোম্পানিতে কিছুই নয় — [[DemoBusiness]] নিজেই ফেরায়।
 */

return [
    'kind' => 'factory',

    'company' => [
        'code' => 'DEMOFACTORY', 'name_en' => 'Sonali Food Products Ltd', 'name_bn' => 'সোনালী ফুড প্রোডাক্টস লিমিটেড',
        'address_en' => 'Plot 12, BSCIC Industrial Estate, Tongi, Gazipur', 'address_bn' => 'প্লট ১২, বিসিক শিল্পনগরী, টঙ্গী, গাজীপুর',
        'phone' => '01000000500', 'email' => 'factory@demo.invalid', 'bin' => null,
        'business_kind' => 'factory',
    ],

    'branches' => [
        ['code' => 'FACT', 'name_en' => 'Tongi Factory', 'name_bn' => 'টঙ্গী কারখানা', 'address_en' => 'Plot 12, BSCIC, Tongi, Gazipur', 'phone' => '01000000501'],
        ['code' => 'DEPOT', 'name_en' => 'Tejgaon Depot', 'name_bn' => 'তেজগাঁও ডিপো', 'address_en' => 'Tejgaon Industrial Area, Dhaka', 'phone' => '01000000502'],
    ],

    'user' => ['login' => 'factory', 'name' => 'Sonali Food Products (demo)'],

    'categories' => [
        ['code' => 'RAW', 'name_en' => 'Raw materials', 'name_bn' => 'কাঁচামাল'],
        ['code' => 'PACK', 'name_en' => 'Packing materials', 'name_bn' => 'প্যাকিং সামগ্রী'],
        ['code' => 'SEMI', 'name_en' => 'Semi-finished', 'name_bn' => 'আধা-তৈরি'],
        ['code' => 'FG', 'name_en' => 'Finished goods', 'name_bn' => 'তৈরি মাল'],
    ],
    'brands' => [['code' => 'SONALI', 'name_en' => 'Sonali']],

    'products' => [
        ['code' => 'RM-FLOUR', 'name_en' => 'Wheat flour', 'name_bn' => 'গমের আটা', 'category' => 'RAW', 'unit' => 'KG',
            'purchase_price' => '52', 'sale_price' => '60', 'reorder_level' => 300, 'opening' => ['FACT' => 800]],
        ['code' => 'RM-SUGAR', 'name_en' => 'Sugar', 'name_bn' => 'চিনি', 'category' => 'RAW', 'unit' => 'KG',
            'purchase_price' => '125', 'sale_price' => '135', 'reorder_level' => 100, 'opening' => ['FACT' => 250]],
        ['code' => 'RM-OIL', 'name_en' => 'Palm oil', 'name_bn' => 'পাম তেল', 'category' => 'RAW', 'unit' => 'LTR',
            'purchase_price' => '160', 'sale_price' => '170', 'reorder_level' => 60, 'opening' => ['FACT' => 150]],
        ['code' => 'RM-EGG', 'name_en' => 'Egg', 'name_bn' => 'ডিম', 'category' => 'RAW', 'unit' => 'PCS',
            'purchase_price' => '12', 'sale_price' => '14', 'reorder_level' => 300, 'opening' => ['FACT' => 600]],
        // ⓘ লট ধরে কেনা ময়দা আর লট ধরা কুকি — লটের বংশলতিকা ময়দার লট থেকে কুকির বিল পর্যন্ত (দ্বিতীয় ভাগ)
        ['code' => 'RM-MAIDA', 'name_en' => 'Refined flour (maida)', 'name_bn' => 'ময়দা', 'category' => 'RAW', 'unit' => 'KG',
            'purchase_price' => '68', 'sale_price' => '75', 'reorder_level' => 20, 'batch' => true, 'expiry_days' => 120],
        ['code' => 'PM-WRAP', 'name_en' => 'Biscuit wrapper', 'name_bn' => 'বিস্কুটের মোড়ক', 'category' => 'PACK', 'unit' => 'PCS',
            'purchase_price' => '1.5', 'sale_price' => '2', 'reorder_level' => 2000, 'opening' => ['FACT' => 5000]],
        ['code' => 'PM-BOX', 'name_en' => 'Cake box', 'name_bn' => 'কেকের বাক্স', 'category' => 'PACK', 'unit' => 'PCS',
            'purchase_price' => '8', 'sale_price' => '10', 'reorder_level' => 200, 'opening' => ['FACT' => 400]],
        ['code' => 'SF-DOUGH', 'name_en' => 'Biscuit dough', 'name_bn' => 'বিস্কুটের খামি', 'category' => 'SEMI', 'unit' => 'KG',
            'purchase_price' => '70', 'sale_price' => '80'],
        ['code' => 'FG-BISCUIT', 'name_en' => 'Sonali butter biscuit 100g', 'name_bn' => 'সোনালী বাটার বিস্কুট ১০০ গ্রাম', 'category' => 'FG', 'brand' => 'SONALI',
            'unit' => 'PCS', 'purchase_price' => '14', 'sale_price' => '25', 'wholesale_price' => '21', 'reorder_level' => 500],
        ['code' => 'FG-CAKE', 'name_en' => 'Sonali sponge cake 300g', 'name_bn' => 'সোনালী স্পঞ্জ কেক ৩০০ গ্রাম', 'category' => 'FG', 'brand' => 'SONALI',
            'unit' => 'PCS', 'purchase_price' => '80', 'sale_price' => '140', 'wholesale_price' => '120', 'reorder_level' => 100],
        ['code' => 'FG-COOKIE', 'name_en' => 'Sonali butter cookies 200g', 'name_bn' => 'সোনালী বাটার কুকিজ ২০০ গ্রাম', 'category' => 'FG', 'brand' => 'SONALI',
            'unit' => 'PCS', 'purchase_price' => '30', 'sale_price' => '50', 'wholesale_price' => '42', 'reorder_level' => 100, 'batch' => true, 'expiry_days' => 180],
    ],

    'types' => [['code' => 'B2B', 'name_en' => 'Wholesale customer', 'name_bn' => 'পাইকারি গ্রাহক']],

    'customers' => [
        ['code' => 'C-001', 'name_en' => 'Rahman Traders', 'name_bn' => 'রহমান ট্রেডার্স', 'phone' => '01000000601', 'address_en' => 'Kawran Bazar, Dhaka',
            'credit_limit' => '300000', 'credit_days' => 30, 'opening_due' => '45000', 'type' => 'B2B'],
        ['code' => 'C-002', 'name_en' => 'Meghna Super Shop', 'name_bn' => 'মেঘনা সুপার শপ', 'phone' => '01000000602', 'address_en' => 'Mirpur 10, Dhaka',
            'credit_limit' => '150000', 'credit_days' => 15, 'type' => 'B2B'],
    ],

    'suppliers' => [
        ['code' => 'S-001', 'name_en' => 'Bengal Flour Mills', 'phone' => '01000000701', 'address_en' => 'Narayanganj', 'contact_person' => 'Habib', 'opening_due' => '60000'],
        ['code' => 'S-002', 'name_en' => 'Dhaka Packaging Co.', 'phone' => '01000000702', 'address_en' => 'Tejgaon, Dhaka', 'contact_person' => 'Selim'],
    ],

    'employees' => [
        ['code' => 'E-001', 'name_en' => 'Abdul Karim', 'mobile' => '01000000801', 'department' => 'Production', 'designation' => 'Production Supervisor',
            'branch' => 'FACT', 'gender' => 'male', 'joining_date' => '2024-03-01'],
        ['code' => 'E-002', 'name_en' => 'Nasrin Akter', 'mobile' => '01000000802', 'department' => 'Quality', 'designation' => 'QC Officer',
            'branch' => 'FACT', 'gender' => 'female', 'joining_date' => '2024-06-01'],
    ],

    'opening' => ['cash' => '200000'],

    // ⓘ গল্পে কেবল কেনা, পরিশোধ আর খরচ — তৈরি মাল বেচা উৎপাদনের ধাপের পরে, তাই এখানে নয়
    'story' => [
        ['day' => -9, 'do' => 'purchase', 'supplier' => 'S-001', 'lines' => [['RM-FLOUR', 500], ['RM-SUGAR', 100]], 'paid' => 0],
        ['day' => -8, 'do' => 'purchase', 'supplier' => 'S-002', 'lines' => [['PM-WRAP', 3000], ['PM-BOX', 200]], 'paid' => 'all'],
        ['day' => -6, 'do' => 'pay', 'supplier' => 'S-001', 'amount' => '40000'],
        ['day' => -5, 'do' => 'expense', 'head' => 'electricity', 'amount' => '38500', 'note' => 'Factory power bill'],
        ['day' => -2, 'do' => 'collect', 'customer' => 'C-001', 'amount' => '25000'],
        // ⓘ ময়দার দুই লট (দ্বিতীয় ভাগ) — আগেরটা ছোট, তাই কুকির আদেশ দুই লট থেকেই নেয়; শেষে যোগ, আগের সারির জায়গা বদলায় না
        ['day' => -8, 'do' => 'purchase', 'supplier' => 'S-001', 'lines' => [['RM-MAIDA', 5]], 'paid' => 0],
        ['day' => -4, 'do' => 'purchase', 'supplier' => 'S-001', 'lines' => [['RM-MAIDA', 40]], 'paid' => 0],
    ],

    'extras' => [
        FactoryDemoStep::class,
        // ⓘ বানানো কুকি কাউন্টারে বিক্রি — বিক্রয়ের ধাপ, ফ্যাক্টরির পরে (প্রোডাকশন বিক্রয়ের উপর নির্ভর নয়)
        FactoryGoodsSoldStep::class,
    ],
];
