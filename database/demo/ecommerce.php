<?php

/*
 * ⭐ অনলাইন দোকান (ই-কমার্স) — ডেমো বিজনেস (CO, ২০ ডিসেম্বর ২০২৬)।
 * ⓘ দোকানের সাধারণ অংশ এই ফাইলে: ফ্যাশন আর লাইফস্টাইলের মাল, সরবরাহকারী, ক্রয়, পিকআপ পয়েন্টে বিক্রি, প্রতিষ্ঠানের বাকি অর্ডার,
 *   খরচ, প্রতিদিন দিন বন্ধ। অনলাইনের নিজের অংশ (চালু দোকান, তালিকা, হাব, রাইডার, প্রতিটা অবস্থার অনলাইন অর্ডার, ডেলিভারি, ফ্ল্যাশ
 *   সেল, দোকানের সেটআপ আর ক্রেতার পর্দা) [[App\Modules\Commerce\Demo\OnlineShopDemoStep]]-এ, আর লিড, ডিল, টিকিট
 *   [[App\Modules\Crm\Demo\CrmDemoStep]]-এ (নিচে 'extras') — commerce:demo আর crm:demo-র পথে।
 * ⓘ নাম, ঠিকানা কাল্পনিক; ব্র্যান্ড বাজারে যেমন। ফোন সব 010, ইমেইল @demo.invalid; পাসওয়ার্ড কোথাও নেই (CO বসান)।
 *   বিক্রি পণ্যের নিজের দামে (rate নেই)।
 */

$goods = [
    // code, name_en, name_bn, category, brand, unit, purchase, sale, wholesale, opening MAIN/DHN
    ['EC-101', 'Men\'s cotton polo shirt', 'ছেলেদের কটন পোলো শার্ট', 'MEN', 'YELLOW', 'PCS', '520', '890', '720', [120, 30]],
    ['EC-102', 'Men\'s slim fit chino', 'ছেলেদের স্লিম ফিট চিনো', 'MEN', 'YELLOW', 'PCS', '850', '1450', '1180', [80, 20]],
    ['EC-103', 'Cotton panjabi', 'কটন পাঞ্জাবি', 'MEN', 'ARONG', 'PCS', '1200', '1950', '1600', [60, 15]],
    ['EC-201', 'Women\'s printed kurti', 'মেয়েদের প্রিন্টেড কুর্তি', 'WOMEN', 'ARONG', 'PCS', '780', '1290', '1050', [100, 25]],
    ['EC-202', 'Women\'s three-piece (lawn)', 'মেয়েদের থ্রি-পিস (লন)', 'WOMEN', 'YELLOW', 'SET', '1500', '2450', '2000', [60, 15]],
    ['EC-301', 'Canvas sneakers', 'ক্যানভাস স্নিকার্স', 'SHOES', 'APEX', 'PAIR', '1100', '1790', '1450', [70, 20]],
    ['EC-302', 'Leather sandal', 'চামড়ার স্যান্ডেল', 'SHOES', 'APEX', 'PAIR', '950', '1590', '1300', [60, 15]],
    ['EC-401', 'Wireless earbuds', 'ওয়্যারলেস ইয়ারবাডস', 'GADGET', 'QCY', 'PCS', '1450', '2190', '1850', [80, 20]],
    ['EC-402', 'Power bank 10000 mAh', 'পাওয়ার ব্যাংক 10000 mAh', 'GADGET', 'ANKER', 'PCS', '1650', '2390', '2050', [60, 15]],
    ['EC-403', 'Smart watch', 'স্মার্ট ওয়াচ', 'GADGET', 'QCY', 'PCS', '2100', '3290', '2750', [40, 10]],
    ['EC-501', 'Ladies handbag', 'লেডিস হ্যান্ডব্যাগ', 'BAGS', 'GENERIC', 'PCS', '900', '1550', '1250', [50, 12]],
    ['EC-502', 'Laptop backpack', 'ল্যাপটপ ব্যাকপ্যাক', 'BAGS', 'GENERIC', 'PCS', '1050', '1690', '1400', [50, 12]],
];

