<?php

/*
 * ⭐ FMCG ডিপো / ডিস্ট্রিবিউটর — ডেমো বিজনেস (মালিক, ১৯ ডিসেম্বর ২০২৬; CO)।
 * ⓘ ব্র্যান্ড বাজারে যেমন; ডিপো, গ্রাহক আর সরবরাহকারীর নাম কাল্পনিক। ফোন 010, ইমেইল @demo.invalid, পাসওয়ার্ড কোথাও নেই।
 * ⓘ গল্প ৬০ দিনের: প্রতি ১০ দিনে কোম্পানি থেকে মাল, রোজ দোকানে পাইকারি বিক্রি (বাকিতে, সীমার ভেতরে), সাপ্তাহিক আদায়,
 *   সরবরাহকারীকে পরিশোধ, মাসের খরচ, দুটো ফেরত, প্রতিদিন দিন বন্ধ। বিক্রি পণ্যের নিজের পাইকারি দরে (rate নেই)।
 */

$products = [
    // code, name_en, name_bn, category, brand, unit, purchase, sale (MRP), wholesale, expiry days, opening MAIN/NGJ/GZP
    ['FM-001', 'Teer Soybean Oil 5 L', 'তীর সয়াবিন তেল ৫ লিটার', 'OIL', 'TEER', 'BTL', '820', '890', '850', 365, [300, 120, 100]],
    ['FM-002', 'Teer Soybean Oil 1 L', 'তীর সয়াবিন তেল ১ লিটার', 'OIL', 'TEER', 'BTL', '168', '185', '175', 365, [600, 240, 200]],
    ['FM-003', 'Fresh Atta 2 kg', 'ফ্রেশ আটা ২ কেজি', 'FLOUR', 'FRESH', 'PKT', '118', '130', '123', 180, [500, 200, 200]],
    ['FM-004', 'Pran Mango Juice 250 ml', 'প্রাণ ম্যাঙ্গো জুস ২৫০ মিলি', 'DRINK', 'PRAN', 'PCS', '22', '30', '25', 270, [1500, 600, 600]],
    ['FM-005', 'Pran Chanachur 300 g', 'প্রাণ চানাচুর ৩০০ গ্রাম', 'SNACK', 'PRAN', 'PKT', '62', '75', '67', 180, [800, 300, 300]],
    ['FM-006', 'Radhuni Turmeric Powder 200 g', 'রাঁধুনী হলুদ গুঁড়া ২০০ গ্রাম', 'SPICE', 'RADHUNI', 'PKT', '78', '95', '84', 365, [400, 150, 150]],
    ['FM-007', 'Radhuni Chilli Powder 200 g', 'রাঁধুনী মরিচ গুঁড়া ২০০ গ্রাম', 'SPICE', 'RADHUNI', 'PKT', '88', '105', '94', 365, [400, 150, 150]],
    ['FM-008', 'ACI Pure Salt 1 kg', 'এসিআই পিওর লবণ ১ কেজি', 'SALT', 'ACI', 'PKT', '36', '42', '38', 720, [1000, 400, 400]],
    ['FM-009', 'Lux Soap 150 g', 'লাক্স সাবান ১৫০ গ্রাম', 'SOAP', 'LUX', 'PCS', '62', '75', '67', 730, [900, 350, 300]],
    ['FM-010', 'Wheel Washing Powder 1 kg', 'হুইল ওয়াশিং পাউডার ১ কেজি', 'DETERGENT', 'WHEEL', 'PKT', '118', '135', '125', 730, [600, 250, 200]],
    ['FM-011', 'Fresh Sugar 1 kg', 'ফ্রেশ চিনি ১ কেজি', 'SUGAR', 'FRESH', 'PKT', '128', '140', '133', 540, [700, 300, 250]],
    ['FM-012', 'Ispahani Mirzapore Tea 400 g', 'ইস্পাহানি মির্জাপুর চা ৪০০ গ্রাম', 'TEA', 'ISPAHANI', 'PKT', '205', '235', '218', 540, [350, 120, 120]],
    ['FM-013', 'Dano Full Cream Milk Powder 500 g', 'ডানো ফুল ক্রিম দুধ ৫০০ গ্রাম', 'MILK', 'DANO', 'PKT', '410', '460', '432', 365, [250, 100, 80]],
    ['FM-014', 'Sunsilk Shampoo 180 ml', 'সানসিল্ক শ্যাম্পু ১৮০ মিলি', 'HAIR', 'SUNSILK', 'BTL', '215', '250', '230', 730, [300, 120, 100]],
    ['FM-015', 'Pepsodent Toothpaste 200 g', 'পেপসোডেন্ট টুথপেস্ট ২০০ গ্রাম', 'ORAL', 'PEPSODENT', 'PCS', '128', '150', '137', 730, [500, 200, 150]],
    ['FM-016', 'Olympic Energy Plus Biscuit', 'অলিম্পিক এনার্জি প্লাস বিস্কুট', 'SNACK', 'OLYMPIC', 'PKT', '12', '15', '13', 240, [2000, 800, 800]],
];

