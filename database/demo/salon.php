<?php

/*
 * ⭐ সেলুন / বিউটি পার্লারের ডেমো বিজনেস (Managio ডেমো, মালিক ও CO, ২০ ডিসেম্বর ২০২৬) — `php artisan demo:business salon --demo`।
 *
 * এই ফাইলে দোকানের সাধারণ অংশ: তিন শাখা (ধানমন্ডি · উত্তরা · মিরপুর), তাকে বেচার মাল আর পেছনের তাকের ভোগ্য (রং, ডেভেলপার,
 * মাস্ক — লট আর মেয়াদসহ), সরবরাহকারী, নিয়মিত আর প্রতিষ্ঠানের গ্রাহক, কর্মচারী, শুরুর ক্যাশ, আর গত সাত দিনের গল্প (ক্রয়, মাল
 * বিক্রি, আদায়, পরিশোধ, খরচ, ফেরত, দিন বন্ধ)। সেলুনের নিজের — সেবা, কর্মী আর রোস্টার, বুকিং আর সেবার বিল, প্যাকেজ আর সদস্যপদ,
 * কমিশন, অতিথির কার্ড — [[App\Modules\Beauty\Demo\SalonDemoStep]] (নিচে 'extras'), নমুনা সালনের পরীক্ষিত পথে।
 *
 * ⓘ নাম, ঠিকানা কাল্পনিক; ফোন সব 010, ইমেইল @demo.invalid; ইউজারের পাসওয়ার্ড এখানে নেই (CO বসান)।
 */