$rows = [];
foreach ($goods as [$code, $en, $bn, $cat, $brand, $unit, $buy, $sale, $whole, $open]) {
    $rows[] = ['code' => $code, 'name_en' => $en, 'name_bn' => $bn, 'category' => $cat, 'brand' => $brand, 'unit' => $unit,
        'purchase_price' => $buy, 'sale_price' => $sale, 'wholesale_price' => $whole, 'reorder_level' => 10,
        'opening' => ['MAIN' => $open[0], 'DHN' => $open[1]]];
}
$rows[] = ['code' => 'EC-901', 'name_en' => 'Home delivery (Dhaka)', 'name_bn' => 'হোম ডেলিভারি (ঢাকা)', 'category' => 'SERVICE', 'brand' => 'GENERIC',
    'purchase_price' => '1', 'sale_price' => '60', 'service' => true];
$rows[] = ['code' => 'EC-902', 'name_en' => 'Gift wrapping', 'name_bn' => 'গিফট র‍্যাপিং', 'category' => 'SERVICE', 'brand' => 'GENERIC',
    'purchase_price' => '1', 'sale_price' => '80', 'service' => true];

/*
 * গল্প — নির্দিষ্ট নিয়মে (এলোমেলো নয়, প্রতিবার একই): ৩০ দিন আগে থেকে আজ।
 * ⓘ ঘর থেকে পাঠানো অর্ডার ক্যাশ অন ডেলিভারিতে — টাকা আসার দিন বিক্রি নগদে (ডেলিভারির চার্জসহ); পিকআপ পয়েন্টে নিজে এসে নেওয়া;
 *   অফিসের উপহারের বড় অর্ডার বাকিতে, পরে ব্যাংকে আদায়। আসল অনলাইন অর্ডারগুলো 'extras'-এর দোকানে।
 */
$picks = [
    [['EC-101', 2], ['EC-901', 1]], [['EC-201', 1], ['EC-901', 1]], [['EC-401', 1], ['EC-901', 1]], [['EC-301', 1], ['EC-901', 1]],
    [['EC-202', 1], ['EC-902', 1], ['EC-901', 1]], [['EC-102', 1], ['EC-901', 1]], [['EC-402', 1], ['EC-901', 1]], [['EC-501', 1], ['EC-901', 1]],
    [['EC-403', 1], ['EC-901', 1]], [['EC-103', 1], ['EC-901', 1]], [['EC-302', 1], ['EC-901', 1]], [['EC-502', 1], ['EC-901', 1]],
];
$pickup = [[['EC-101', 1]], [['EC-401', 1]], [['EC-201', 1]], [['EC-402', 1]], [['EC-301', 1]], [['EC-501', 1]]];

$story = [];
for ($day = -30; $day <= 0; $day++) {
    $n = $day + 30;

    if ($n % 7 === 1) {
        $story[] = ['day' => $day, 'do' => 'purchase', 'supplier' => 'S-001', 'lines' => [['EC-101', 30], ['EC-102', 20], ['EC-103', 15], ['EC-201', 25], ['EC-202', 15]], 'paid' => 0];
        $story[] = ['day' => $day, 'do' => 'purchase', 'supplier' => 'S-002', 'lines' => [['EC-401', 20], ['EC-402', 15], ['EC-403', 10]], 'paid' => 0];
    }
    if ($n % 14 === 3) {
        $story[] = ['day' => $day, 'do' => 'purchase', 'supplier' => 'S-003', 'lines' => [['EC-301', 20], ['EC-302', 15], ['EC-501', 12], ['EC-502', 12]], 'paid' => 'all'];
    }

    // ক্যাশ অন ডেলিভারির টাকা এল — তিনটা অর্ডার
    foreach ([0, 5, 9] as $j) {
        $story[] = ['day' => $day, 'do' => 'sale', 'lines' => $picks[($n + $j) % count($picks)], 'paid' => 'all'];
    }

    // ধানমন্ডির পিকআপ পয়েন্টে নিজে এসে নেওয়া
    $pickupSale = count($story);
    $story[] = ['day' => $day, 'do' => 'sale', 'branch' => 'DHN', 'lines' => $pickup[$n % count($pickup)], 'paid' => 'all'];

    // অফিসের উপহার — বড় অর্ডার, বাকিতে
    if ($n % 6 === 4) {
        $story[] = ['day' => $day, 'do' => 'sale', 'customer' => ['C-001', 'C-002'][intdiv($n, 6) % 2], 'price' => 'wholesale',
            'lines' => [['EC-401', 5], ['EC-502', 5]], 'paid' => 0];
    }
    if ($n % 9 === 7) {
        $story[] = ['day' => $day, 'do' => 'collect', 'customer' => ['C-001', 'C-002'][intdiv($n, 9) % 2], 'amount' => '15000', 'method' => 'bank'];
    }
    if ($n === 13 || $n === 27) {
        $story[] = ['day' => $day, 'do' => 'pay', 'supplier' => 'S-002', 'amount' => '40000', 'method' => 'bank'];
    }
    // পোশাকের সরবরাহকারীর বাকি — ব্যাংকে
    if ($n % 10 === 0 && $n > 0) {
        $story[] = ['day' => $day, 'do' => 'pay', 'supplier' => 'S-001', 'amount' => '60000', 'method' => 'bank'];
    }

    if ($n === 1) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'rent', 'amount' => '40000', 'note' => 'Warehouse and pickup point rent'];
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'salary', 'amount' => '110000', 'note' => 'Staff salary'];
    }
    if ($n % 7 === 5) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'marketing', 'amount' => '6000', 'note' => 'Social media ads'];
    }
    if ($n % 10 === 6) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'packaging', 'amount' => '3500', 'note' => 'Boxes and poly mailers'];
    }
    if ($n === 18) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'internet', 'amount' => '3000', 'note' => 'Internet and website hosting'];
    }

    // একটা ফেরত — পিকআপে নেওয়া জুতার মাপ মেলেনি
    if ($n === 22) {
        $story[] = ['day' => $day, 'do' => 'return', 'of' => $pickupSale, 'lines' => [[$story[$pickupSale]['lines'][0][0], 1]]];
    }

    $story[] = ['day' => $day, 'do' => 'close_day'];
}