$rows = [];
foreach ($products as [$code, $en, $bn, $cat, $brand, $unit, $buy, $mrp, $whole, $exp, $open]) {
    $rows[] = ['code' => $code, 'name_en' => $en, 'name_bn' => $bn, 'category' => $cat, 'brand' => $brand, 'unit' => $unit,
        'purchase_price' => $buy, 'sale_price' => $mrp, 'wholesale_price' => $whole, 'mrp' => $mrp, 'reorder_level' => 50,
        'batch' => true, 'expiry_days' => $exp, 'opening' => ['MAIN' => $open[0], 'NGJ' => $open[1], 'GZP' => $open[2]]];
}

$shops = ['C-001', 'C-002', 'C-003', 'C-004', 'C-005', 'C-006', 'C-007', 'C-008'];
$principal = ['FM-001' => 'S-001', 'FM-002' => 'S-001', 'FM-003' => 'S-002', 'FM-011' => 'S-002', 'FM-004' => 'S-003', 'FM-005' => 'S-003',
    'FM-016' => 'S-003', 'FM-006' => 'S-004', 'FM-007' => 'S-004', 'FM-008' => 'S-004', 'FM-012' => 'S-004', 'FM-013' => 'S-004',
    'FM-009' => 'S-005', 'FM-010' => 'S-005', 'FM-014' => 'S-005', 'FM-015' => 'S-005'];

/*
 * গল্প — নির্দিষ্ট নিয়মে বানানো (এলোমেলো নয়, তাই প্রতিবার একই): ৬০ দিন আগে থেকে আজ পর্যন্ত।
 * ⓘ প্রতিদিনের মোট বিক্রি শুরুর মজুদ আর মাঝের ক্রয়ের অনেক নিচে থাকে, তাই কোনো সারি মজুদ ছাড়ায় না।
 */
$story = [];
$saleIndex = [];
for ($day = -60; $day <= 0; $day++) {
    $n = $day + 60;

    // প্রতি ১০ দিনে প্রতিটা প্রিন্সিপালের কাছ থেকে মাল — অর্ধেক নগদে, বাকি বাকিতে
    if ($n % 10 === 2) {
        foreach (['S-001', 'S-002', 'S-003', 'S-004', 'S-005'] as $k => $sup) {
            $lines = [];
            foreach ($principal as $p => $s) {
                if ($s === $sup) {
                    $lines[] = [$p, in_array($p, ['FM-004', 'FM-016'], true) ? 600 : 120];
                }
            }
            $story[] = ['day' => $day, 'do' => 'purchase', 'supplier' => $sup, 'lines' => $lines, 'paid' => 0]; // ⓘ বড় চালান বাকিতে — পরিশোধ ব্যাংকে, নিচে (টিলে এত নগদ থাকে না)
        }
    }

    // রোজ তিনটা দোকানে পাইকারি চালান-বিল (বাকিতে বা আংশিক)
    for ($j = 0; $j < 3; $j++) {
        $shop = $shops[($n * 3 + $j) % count($shops)];
        $a = $products[($n + $j * 5) % count($products)][0];
        $b = $products[($n * 2 + $j * 3 + 1) % count($products)][0];
        $lines = $a === $b ? [[$a, 12]] : [[$a, 12], [$b, 6]];
        $saleIndex[] = count($story);
        $story[] = ['day' => $day, 'do' => 'sale', 'customer' => $shop, 'price' => 'wholesale', 'lines' => $lines,
            'paid' => $j === 0 ? 'all' : ($j === 1 ? '1000' : 0)];
    }

    // দিনে একটা কাউন্টার-বিক্রি (ডিপোর গেটে খুচরা ক্রেতা, নগদে)
    $story[] = ['day' => $day, 'do' => 'sale', 'lines' => [[$products[$n % count($products)][0], 2]], 'paid' => 'all'];

    // রোজ দুই দোকান থেকে আদায় (SR-এর হাতে নগদ, একটা ব্যাংকে) — বাকি যেন মেয়াদ না পেরোয়
    if ($n > 0) {
        $story[] = ['day' => $day, 'do' => 'collect', 'customer' => $shops[$n % count($shops)], 'amount' => '7000'];
        $story[] = ['day' => $day, 'do' => 'collect', 'customer' => $shops[($n + 4) % count($shops)], 'amount' => '6000', 'method' => 'bank'];
    }

    // প্রিন্সিপালকে পরিশোধ
    if ($n % 5 === 4) {
        $story[] = ['day' => $day, 'do' => 'pay', 'supplier' => ['S-001', 'S-002', 'S-003', 'S-004', 'S-005'][intdiv($n, 5) % 5], 'amount' => '40000', 'method' => 'bank'];
    }

    // মাসের খরচ
    if ($n === 1 || $n === 31) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'rent', 'amount' => '45000', 'note' => 'Tejgaon depot rent'];
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'salary', 'amount' => '120000', 'note' => 'Staff salary'];
    }
    if ($n % 15 === 9) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'transport', 'amount' => '8500', 'note' => 'Delivery van fuel'];
    }
    if ($n === 20 || $n === 50) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'electricity', 'amount' => '9200', 'note' => 'DESCO bill'];
    }

    // দুটো ফেরত — দোকান ভাঙা কার্টন ফেরত দিল
    if ($n === 25 || $n === 45) {
        $story[] = ['day' => $day, 'do' => 'return', 'of' => $saleIndex[count($saleIndex) - 6],
            'lines' => [[$story[$saleIndex[count($saleIndex) - 6]]['lines'][0][0], 2]]];
    }

    $story[] = ['day' => $day, 'do' => 'close_day'];
}

