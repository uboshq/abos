<?php

/*
 * ⭐ মোবাইল ও ইলেকট্রনিক্স মেরামতের সার্ভিস সেন্টার — ডেমো বিজনেস (CO, ২০ ডিসেম্বর ২০২৬)।
 * ⓘ দোকানের সাধারণ অংশ এই ফাইলে: খুচরা যন্ত্রাংশ আর এক্সেসরিজ, সেবা-পণ্য (মেরামতের মজুরি), সরবরাহকারী, ক্রয়-বিক্রি, খরচ,
 *   প্রতিদিন দিন বন্ধ। মেরামতের নিজের অংশ (টেকনিশিয়ান, দরের তালিকা, লোনার, মেশিন, এস্টিমেট, চুক্তি, প্রতিটা অবস্থার জব কার্ড)
 *   [[App\Modules\Service\Demo\RepairShopDemoStep]]-এ (নিচে 'extras'), service:demo-র পথে।
 * ⓘ নাম, ঠিকানা কাল্পনিক; ব্র্যান্ড বাজারে যেমন। ফোন সব 010, ইমেইল @demo.invalid; পাসওয়ার্ড কোথাও নেই (CO বসান)।
 *   বিক্রি পণ্যের নিজের দামে (rate নেই)।
 */

$parts = [
    // code, name_en, name_bn, category, brand, unit, purchase, sale, wholesale, opening MAIN/MRP/UTT
    ['SC-101', 'Display assembly - Samsung Galaxy A14', 'ডিসপ্লে - স্যামসাং গ্যালাক্সি A14', 'DISPLAY', 'SAMSUNG', 'PCS', '2600', '3400', '3000', [6, 6, 3]],
    ['SC-102', 'Display assembly - Xiaomi Redmi Note 12', 'ডিসপ্লে - শাওমি রেডমি নোট 12', 'DISPLAY', 'XIAOMI', 'PCS', '2900', '3800', '3350', [6, 6, 3]],
    ['SC-103', 'Display assembly - iPhone 11 (OEM)', 'ডিসপ্লে - আইফোন 11 (OEM)', 'DISPLAY', 'APPLE', 'PCS', '4200', '5600', '4900', [7, 5, 2]],
    ['SC-201', 'Battery - Samsung 5000 mAh', 'ব্যাটারি - স্যামসাং 5000 mAh', 'BATTERY', 'SAMSUNG', 'PCS', '850', '1300', '1050', [15, 8, 8]],
    ['SC-202', 'Battery - iPhone 11', 'ব্যাটারি - আইফোন 11', 'BATTERY', 'APPLE', 'PCS', '1400', '2200', '1800', [10, 8, 5]],
    ['SC-203', 'Battery - Xiaomi BN5D', 'ব্যাটারি - শাওমি BN5D', 'BATTERY', 'XIAOMI', 'PCS', '780', '1200', '980', [15, 8, 8]],
    ['SC-301', 'Charging port flex - Type-C', 'চার্জিং পোর্ট ফ্লেক্স - টাইপ-সি', 'PARTS', 'GENERIC', 'PCS', '180', '350', '260', [40, 20, 20]],
    ['SC-302', 'Back glass - iPhone 11', 'ব্যাক গ্লাস - আইফোন 11', 'PARTS', 'APPLE', 'PCS', '450', '900', '700', [10, 7, 5]],
    ['SC-303', 'Laptop keyboard - HP 15 series', 'ল্যাপটপ কি-বোর্ড - এইচপি 15 সিরিজ', 'PARTS', 'HP', 'PCS', '1300', '2100', '1700', [8, 3, 3]],
    ['SC-401', 'Tempered glass 9D', 'টেম্পার্ড গ্লাস 9D', 'ACCESS', 'GENERIC', 'PCS', '45', '150', '90', [200, 100, 100]],
    ['SC-402', 'Phone back cover (silicone)', 'ফোনের ব্যাক কভার (সিলিকন)', 'ACCESS', 'GENERIC', 'PCS', '60', '200', '120', [150, 80, 80]],
    ['SC-403', 'Anker 20W USB-C charger', 'অ্যাংকার 20W ইউএসবি-সি চার্জার', 'ACCESS', 'ANKER', 'PCS', '1150', '1650', '1400', [30, 15, 15]],
    ['SC-404', 'Type-C cable 1 m', 'টাইপ-সি ক্যাবল 1 মিটার', 'ACCESS', 'GENERIC', 'PCS', '90', '250', '160', [120, 60, 60]],
    ['SC-501', 'Thermal paste 4 g', 'থার্মাল পেস্ট 4 গ্রাম', 'CONSUMABLE', 'GENERIC', 'PCS', '120', '300', '200', [25, 10, 10]],
];