// ⓘ new rows only here, after every earlier row (the order guard, 20 Dec 2026): the own rider's pay for his two drops, in cash -
//   OnlineShopAfterSalesStep settles his runs against this row (it must stay the last row)
$story[] = ['day' => 0, 'do' => 'expense', 'head' => 'delivery', 'amount' => '80', 'note' => 'Rider Rafiq - pay for 2 drops'];

return [
    'kind' => 'ecommerce',

    'company' => [
        'code' => 'DEMOSHOPBD', 'name_en' => 'Kenakata Online Ltd', 'name_bn' => 'কেনাকাটা অনলাইন লিমিটেড',
        'address_en' => 'House 18, Road 7, Tejgaon I/A, Dhaka', 'address_bn' => 'বাড়ি 18, রোড 7, তেজগাঁও শিল্প এলাকা, ঢাকা',
        'phone' => '01000500000', 'email' => 'ecommerce@demo.invalid', 'bin' => null,
        'business_kind' => 'ecommerce',
    ],

    'branches' => [
        ['code' => 'MAIN', 'name_en' => 'Tejgaon fulfilment centre', 'name_bn' => 'তেজগাঁও ফুলফিলমেন্ট সেন্টার', 'address_en' => 'House 18, Road 7, Tejgaon I/A, Dhaka', 'phone' => '01000500001'],
        ['code' => 'DHN', 'name_en' => 'Dhanmondi pickup point', 'name_bn' => 'ধানমন্ডি পিকআপ পয়েন্ট', 'address_en' => 'House 33, Road 27 (old), Dhanmondi, Dhaka', 'phone' => '01000500002'],
    ],

    'user' => ['login' => 'ecommerce', 'name' => 'Kenakata Online (demo)'],

    'categories' => [
        ['code' => 'MEN', 'name_en' => 'Men\'s fashion', 'name_bn' => 'ছেলেদের পোশাক'], ['code' => 'WOMEN', 'name_en' => 'Women\'s fashion', 'name_bn' => 'মেয়েদের পোশাক'],
        ['code' => 'SHOES', 'name_en' => 'Shoes', 'name_bn' => 'জুতা'], ['code' => 'GADGET', 'name_en' => 'Gadgets', 'name_bn' => 'গ্যাজেট'],
        ['code' => 'BAGS', 'name_en' => 'Bags', 'name_bn' => 'ব্যাগ'], ['code' => 'SERVICE', 'name_en' => 'Services', 'name_bn' => 'সেবা'],
    ],
    'brands' => [
        ['code' => 'YELLOW', 'name_en' => 'Yellow'], ['code' => 'ARONG', 'name_en' => 'Aarong'], ['code' => 'APEX', 'name_en' => 'Apex'],
        ['code' => 'QCY', 'name_en' => 'QCY'], ['code' => 'ANKER', 'name_en' => 'Anker'], ['code' => 'GENERIC', 'name_en' => 'Generic'],
    ],

    'products' => $rows,

    'types' => [
        ['code' => 'B2C', 'name_en' => 'Online customer', 'name_bn' => 'অনলাইন গ্রাহক'],
        ['code' => 'B2B', 'name_en' => 'Corporate gifting', 'name_bn' => 'প্রাতিষ্ঠানিক উপহার'],
    ],

    'customers' => [
        ['code' => 'C-001', 'name_en' => 'Brightline Software Ltd', 'name_bn' => 'ব্রাইটলাইন সফটওয়্যার লিমিটেড', 'phone' => '01000510001', 'address_en' => 'Gulshan 1, Dhaka', 'credit_limit' => '150000', 'credit_days' => 30, 'opening_due' => '22000', 'type' => 'B2B'],
        ['code' => 'C-002', 'name_en' => 'Blue Ocean Pharma Ltd', 'name_bn' => 'ব্লু ওশান ফার্মা লিমিটেড', 'phone' => '01000510002', 'address_en' => 'Mohakhali C/A, Dhaka', 'credit_limit' => '150000', 'credit_days' => 30, 'opening_due' => '15000', 'type' => 'B2B'],
        ['code' => 'C-003', 'name_en' => 'Nabila Hossain', 'name_bn' => 'নাবিলা হোসেন', 'phone' => '01000510003', 'address_en' => 'Dhanmondi 15, Dhaka', 'type' => 'B2C'],
        ['code' => 'C-004', 'name_en' => 'Ashik Rahman', 'name_bn' => 'আশিক রহমান', 'phone' => '01000510004', 'address_en' => 'Bashundhara R/A, Dhaka', 'type' => 'B2C'],
    ],

    'suppliers' => [
        ['code' => 'S-001', 'name_en' => 'Garments Supplier (demo)', 'phone' => '01000520001', 'address_en' => 'Mirpur 11, Dhaka', 'contact_person' => 'Mr. Selim', 'opening_due' => '60000'],
        ['code' => 'S-002', 'name_en' => 'Gadget Importer (demo)', 'phone' => '01000520002', 'address_en' => 'Bashundhara City, Panthapath, Dhaka', 'contact_person' => 'Mr. Faisal', 'opening_due' => '35000'],
        ['code' => 'S-003', 'name_en' => 'Shoes and Bags Supplier (demo)', 'phone' => '01000520003', 'address_en' => 'Bangshal, Old Dhaka', 'contact_person' => 'Mr. Alamgir', 'opening_due' => '20000'],
    ],

    'employees' => [
        ['code' => 'E-001', 'name_en' => 'Fahim Chowdhury', 'mobile' => '01000530001', 'department' => 'Management', 'designation' => 'Operations Manager', 'branch' => 'MAIN', 'gender' => 'male', 'joining_date' => '2023-02-01'],
        ['code' => 'E-002', 'name_en' => 'Sadia Islam', 'mobile' => '01000530002', 'department' => 'Customer Care', 'designation' => 'Customer Care Executive', 'branch' => 'MAIN', 'gender' => 'female', 'joining_date' => '2023-05-15'],
        ['code' => 'E-003', 'name_en' => 'Mehedi Hasan', 'mobile' => '01000530003', 'department' => 'Warehouse', 'designation' => 'Picker and Packer', 'branch' => 'MAIN', 'gender' => 'male', 'joining_date' => '2024-01-10'],
        ['code' => 'E-004', 'name_en' => 'Rafiq Uddin', 'mobile' => '01000530004', 'department' => 'Logistics', 'designation' => 'Delivery Rider', 'branch' => 'MAIN', 'gender' => 'male', 'joining_date' => '2024-03-01'],
        ['code' => 'E-005', 'name_en' => 'Jannatul Ferdous', 'mobile' => '01000530005', 'department' => 'Accounts', 'designation' => 'Accountant', 'branch' => 'MAIN', 'gender' => 'female', 'joining_date' => '2023-07-01'],
        ['code' => 'E-006', 'name_en' => 'Tareq Aziz', 'mobile' => '01000530006', 'department' => 'Sales', 'designation' => 'Pickup Point Executive', 'branch' => 'DHN', 'gender' => 'male', 'joining_date' => '2024-06-01'],
    ],

    'opening' => ['cash' => '400000'],

    'story' => $story,

    // অনলাইনের নিজের অংশ আর CRM — commerce:demo আর crm:demo-র পথে
    'extras' => [
        App\Modules\Commerce\Demo\OnlineShopDemoStep::class,
        App\Modules\Commerce\Demo\OnlineShopAfterSalesStep::class,
        App\Modules\Promotion\Demo\CouponDemoStep::class,
        App\Modules\Crm\Demo\CrmDemoStep::class,
    ],
];