/*
 * ⭐ The depot's own papers (CO 20 Dec 2026) - PO → GRN → bill, SO → challan → bill, and the dealer's delivery orders.
 * ⛔ Only at the very end: an earlier run found its rows by their place, so nothing above moves (the order guard in Story).
 * ⓘ Orders at the price the system gives the shop (no rate); one order stops at the challan and one at the order, and the two DOs
 *   wait on the depot desk - so the open lists show real papers waiting.
 */
$story[] = ['day' => -2, 'do' => 'po', 'supplier' => 'S-001', 'lines' => [['FM-001', 60], ['FM-002', 120]]];
$story[] = ['day' => -2, 'do' => 'order', 'customer' => 'C-002', 'lines' => [['FM-001', 10], ['FM-002', 20]]];
$story[] = ['day' => -1, 'do' => 'po', 'supplier' => 'S-003', 'lines' => [['FM-004', 300], ['FM-016', 400]]];
$story[] = ['day' => -1, 'do' => 'order', 'customer' => 'C-005', 'lines' => [['FM-004', 60], ['FM-016', 100]]];
$story[] = ['day' => 0, 'do' => 'order', 'customer' => 'C-008', 'lines' => [['FM-011', 20], ['FM-003', 20]], 'until' => 'challan'];
$story[] = ['day' => 0, 'do' => 'order', 'customer' => 'C-003', 'lines' => [['FM-005', 24]], 'until' => 'order'];
$story[] = ['day' => 0, 'do' => 'do', 'customer' => 'C-002', 'lines' => [['FM-009', 24], ['FM-010', 12]]];
$story[] = ['day' => 0, 'do' => 'do', 'customer' => 'C-005', 'lines' => [['FM-012', 10]]];
$story[] = ['day' => 0, 'do' => 'po', 'supplier' => 'S-005', 'lines' => [['FM-014', 60], ['FM-015', 100]]];