$services = [
    ['SC-901', 'Screen replacement fitting (labour)', 'স্ক্রিন বদলের মজুরি', '600'],
    ['SC-902', 'Battery replacement fitting (labour)', 'ব্যাটারি বদলের মজুরি', '300'],
    ['SC-903', 'Charging port repair (labour)', 'চার্জিং পোর্ট মেরামত (মজুরি)', '400'],
    ['SC-904', 'Software flash / unlock', 'সফটওয়্যার ফ্ল্যাশ / আনলক', '800'],
    ['SC-905', 'Diagnosis fee', 'পরীক্ষার ফি', '200'],
    ['SC-906', 'Laptop servicing and cleaning', 'ল্যাপটপ সার্ভিসিং ও পরিষ্কার', '1200'],
];

$rows = [];
foreach ($parts as [$code, $en, $bn, $cat, $brand, $unit, $buy, $sale, $whole, $open]) {
    $row = ['code' => $code, 'name_en' => $en, 'name_bn' => $bn, 'category' => $cat, 'brand' => $brand, 'unit' => $unit,
        'purchase_price' => $buy, 'sale_price' => $sale, 'wholesale_price' => $whole, 'reorder_level' => 5,
        'opening' => ['MAIN' => $open[0], 'MRP' => $open[1], 'UTT' => $open[2]]];
    // ডিসপ্লে আর ব্যাটারিতে ৯০ দিনের ওয়ারেন্টি
    $rows[] = in_array($cat, ['DISPLAY', 'BATTERY'], true) ? [...$row, 'warranty_days' => 90] : $row;
}
foreach ($services as [$code, $en, $bn, $price]) {
    $rows[] = ['code' => $code, 'name_en' => $en, 'name_bn' => $bn, 'category' => 'SERVICE', 'brand' => 'FIXIT', 'purchase_price' => '1', 'sale_price' => $price, 'service' => true];
}
// ⭐ The shop also sells a few phones with a one-year warranty - the pieces the warranty desk (RMA, claims) works on (CO 20 Dec 2026)
$rows[] = ['code' => 'SC-601', 'name_en' => 'Samsung Galaxy A15 4/128', 'name_bn' => 'স্যামসাং গ্যালাক্সি A15 4/128', 'category' => 'PHONE',
    'brand' => 'SAMSUNG', 'unit' => 'PCS', 'purchase_price' => '17500', 'sale_price' => '19500', 'wholesale_price' => '18600', 'reorder_level' => 1,
    'opening' => ['MAIN' => 4], 'serial_kind' => 'imei', 'warranty_days' => 365,
    'serials' => ['MAIN' => ['357140600099017', '357140600099025', '357140600099033', '357140600099041']]];

/*
 * গল্প — নির্দিষ্ট নিয়মে (এলোমেলো নয়, প্রতিবার একই): ৩০ দিন আগে থেকে আজ।
 * ⓘ রোজ মেরামতের বিল (যন্ত্রাংশ + মজুরি) নগদে, কাউন্টারে এক্সেসরিজ, সপ্তাহে একবার যন্ত্রাংশ কেনা, দুই প্রতিষ্ঠানের বাকি আর আদায়।
 *   দিনের বিক্রি শুরুর মজুদ আর মাঝের ক্রয়ের অনেক নিচে — কোনো সারি মজুদ ছাড়ায় না।
 */