return [
    'kind' => 'salon',

    'company' => [
        'code' => 'DEMOPARLOUR', 'name_en' => 'Shuvrota Beauty Parlour & Salon', 'name_bn' => 'শুভ্রতা বিউটি পার্লার অ্যান্ড সেলুন',
        'address_en' => 'House 27, Road 9/A, Dhanmondi, Dhaka', 'address_bn' => 'বাড়ি 27, রোড 9/এ, ধানমন্ডি, ঢাকা',
        'phone' => '01055500000', 'email' => 'parlour@demo.invalid', 'bin' => null,
    ],

    'branches' => [
        ['code' => 'SHB-DHN', 'name_en' => 'Dhanmondi', 'name_bn' => 'ধানমন্ডি', 'address_en' => 'House 27, Road 9/A, Dhanmondi, Dhaka', 'address_bn' => 'বাড়ি 27, রোড 9/এ, ধানমন্ডি, ঢাকা', 'phone' => '01055500001'],
        ['code' => 'SHB-UTT', 'name_en' => 'Uttara', 'name_bn' => 'উত্তরা', 'address_en' => 'House 14, Road 11, Sector 4, Uttara, Dhaka', 'address_bn' => 'বাড়ি 14, রোড 11, সেক্টর 4, উত্তরা, ঢাকা', 'phone' => '01055500002'],
        ['code' => 'SHB-MIR', 'name_en' => 'Mirpur', 'name_bn' => 'মিরপুর', 'address_en' => 'Plot 6, Road 2, Section 6, Mirpur, Dhaka', 'address_bn' => 'প্লট 6, রোড 2, সেকশন 6, মিরপুর, ঢাকা', 'phone' => '01055500003'],
    ],

    'user' => ['login' => 'salon', 'name' => 'শুভ্রতা পার্লার (ডেমো)'],

    'categories' => [
        ['code' => 'SHB-HAIR', 'name_en' => 'Hair care', 'name_bn' => 'চুলের যত্ন'],
        ['code' => 'SHB-SKIN', 'name_en' => 'Skin care', 'name_bn' => 'ত্বকের যত্ন'],
        ['code' => 'SHB-NAIL', 'name_en' => 'Nail care', 'name_bn' => 'নখের যত্ন'],
        ['code' => 'SHB-BACK', 'name_en' => 'Salon use (backbar)', 'name_bn' => 'সালনের ব্যবহারের মাল'],
        ['code' => 'SHB-TOOL', 'name_en' => 'Tools & accessories', 'name_bn' => 'সরঞ্জাম'],
    ],

    'brands' => [
        ['code' => 'SHB-BR-SH', 'name_en' => 'Shuvrota (own label)'],
        ['code' => 'SHB-BR-PRO', 'name_en' => 'Salon Pro'],
        ['code' => 'SHB-BR-HRB', 'name_en' => 'Herbal Glow'],
    ],

    // তাকে বেচার মাল (খুচরা) আর পেছনের তাকের ভোগ্য — প্রসাধনী লট আর মেয়াদ ধরে; সেবা এখানে নেই (সেবা বিউটির নিজের, SalonDemoStep)
    'products' => [
        ['code' => 'SHB-SHAMPOO-K', 'name_en' => 'Keratin shampoo 300ml', 'name_bn' => 'কেরাটিন শ্যাম্পু 300 মিলি', 'category' => 'SHB-HAIR', 'brand' => 'SHB-BR-PRO', 'unit' => 'BTL',
            'purchase_price' => '520', 'sale_price' => '780', 'barcode' => '8941000100015', 'reorder_level' => 6, 'batch' => true, 'expiry_days' => 540,
            'opening' => ['SHB-DHN' => 18, 'SHB-UTT' => 10, 'SHB-MIR' => 8]],
        ['code' => 'SHB-COND-K', 'name_en' => 'Keratin conditioner 300ml', 'name_bn' => 'কেরাটিন কন্ডিশনার 300 মিলি', 'category' => 'SHB-HAIR', 'brand' => 'SHB-BR-PRO', 'unit' => 'BTL',
            'purchase_price' => '560', 'sale_price' => '820', 'barcode' => '8941000100022', 'reorder_level' => 6, 'batch' => true, 'expiry_days' => 540,
            'opening' => ['SHB-DHN' => 12, 'SHB-UTT' => 8, 'SHB-MIR' => 6]],
        ['code' => 'SHB-HAIR-OIL', 'name_en' => 'Argan hair oil 100ml', 'name_bn' => 'আর্গান হেয়ার অয়েল 100 মিলি', 'category' => 'SHB-HAIR', 'brand' => 'SHB-BR-HRB', 'unit' => 'BTL',
            'purchase_price' => '380', 'sale_price' => '600', 'barcode' => '8941000100039', 'reorder_level' => 5, 'batch' => true, 'expiry_days' => 720,
            'opening' => ['SHB-DHN' => 15, 'SHB-UTT' => 10, 'SHB-MIR' => 10]],
        ['code' => 'SHB-SERUM', 'name_en' => 'Hair serum 50ml', 'name_bn' => 'হেয়ার সিরাম 50 মিলি', 'category' => 'SHB-HAIR', 'brand' => 'SHB-BR-SH', 'unit' => 'BTL',
            'purchase_price' => '240', 'sale_price' => '390', 'barcode' => '8941000100046', 'reorder_level' => 5, 'batch' => true, 'expiry_days' => 600,
            'opening' => ['SHB-DHN' => 20, 'SHB-UTT' => 12]],
        ['code' => 'SHB-FACEWASH', 'name_en' => 'Neem face wash 120ml', 'name_bn' => 'নিম ফেসওয়াশ 120 মিলি', 'category' => 'SHB-SKIN', 'brand' => 'SHB-BR-HRB', 'unit' => 'PCS',
            'purchase_price' => '150', 'sale_price' => '240', 'barcode' => '8941000100053', 'reorder_level' => 8, 'batch' => true, 'expiry_days' => 450,
            'opening' => ['SHB-DHN' => 24, 'SHB-UTT' => 16, 'SHB-MIR' => 12]],
        ['code' => 'SHB-SUNSCREEN', 'name_en' => 'Sunscreen SPF 50 60g', 'name_bn' => 'সানস্ক্রিন SPF 50 60 গ্রাম', 'category' => 'SHB-SKIN', 'brand' => 'SHB-BR-SH', 'unit' => 'PCS',
            'purchase_price' => '420', 'sale_price' => '650', 'barcode' => '8941000100060', 'reorder_level' => 6, 'batch' => true, 'expiry_days' => 400,
            'opening' => ['SHB-DHN' => 14, 'SHB-UTT' => 8, 'SHB-MIR' => 6]],
        ['code' => 'SHB-NAILPOL', 'name_en' => 'Nail polish (assorted shades)', 'name_bn' => 'নেইল পলিশ (নানা রং)', 'category' => 'SHB-NAIL', 'brand' => 'SHB-BR-SH', 'unit' => 'PCS',
            'purchase_price' => '110', 'sale_price' => '190', 'barcode' => '8941000100077', 'reorder_level' => 12, 'batch' => true, 'expiry_days' => 720,
            'opening' => ['SHB-DHN' => 36, 'SHB-UTT' => 24, 'SHB-MIR' => 24]],
        ['code' => 'SHB-REMOVER', 'name_en' => 'Nail polish remover 100ml', 'name_bn' => 'নেইল পলিশ রিমুভার 100 মিলি', 'category' => 'SHB-NAIL', 'brand' => 'SHB-BR-SH', 'unit' => 'BTL',
            'purchase_price' => '70', 'sale_price' => '120', 'barcode' => '8941000100084', 'reorder_level' => 10, 'batch' => true, 'expiry_days' => 900,
            'opening' => ['SHB-DHN' => 20, 'SHB-UTT' => 12, 'SHB-MIR' => 12]],
        ['code' => 'SHB-BRUSH', 'name_en' => 'Round brush (medium)', 'name_bn' => 'গোল ব্রাশ (মাঝারি)', 'category' => 'SHB-TOOL', 'brand' => 'SHB-BR-PRO', 'unit' => 'PCS',
            'purchase_price' => '260', 'sale_price' => '420', 'barcode' => '8941000100091', 'reorder_level' => 4,
            'opening' => ['SHB-DHN' => 10, 'SHB-UTT' => 6, 'SHB-MIR' => 4]],
        // পেছনের তাকের ভোগ্য — সেবায় খরচ হয়, তাকে বেচা হয় না; কেনা আর মজুদ খাতায় থাকে
        ['code' => 'SHB-BK-COLOUR', 'name_en' => 'Hair colour tube 60ml (salon)', 'name_bn' => 'চুলের রঙের টিউব 60 মিলি (সালনের)', 'category' => 'SHB-BACK', 'brand' => 'SHB-BR-PRO', 'unit' => 'PCS',
            'purchase_price' => '340', 'sale_price' => '340', 'reorder_level' => 20, 'batch' => true, 'expiry_days' => 600,
            'opening' => ['SHB-DHN' => 40, 'SHB-UTT' => 25, 'SHB-MIR' => 20]],
        ['code' => 'SHB-BK-DEV', 'name_en' => 'Developer 6% 1L (salon)', 'name_bn' => 'ডেভেলপার 6% 1 লিটার (সালনের)', 'category' => 'SHB-BACK', 'brand' => 'SHB-BR-PRO', 'unit' => 'BTL',
            'purchase_price' => '650', 'sale_price' => '650', 'reorder_level' => 4, 'batch' => true, 'expiry_days' => 720,
            'opening' => ['SHB-DHN' => 8, 'SHB-UTT' => 5, 'SHB-MIR' => 4]],
        ['code' => 'SHB-BK-MASK', 'name_en' => 'Gold facial mask 500g (salon)', 'name_bn' => 'গোল্ড ফেসিয়াল মাস্ক 500 গ্রাম (সালনের)', 'category' => 'SHB-BACK', 'brand' => 'SHB-BR-HRB', 'unit' => 'JAR',
            'purchase_price' => '1200', 'sale_price' => '1200', 'reorder_level' => 3, 'batch' => true, 'expiry_days' => 365,
            'opening' => ['SHB-DHN' => 6, 'SHB-UTT' => 4, 'SHB-MIR' => 3]],
        ['code' => 'SHB-BK-WAX', 'name_en' => 'Hot wax 800g (salon)', 'name_bn' => 'হট ওয়াক্স 800 গ্রাম (সালনের)', 'category' => 'SHB-BACK', 'brand' => 'SHB-BR-HRB', 'unit' => 'JAR',
            'purchase_price' => '900', 'sale_price' => '900', 'reorder_level' => 3, 'batch' => true, 'expiry_days' => 540,
            'opening' => ['SHB-DHN' => 6, 'SHB-UTT' => 4, 'SHB-MIR' => 4]],
    ],

    'types' => [
        ['code' => 'B2C', 'name_en' => 'Walk-in guest', 'name_bn' => 'সাধারণ অতিথি'],
        ['code' => 'B2B', 'name_en' => 'Corporate client', 'name_bn' => 'প্রতিষ্ঠান'],
    ],

    // নিয়মিত অতিথি আর প্রতিষ্ঠান (কনে সাজানোর স্টুডিও আর একটা অফিস — মাস শেষে বিল); সেলুনের সাধারণ অতিথি SalonDemoStep-এ
    'customers' => [
        ['code' => 'SHB-C-001', 'name_en' => 'Nabila Rahman', 'name_bn' => 'নাবিলা রহমান', 'phone' => '01055501001', 'address_en' => 'Road 7, Dhanmondi, Dhaka', 'type' => 'B2C'],
        ['code' => 'SHB-C-002', 'name_en' => 'Farzana Haque', 'name_bn' => 'ফারজানা হক', 'phone' => '01055501002', 'address_en' => 'Sector 6, Uttara, Dhaka', 'type' => 'B2C'],
        ['code' => 'SHB-C-003', 'name_en' => 'Sanjida Islam', 'name_bn' => 'সানজিদা ইসলাম', 'phone' => '01055501003', 'address_en' => 'Section 10, Mirpur, Dhaka', 'type' => 'B2C'],
        ['code' => 'SHB-C-010', 'name_en' => 'Kone Saaj Bridal Studio', 'name_bn' => 'কনে সাজ ব্রাইডাল স্টুডিও', 'phone' => '01055501010', 'address_en' => 'Satmasjid Road, Dhanmondi, Dhaka',
            'credit_limit' => '60000', 'credit_days' => 30, 'opening_due' => '18500', 'type' => 'B2B'],
        ['code' => 'SHB-C-011', 'name_en' => 'Meghna Software Ltd (staff grooming)', 'name_bn' => 'মেঘনা সফটওয়্যার লিমিটেড (কর্মীদের সাজ)', 'phone' => '01055501011', 'address_en' => 'Sector 7, Uttara, Dhaka',
            'credit_limit' => '40000', 'credit_days' => 30, 'opening_due' => '9200', 'type' => 'B2B'],
    ],

    'suppliers' => [
        ['code' => 'SHB-S-001', 'name_en' => 'Dhaka Salon Supplies', 'phone' => '01055502001', 'address_en' => 'Chawkbazar, Dhaka', 'contact_person' => 'Mizanur', 'opening_due' => '42000'],
        ['code' => 'SHB-S-002', 'name_en' => 'Herbal Glow Distribution', 'phone' => '01055502002', 'address_en' => 'Kawran Bazar, Dhaka', 'contact_person' => 'Shaheen', 'opening_due' => '15500'],
    ],

    'employees' => [
        ['code' => 'SHB-E-001', 'name_en' => 'Rokshana Parvin', 'mobile' => '01055503001', 'department' => 'Salon', 'designation' => 'Branch Manager', 'branch' => 'SHB-DHN', 'gender' => 'female', 'joining_date' => '2023-03-01'],
        ['code' => 'SHB-E-002', 'name_en' => 'Mousumi Akter', 'mobile' => '01055503002', 'department' => 'Front Desk', 'designation' => 'Receptionist', 'branch' => 'SHB-DHN', 'gender' => 'female', 'joining_date' => '2024-01-15'],
        ['code' => 'SHB-E-003', 'name_en' => 'Tanzila Sultana', 'mobile' => '01055503003', 'department' => 'Salon', 'designation' => 'Senior Stylist', 'branch' => 'SHB-DHN', 'gender' => 'female', 'joining_date' => '2023-06-10'],
        ['code' => 'SHB-E-004', 'name_en' => 'Jesmin Nahar', 'mobile' => '01055503004', 'department' => 'Salon', 'designation' => 'Beautician', 'branch' => 'SHB-UTT', 'gender' => 'female', 'joining_date' => '2024-04-01'],
        ['code' => 'SHB-E-005', 'name_en' => 'Rafiq Hasan', 'mobile' => '01055503005', 'department' => 'Salon', 'designation' => 'Hair Stylist', 'branch' => 'SHB-MIR', 'gender' => 'male', 'joining_date' => '2024-08-20'],
        ['code' => 'SHB-E-006', 'name_en' => 'Shirin Akter', 'mobile' => '01055503006', 'department' => 'Accounts', 'designation' => 'Accounts Officer', 'branch' => 'SHB-DHN', 'gender' => 'female', 'joining_date' => '2023-03-01'],
    ],

    // ⓘ মাসের শুরুর ক্যাশ — ভাড়া আর বিল এখান থেকেই যায় (প্রতিটা সারি মূল শাখার টিলের টাকায়; টিল শূন্যের নিচে নামে না)
    'opening' => ['cash' => '150000'],

    // গত সাত দিন — পেছনের তাকের মাল কেনা, তাকের মাল বিক্রি (শাখা ধরে), প্রতিষ্ঠানের বাকি আদায়, সরবরাহকারীকে পরিশোধ, খরচ, একটা ফেরত, দিন বন্ধ
    'story' => [
        ['day' => -7, 'do' => 'purchase', 'supplier' => 'SHB-S-001', 'lines' => [['SHB-BK-COLOUR', 30], ['SHB-BK-DEV', 6], ['SHB-SHAMPOO-K', 12]], 'paid' => '15000'],
        ['day' => -6, 'do' => 'sale', 'customer' => 'SHB-C-001', 'lines' => [['SHB-SHAMPOO-K', 1], ['SHB-COND-K', 1]], 'paid' => 'all'],
        ['day' => -6, 'do' => 'sale', 'lines' => [['SHB-FACEWASH', 2], ['SHB-NAILPOL', 3]], 'paid' => 'all'],
        ['day' => -6, 'do' => 'expense', 'head' => 'rent', 'amount' => '85000', 'note' => 'ধানমন্ডি শাখার ডিসেম্বরের ভাড়া'],
        ['day' => -5, 'do' => 'sale', 'branch' => 'SHB-UTT', 'customer' => 'SHB-C-002', 'lines' => [['SHB-HAIR-OIL', 1], ['SHB-SERUM', 1]], 'paid' => 'all'],
        ['day' => -5, 'do' => 'sale', 'branch' => 'SHB-MIR', 'lines' => [['SHB-SUNSCREEN', 1], ['SHB-REMOVER', 2]], 'paid' => 'all'],
        ['day' => -5, 'do' => 'purchase', 'supplier' => 'SHB-S-002', 'lines' => [['SHB-BK-MASK', 4], ['SHB-BK-WAX', 4], ['SHB-FACEWASH', 24]], 'paid' => 0],
        ['day' => -4, 'do' => 'collect', 'customer' => 'SHB-C-010', 'amount' => '12000', 'method' => 'cash'],
        ['day' => -4, 'do' => 'sale', 'customer' => 'SHB-C-003', 'branch' => 'SHB-MIR', 'lines' => [['SHB-BRUSH', 1], ['SHB-SERUM', 1]], 'paid' => 'all'],
        ['day' => -4, 'do' => 'expense', 'head' => 'electricity', 'amount' => '9600', 'note' => 'DESCO বিল, ধানমন্ডি'],
        ['day' => -3, 'do' => 'pay', 'supplier' => 'SHB-S-001', 'amount' => '20000'],
        ['day' => -3, 'do' => 'sale', 'lines' => [['SHB-NAILPOL', 4], ['SHB-REMOVER', 1]], 'paid' => 'all'],
        ['day' => -3, 'do' => 'expense', 'head' => 'cleaning', 'amount' => '3200', 'note' => 'তোয়ালে লন্ড্রি'],
        ['day' => -2, 'do' => 'return', 'of' => 2, 'lines' => [['SHB-NAILPOL', 1]]],
        ['day' => -2, 'do' => 'sale', 'branch' => 'SHB-UTT', 'lines' => [['SHB-SHAMPOO-K', 2], ['SHB-SUNSCREEN', 1]], 'paid' => 'all'],
        ['day' => -2, 'do' => 'collect', 'customer' => 'SHB-C-011', 'amount' => '9200', 'method' => 'cash'],
        ['day' => -2, 'do' => 'expense', 'head' => 'tea', 'amount' => '1450', 'note' => 'অতিথির চা-কফি'],
        ['day' => -1, 'do' => 'sale', 'customer' => 'SHB-C-001', 'lines' => [['SHB-HAIR-OIL', 1]], 'paid' => 'all'],
        ['day' => -1, 'do' => 'pay', 'supplier' => 'SHB-S-002', 'amount' => '8000', 'method' => 'cash'],
        ['day' => -1, 'do' => 'expense', 'head' => 'marketing', 'amount' => '5000', 'note' => 'ফেসবুকে বিয়ের মৌসুমের বিজ্ঞাপন'],
        ['day' => -1, 'do' => 'close_day'],
    ],

    // সেলুনের নিজের — সেবা, কর্মী ও রোস্টার, বুকিং ও সেবার বিল, প্যাকেজ ও সদস্যপদ, কমিশন, অতিথির কার্ড (বিউটি মডিউলের পথে)
    'extras' => [
        App\Modules\Beauty\Demo\SalonDemoStep::class,
    ],
];