return [
    'kind' => 'depot',

    'company' => [
        'code' => 'DEMOFMCG', 'name_en' => 'Meghna Consumer Distribution Ltd', 'name_bn' => 'মেঘনা কনজিউমার ডিস্ট্রিবিউশন লিমিটেড',
        'address_en' => 'Plot 14, Tejgaon Industrial Area, Dhaka', 'address_bn' => 'প্লট ১৪, তেজগাঁও শিল্প এলাকা, ঢাকা',
        'phone' => '01000700000', 'email' => 'depot@demo.invalid', 'bin' => null,
        'business_kind' => 'distributor',
    ],

    'branches' => [
        ['code' => 'MAIN', 'name_en' => 'Tejgaon Depot', 'name_bn' => 'তেজগাঁও ডিপো', 'address_en' => 'Plot 14, Tejgaon Industrial Area, Dhaka', 'phone' => '01000700001'],
        ['code' => 'NGJ', 'name_en' => 'Narayanganj Depot', 'name_bn' => 'নারায়ণগঞ্জ ডিপো', 'address_en' => 'BSCIC Road, Fatullah, Narayanganj', 'phone' => '01000700002'],
        ['code' => 'GZP', 'name_en' => 'Gazipur Depot', 'name_bn' => 'গাজীপুর ডিপো', 'address_en' => 'Board Bazar, Gazipur', 'phone' => '01000700003'],
    ],

    'user' => ['login' => 'depot', 'name' => 'Meghna Distribution (demo)'],

    'categories' => [
        ['code' => 'OIL', 'name_en' => 'Edible oil', 'name_bn' => 'ভোজ্য তেল'], ['code' => 'FLOUR', 'name_en' => 'Flour', 'name_bn' => 'আটা-ময়দা'],
        ['code' => 'DRINK', 'name_en' => 'Drinks', 'name_bn' => 'পানীয়'], ['code' => 'SNACK', 'name_en' => 'Snacks & biscuits', 'name_bn' => 'চানাচুর-বিস্কুট'],
        ['code' => 'SPICE', 'name_en' => 'Spices', 'name_bn' => 'মসলা'], ['code' => 'SALT', 'name_en' => 'Salt', 'name_bn' => 'লবণ'],
        ['code' => 'SOAP', 'name_en' => 'Soap', 'name_bn' => 'সাবান'], ['code' => 'DETERGENT', 'name_en' => 'Detergent', 'name_bn' => 'ডিটারজেন্ট'],
        ['code' => 'SUGAR', 'name_en' => 'Sugar', 'name_bn' => 'চিনি'], ['code' => 'TEA', 'name_en' => 'Tea', 'name_bn' => 'চা'],
        ['code' => 'MILK', 'name_en' => 'Milk powder', 'name_bn' => 'গুঁড়া দুধ'], ['code' => 'HAIR', 'name_en' => 'Hair care', 'name_bn' => 'চুলের যত্ন'],
        ['code' => 'ORAL', 'name_en' => 'Oral care', 'name_bn' => 'দাঁতের যত্ন'],
    ],
    'brands' => [
        ['code' => 'TEER', 'name_en' => 'Teer'], ['code' => 'FRESH', 'name_en' => 'Fresh'], ['code' => 'PRAN', 'name_en' => 'Pran'],
        ['code' => 'RADHUNI', 'name_en' => 'Radhuni'], ['code' => 'ACI', 'name_en' => 'ACI'], ['code' => 'LUX', 'name_en' => 'Lux'],
        ['code' => 'WHEEL', 'name_en' => 'Wheel'], ['code' => 'ISPAHANI', 'name_en' => 'Ispahani'], ['code' => 'DANO', 'name_en' => 'Dano'],
        ['code' => 'SUNSILK', 'name_en' => 'Sunsilk'], ['code' => 'PEPSODENT', 'name_en' => 'Pepsodent'], ['code' => 'OLYMPIC', 'name_en' => 'Olympic'],
    ],

    'products' => $rows,

    'types' => [
        ['code' => 'RETAILER', 'name_en' => 'Retailer', 'name_bn' => 'খুচরা দোকান'],
        ['code' => 'SUBDEALER', 'name_en' => 'Sub-dealer', 'name_bn' => 'সাব-ডিলার'],
    ],

    'customers' => [
        ['code' => 'C-001', 'name_en' => 'Bismillah General Store', 'name_bn' => 'বিসমিল্লাহ জেনারেল স্টোর', 'phone' => '01000710001', 'address_en' => 'Tejkunipara, Tejgaon, Dhaka', 'credit_limit' => '80000', 'credit_days' => 60, 'opening_due' => '12500', 'type' => 'RETAILER'],
        ['code' => 'C-002', 'name_en' => 'Maa Enterprise', 'name_bn' => 'মা এন্টারপ্রাইজ', 'phone' => '01000710002', 'address_en' => 'Karwan Bazar, Dhaka', 'credit_limit' => '150000', 'credit_days' => 60, 'opening_due' => '38000', 'type' => 'SUBDEALER'],
        ['code' => 'C-003', 'name_en' => 'Rahman Departmental Store', 'name_bn' => 'রহমান ডিপার্টমেন্টাল স্টোর', 'phone' => '01000710003', 'address_en' => 'Moghbazar, Dhaka', 'credit_limit' => '100000', 'credit_days' => 60, 'opening_due' => '21000', 'type' => 'RETAILER'],
        ['code' => 'C-004', 'name_en' => 'Shapla Mudi Ghar', 'name_bn' => 'শাপলা মুদি ঘর', 'phone' => '01000710004', 'address_en' => 'Tejturi Bazar, Dhaka', 'credit_limit' => '50000', 'credit_days' => 60, 'opening_due' => '7800', 'type' => 'RETAILER'],
        ['code' => 'C-005', 'name_en' => 'New Al-Amin Traders', 'name_bn' => 'নিউ আল-আমিন ট্রেডার্স', 'phone' => '01000710005', 'address_en' => 'Malibagh, Dhaka', 'credit_limit' => '200000', 'credit_days' => 60, 'opening_due' => '54000', 'type' => 'SUBDEALER'],
        ['code' => 'C-006', 'name_en' => 'Jonaki Store', 'name_bn' => 'জোনাকি স্টোর', 'phone' => '01000710006', 'address_en' => 'Nakhalpara, Dhaka', 'credit_limit' => '40000', 'credit_days' => 60, 'opening_due' => '0', 'type' => 'RETAILER'],
        ['code' => 'C-007', 'name_en' => 'Bhai Bhai Store', 'name_bn' => 'ভাই ভাই স্টোর', 'phone' => '01000710007', 'address_en' => 'Rampura, Dhaka', 'credit_limit' => '60000', 'credit_days' => 60, 'opening_due' => '9400', 'type' => 'RETAILER'],
        ['code' => 'C-008', 'name_en' => 'Sonar Bangla Super Store', 'name_bn' => 'সোনার বাংলা সুপার স্টোর', 'phone' => '01000710008', 'address_en' => 'Banasree, Dhaka', 'credit_limit' => '120000', 'credit_days' => 60, 'opening_due' => '26500', 'type' => 'RETAILER'],
    ],

    'suppliers' => [
        ['code' => 'S-001', 'name_en' => 'Edible Oil Principal (demo)', 'phone' => '01000720001', 'address_en' => 'Gulshan Avenue, Dhaka', 'contact_person' => 'Mr. Hasan', 'opening_due' => '180000'],
        ['code' => 'S-002', 'name_en' => 'Flour & Sugar Principal (demo)', 'phone' => '01000720002', 'address_en' => 'Motijheel C/A, Dhaka', 'contact_person' => 'Mr. Kabir', 'opening_due' => '95000'],
        ['code' => 'S-003', 'name_en' => 'Foods & Beverage Principal (demo)', 'phone' => '01000720003', 'address_en' => 'Badda, Dhaka', 'contact_person' => 'Mr. Sohel', 'opening_due' => '60000'],
        ['code' => 'S-004', 'name_en' => 'Spice & Grocery Principal (demo)', 'phone' => '01000720004', 'address_en' => 'Tejgaon, Dhaka', 'contact_person' => 'Ms. Nasrin', 'opening_due' => '72000'],
        ['code' => 'S-005', 'name_en' => 'Home & Personal Care Principal (demo)', 'phone' => '01000720005', 'address_en' => 'Kalurghat, Chattogram', 'contact_person' => 'Mr. Imran', 'opening_due' => '110000'],
    ],

    'employees' => [
        ['code' => 'E-001', 'name_en' => 'Mizanur Rahman', 'mobile' => '01000730001', 'department' => 'Management', 'designation' => 'Depot Manager', 'branch' => 'MAIN', 'gender' => 'male', 'joining_date' => '2023-03-01'],
        ['code' => 'E-002', 'name_en' => 'Farhana Yasmin', 'mobile' => '01000730002', 'department' => 'Accounts', 'designation' => 'Accountant', 'branch' => 'MAIN', 'gender' => 'female', 'joining_date' => '2023-06-15'],
        ['code' => 'E-003', 'name_en' => 'Sumon Mia', 'mobile' => '01000730003', 'department' => 'Sales', 'designation' => 'Sales Representative', 'branch' => 'MAIN', 'gender' => 'male', 'joining_date' => '2024-01-10'],
        ['code' => 'E-004', 'name_en' => 'Rakib Hossain', 'mobile' => '01000730004', 'department' => 'Sales', 'designation' => 'Sales Representative', 'branch' => 'NGJ', 'gender' => 'male', 'joining_date' => '2024-02-01'],
        ['code' => 'E-005', 'name_en' => 'Jahid Hasan', 'mobile' => '01000730005', 'department' => 'Warehouse', 'designation' => 'Storekeeper', 'branch' => 'MAIN', 'gender' => 'male', 'joining_date' => '2023-09-01'],
        ['code' => 'E-006', 'name_en' => 'Abdul Kader', 'mobile' => '01000730006', 'department' => 'Logistics', 'designation' => 'Delivery Man', 'branch' => 'GZP', 'gender' => 'male', 'joining_date' => '2024-05-20'],
    ],

    'opening' => ['cash' => '1500000'],

    'story' => $story,

    'extras' => [
    ],
];