$repairs = [
    [['SC-101', 1], ['SC-901', 1]], [['SC-201', 1], ['SC-902', 1]], [['SC-301', 1], ['SC-903', 1]], [['SC-904', 1]],
    [['SC-102', 1], ['SC-901', 1]], [['SC-203', 1], ['SC-902', 1]], [['SC-905', 1]], [['SC-202', 1], ['SC-902', 1]],
    [['SC-501', 1], ['SC-906', 1]], [['SC-103', 1], ['SC-901', 1]], [['SC-302', 1], ['SC-905', 1]],
];
$counter = [[['SC-401', 2]], [['SC-402', 1], ['SC-401', 1]], [['SC-403', 1]], [['SC-404', 2]], [['SC-401', 1], ['SC-404', 1]]];

$story = [];
for ($day = -30; $day <= 0; $day++) {
    $n = $day + 30;

    if ($n % 7 === 1) {
        $story[] = ['day' => $day, 'do' => 'purchase', 'supplier' => 'S-001', 'lines' => [['SC-101', 4], ['SC-102', 4], ['SC-103', 2], ['SC-201', 6], ['SC-202', 4], ['SC-203', 6]], 'paid' => 'all'];
        $story[] = ['day' => $day, 'do' => 'purchase', 'supplier' => 'S-002', 'lines' => [['SC-401', 80], ['SC-402', 50], ['SC-403', 10], ['SC-404', 40], ['SC-301', 15]], 'paid' => 0];
    }

    // মেরামতের বিল — প্রধান শাখায় দুটো, মিরপুরে একটা, নগদে
    $story[] = ['day' => $day, 'do' => 'sale', 'lines' => $repairs[$n % count($repairs)], 'paid' => 'all'];
    $story[] = ['day' => $day, 'do' => 'sale', 'lines' => $repairs[($n + 4) % count($repairs)], 'paid' => 'all'];
    $story[] = ['day' => $day, 'do' => 'sale', 'branch' => 'MRP', 'lines' => $repairs[($n + 7) % count($repairs)], 'paid' => 'all'];

    // কাউন্টারে এক্সেসরিজ
    $counterSale = count($story);
    $story[] = ['day' => $day, 'do' => 'sale', 'lines' => $counter[$n % count($counter)], 'paid' => 'all'];
    if ($n % 2 === 0) {
        $story[] = ['day' => $day, 'do' => 'sale', 'branch' => 'UTT', 'lines' => $counter[($n + 2) % count($counter)], 'paid' => 'all'];
    }

    // প্রতিষ্ঠানের ল্যাপটপ সার্ভিসিং, বাকিতে
    if ($n % 5 === 3) {
        $story[] = ['day' => $day, 'do' => 'sale', 'customer' => ['C-001', 'C-002'][intdiv($n, 5) % 2], 'lines' => [['SC-906', 2], ['SC-501', 2]], 'paid' => 0];
    }
    if ($n % 10 === 8) {
        $story[] = ['day' => $day, 'do' => 'collect', 'customer' => ['C-001', 'C-002'][intdiv($n, 10) % 2], 'amount' => '5000', 'method' => 'bank'];
    }
    if ($n === 12 || $n === 26) {
        $story[] = ['day' => $day, 'do' => 'pay', 'supplier' => 'S-002', 'amount' => '15000', 'method' => 'bank'];
    }

    if ($n === 1) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'rent', 'amount' => '35000', 'note' => 'Shop rent (three branches)'];
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'salary', 'amount' => '95000', 'note' => 'Technicians and staff salary'];
    }
    if ($n === 16) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'electricity', 'amount' => '6800', 'note' => 'DESCO bill'];
    }
    if ($n % 10 === 5) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'repair', 'amount' => '1500', 'note' => 'Soldering tips and tools'];
    }

    // একটা ফেরত — আজকের কাউন্টারের এক্সেসরিজ, ভুল মডেলের
    if ($n === 20) {
        $story[] = ['day' => $day, 'do' => 'return', 'of' => $counterSale, 'lines' => [[$story[$counterSale]['lines'][0][0], 1]]];
    }

    $story[] = ['day' => $day, 'do' => 'close_day'];
}

/*
 * ⭐ Phones sold with a one-year warranty (CO 20 Dec 2026) - two come back to the warranty desk ([[\App\Modules\Service\Demo\AfterSalesDemoStep]]).
 * ⛔ Only at the very end: an earlier run found its rows by their place, so nothing above moves (the order guard in Story).
 */
$story[] = ['day' => -25, 'do' => 'sale', 'customer' => 'C-003', 'lines' => [['SC-601', 1, null, ['357140600099017']]], 'paid' => 'all'];
$story[] = ['day' => -18, 'do' => 'sale', 'customer' => 'C-004', 'lines' => [['SC-601', 1, null, ['357140600099025']]], 'paid' => 'all'];
$story[] = ['day' => -9, 'do' => 'sale', 'lines' => [['SC-601', 1, null, ['357140600099033']]], 'paid' => 'all'];

return [
    'kind' => 'service',

    'company' => [
        'code' => 'DEMOSERVICE', 'name_en' => 'Fixit Mobile & Electronics Care', 'name_bn' => 'ফিক্সইট মোবাইল অ্যান্ড ইলেকট্রনিক্স কেয়ার',
        'address_en' => 'Shop 3/21, Multiplan Center, Elephant Road, Dhaka', 'address_bn' => 'দোকান 3/21, মাল্টিপ্ল্যান সেন্টার, এলিফ্যান্ট রোড, ঢাকা',
        'phone' => '01000600000', 'email' => 'service@demo.invalid', 'bin' => null,
        'business_kind' => 'service_centre',
    ],

    'branches' => [
        ['code' => 'MAIN', 'name_en' => 'Elephant Road', 'name_bn' => 'এলিফ্যান্ট রোড', 'address_en' => 'Shop 3/21, Multiplan Center, Elephant Road, Dhaka', 'phone' => '01000600001'],
        ['code' => 'MRP', 'name_en' => 'Mirpur 10', 'name_bn' => 'মিরপুর 10', 'address_en' => 'Shah Ali Plaza, Mirpur 10, Dhaka', 'phone' => '01000600002'],
        ['code' => 'UTT', 'name_en' => 'Uttara', 'name_bn' => 'উত্তরা', 'address_en' => 'Rajlakshmi Complex, Sector 3, Uttara, Dhaka', 'phone' => '01000600003'],
    ],

    'user' => ['login' => 'service', 'name' => 'Fixit Service Centre (demo)'],

    'categories' => [
        ['code' => 'DISPLAY', 'name_en' => 'Displays', 'name_bn' => 'ডিসপ্লে'], ['code' => 'BATTERY', 'name_en' => 'Batteries', 'name_bn' => 'ব্যাটারি'],
        ['code' => 'PARTS', 'name_en' => 'Spare parts', 'name_bn' => 'খুচরা যন্ত্রাংশ'], ['code' => 'ACCESS', 'name_en' => 'Accessories', 'name_bn' => 'এক্সেসরিজ'],
        ['code' => 'CONSUMABLE', 'name_en' => 'Workshop consumables', 'name_bn' => 'ওয়ার্কশপের সামগ্রী'], ['code' => 'SERVICE', 'name_en' => 'Repair services', 'name_bn' => 'মেরামত সেবা'],
        ['code' => 'PHONE', 'name_en' => 'Phones', 'name_bn' => 'ফোন'],
    ],
    'brands' => [
        ['code' => 'SAMSUNG', 'name_en' => 'Samsung'], ['code' => 'XIAOMI', 'name_en' => 'Xiaomi'], ['code' => 'APPLE', 'name_en' => 'Apple'],
        ['code' => 'HP', 'name_en' => 'HP'], ['code' => 'ANKER', 'name_en' => 'Anker'], ['code' => 'GENERIC', 'name_en' => 'Generic'], ['code' => 'FIXIT', 'name_en' => 'Fixit'],
    ],

    'products' => $rows,

    'types' => [
        ['code' => 'B2C', 'name_en' => 'Walk-in customer', 'name_bn' => 'সাধারণ গ্রাহক'],
        ['code' => 'B2B', 'name_en' => 'Corporate customer', 'name_bn' => 'প্রাতিষ্ঠানিক গ্রাহক'],
    ],

    'customers' => [
        ['code' => 'C-001', 'name_en' => 'Sunrise Coaching Centre', 'name_bn' => 'সানরাইজ কোচিং সেন্টার', 'phone' => '01000610001', 'address_en' => 'Farmgate, Dhaka', 'credit_limit' => '60000', 'credit_days' => 30, 'opening_due' => '8500', 'type' => 'B2B'],
        ['code' => 'C-002', 'name_en' => 'Lotus Travels Ltd', 'name_bn' => 'লোটাস ট্রাভেলস লিমিটেড', 'phone' => '01000610002', 'address_en' => 'Kemal Ataturk Avenue, Banani, Dhaka', 'credit_limit' => '80000', 'credit_days' => 30, 'opening_due' => '12000', 'type' => 'B2B'],
        ['code' => 'C-003', 'name_en' => 'Rashed Karim', 'name_bn' => 'রাশেদ করিম', 'phone' => '01000610003', 'address_en' => 'Kalabagan, Dhaka', 'type' => 'B2C'],
        ['code' => 'C-004', 'name_en' => 'Sharmin Akter', 'name_bn' => 'শারমিন আক্তার', 'phone' => '01000610004', 'address_en' => 'Mirpur 2, Dhaka', 'type' => 'B2C'],
    ],

    'suppliers' => [
        ['code' => 'S-001', 'name_en' => 'Phone Parts Importer (demo)', 'phone' => '01000620001', 'address_en' => 'Motaleb Plaza, Hatirpool, Dhaka', 'contact_person' => 'Mr. Jewel', 'opening_due' => '45000'],
        ['code' => 'S-002', 'name_en' => 'Accessories Wholesaler (demo)', 'phone' => '01000620002', 'address_en' => 'Patuatuly, Dhaka', 'contact_person' => 'Mr. Babul', 'opening_due' => '18000'],
    ],

    'employees' => [
        ['code' => 'E-001', 'name_en' => 'Kamrul Hasan', 'mobile' => '01000630001', 'department' => 'Management', 'designation' => 'Centre Manager', 'branch' => 'MAIN', 'gender' => 'male', 'joining_date' => '2023-01-10'],
        ['code' => 'E-002', 'name_en' => 'Rumana Parvin', 'mobile' => '01000630002', 'department' => 'Front Desk', 'designation' => 'Service Desk Officer', 'branch' => 'MAIN', 'gender' => 'female', 'joining_date' => '2023-04-01'],
        ['code' => 'E-003', 'name_en' => 'Shohag Mia', 'mobile' => '01000630003', 'department' => 'Workshop', 'designation' => 'Senior Technician', 'branch' => 'MAIN', 'gender' => 'male', 'joining_date' => '2022-08-15'],
        ['code' => 'E-004', 'name_en' => 'Nayeem Islam', 'mobile' => '01000630004', 'department' => 'Workshop', 'designation' => 'Technician', 'branch' => 'MRP', 'gender' => 'male', 'joining_date' => '2024-02-01'],
        ['code' => 'E-005', 'name_en' => 'Tania Sultana', 'mobile' => '01000630005', 'department' => 'Accounts', 'designation' => 'Accountant', 'branch' => 'MAIN', 'gender' => 'female', 'joining_date' => '2023-06-01'],
        ['code' => 'E-006', 'name_en' => 'Habib Rahman', 'mobile' => '01000630006', 'department' => 'Workshop', 'designation' => 'Technician', 'branch' => 'UTT', 'gender' => 'male', 'joining_date' => '2024-07-15'],
    ],

    'opening' => ['cash' => '300000'],

    'story' => $story,

    // মেরামতের নিজের অংশ — service:demo-র পথে
    'extras' => [
        App\Modules\Service\Demo\RepairShopDemoStep::class,
        App\Modules\Service\Demo\AfterSalesDemoStep::class,
    ],
];
