<?php

/*
 * ⭐ মূল ডেমো কোম্পানি — Univer Technologies Ltd, সব মডিউল (ফুল অ্যাক্সেস) (মালিক, ১৯ ডিসেম্বর ২০২৬; CO)।
 * ⓘ অফিসিয়াল ডেমো এখানে; ডেমোর সুপার অ্যাডমিন এখানে যুক্ত হন (পাসওয়ার্ড কোডে নেই)। শাখা: Head Office আর Dhaka Branch।
 * ⓘ পণ্য মিশ্র — সিরিয়ালওয়ালা যন্ত্র, লট-মেয়াদের মাল, আর সেবা — যাতে এক কোম্পানিতেই সব পথ দেখা যায়।
 */

$story = [];
$sales = [
    ['UT-101', 1], ['UT-201', 3], ['UT-202', 2], ['UT-301', 1], ['UT-203', 4], ['UT-102', 1], ['UT-204', 2],
];
for ($day = -30; $day <= 0; $day++) {
    $n = $day + 30;

    if ($n % 10 === 1) {
        $story[] = ['day' => $day, 'do' => 'purchase', 'supplier' => 'S-002', 'lines' => [['UT-201', 40], ['UT-202', 30], ['UT-203', 60], ['UT-204', 40]], 'paid' => 'all'];
    }

    // খুচরা দুটো, নগদে
    foreach ([0, 3] as $j) {
        [$p, $q] = $sales[($n + $j) % count($sales)];
        if (! in_array($p, ['UT-101', 'UT-102'], true)) {
            $story[] = ['day' => $day, 'do' => 'sale', 'lines' => [[$p, $q]], 'paid' => 'all'];
        }
    }

    // প্রতিষ্ঠানে পাইকারি, বাকিতে
    if ($n % 3 === 0) {
        $story[] = ['day' => $day, 'do' => 'sale', 'customer' => ['C-001', 'C-002', 'C-003'][intdiv($n, 3) % 3], 'price' => 'wholesale',
            'lines' => [['UT-201', 6], ['UT-203', 10]], 'paid' => 0];
    }

    // সেবা — সফটওয়্যার সেটআপ
    if ($n % 6 === 2) {
        $story[] = ['day' => $day, 'do' => 'sale', 'customer' => 'C-002', 'lines' => [['UT-301', 1]], 'paid' => 'all'];
    }

    if ($n % 7 === 4) {
        $story[] = ['day' => $day, 'do' => 'collect', 'customer' => ['C-001', 'C-003'][intdiv($n, 7) % 2], 'amount' => '15000', 'method' => 'bank'];
    }
    if ($n === 12 || $n === 26) {
        $story[] = ['day' => $day, 'do' => 'pay', 'supplier' => 'S-001', 'amount' => '60000', 'method' => 'bank'];
    }
    if ($n === 1) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'rent', 'amount' => '85000', 'note' => 'Head office rent'];
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'salary', 'amount' => '260000', 'note' => 'Staff salary'];
    }
    if ($n === 15) {
        $story[] = ['day' => $day, 'do' => 'expense', 'head' => 'electricity', 'amount' => '14500', 'note' => 'DESCO bill'];
    }

    $story[] = ['day' => $day, 'do' => 'close_day'];
}

/*
 * ⭐ The office papers (CO 20 Dec 2026) - PO → GRN → bill, SO → challan → bill, a delivery order; goods without pieces only
 *   (a serial laptop and the service day go on purchase and sale rows).
 * ⛔ Only at the very end: an earlier run found its rows by their place, so nothing above moves (the order guard in Story).
 */
$story[] = ['day' => -2, 'do' => 'po', 'supplier' => 'S-002', 'lines' => [['UT-201', 30], ['UT-204', 10]]];
$story[] = ['day' => -2, 'do' => 'order', 'customer' => 'C-001', 'lines' => [['UT-201', 10], ['UT-204', 4]]];
$story[] = ['day' => -1, 'do' => 'order', 'customer' => 'C-002', 'lines' => [['UT-202', 8], ['UT-203', 20]], 'until' => 'challan'];
$story[] = ['day' => 0, 'do' => 'order', 'customer' => 'C-003', 'lines' => [['UT-204', 2]], 'until' => 'order'];
$story[] = ['day' => 0, 'do' => 'do', 'customer' => 'C-002', 'lines' => [['UT-201', 6], ['UT-203', 12]]];
$story[] = ['day' => 0, 'do' => 'po', 'supplier' => 'S-002', 'lines' => [['UT-202', 20], ['UT-203', 50]]];

return [
    'kind' => 'main',

    'company' => [
        'code' => 'DEMOUNIVER', 'name_en' => 'Univer Technologies Ltd', 'name_bn' => 'ইউনিভার টেকনোলজিস লিমিটেড',
        'address_en' => 'Level 7, House 52, Road 11, Banani, Dhaka', 'address_bn' => 'লেভেল ৭, বাড়ি ৫২, রোড ১১, বনানী, ঢাকা',
        'phone' => '01000900000', 'email' => 'univer@demo.invalid', 'bin' => null,
        'business_kind' => 'full',
    ],

    'branches' => [
        ['code' => 'MAIN', 'name_en' => 'Head Office', 'name_bn' => 'হেড অফিস', 'address_en' => 'Level 7, House 52, Road 11, Banani, Dhaka', 'phone' => '01000900001'],
        ['code' => 'DHK', 'name_en' => 'Dhaka Branch', 'name_bn' => 'ঢাকা শাখা', 'address_en' => 'Shop 214, Bashundhara City, Panthapath, Dhaka', 'phone' => '01000900002'],
    ],

    'user' => ['login' => 'univer', 'name' => 'Univer Technologies (demo)'],

    'categories' => [
        ['code' => 'LAPTOP', 'name_en' => 'Laptops', 'name_bn' => 'ল্যাপটপ'],
        ['code' => 'ACCESS', 'name_en' => 'Accessories', 'name_bn' => 'এক্সেসরিজ'],
        ['code' => 'SERVICE', 'name_en' => 'Services', 'name_bn' => 'সেবা'],
    ],
    'brands' => [
        ['code' => 'HP', 'name_en' => 'HP'], ['code' => 'LENOVO', 'name_en' => 'Lenovo'], ['code' => 'LOGITECH', 'name_en' => 'Logitech'],
        ['code' => 'TPLINK', 'name_en' => 'TP-Link'], ['code' => 'UNIVER', 'name_en' => 'Univer'],
    ],

    'products' => [
        ['code' => 'UT-101', 'name_en' => 'HP ProBook 440 G10 i5', 'category' => 'LAPTOP', 'brand' => 'HP', 'purchase_price' => '82000', 'sale_price' => '92000',
            'wholesale_price' => '87500', 'warranty_days' => 730, 'serial_kind' => 'serial',
            'serials' => ['MAIN' => ['5CG3400A11', '5CG3400A12', '5CG3400A13'], 'DHK' => ['5CG3400A14', '5CG3400A15']], 'opening' => ['MAIN' => 3, 'DHK' => 2]],
        ['code' => 'UT-102', 'name_en' => 'Lenovo IdeaPad Slim 3 Ryzen 5', 'category' => 'LAPTOP', 'brand' => 'LENOVO', 'purchase_price' => '61000', 'sale_price' => '68500',
            'wholesale_price' => '65000', 'warranty_days' => 730, 'serial_kind' => 'serial',
            'serials' => ['MAIN' => ['PF4KX201', 'PF4KX202'], 'DHK' => ['PF4KX203', 'PF4KX204']], 'opening' => ['MAIN' => 2, 'DHK' => 2]],
        ['code' => 'UT-201', 'name_en' => 'Logitech M171 Wireless Mouse', 'category' => 'ACCESS', 'brand' => 'LOGITECH', 'purchase_price' => '780', 'sale_price' => '950',
            'wholesale_price' => '860', 'warranty_days' => 365, 'opening' => ['MAIN' => 80, 'DHK' => 40]],
        ['code' => 'UT-202', 'name_en' => 'Logitech K120 Keyboard', 'category' => 'ACCESS', 'brand' => 'LOGITECH', 'purchase_price' => '620', 'sale_price' => '750',
            'wholesale_price' => '690', 'warranty_days' => 365, 'opening' => ['MAIN' => 60, 'DHK' => 30]],
        ['code' => 'UT-203', 'name_en' => 'TP-Link Cat6 Patch Cable 3 m', 'category' => 'ACCESS', 'brand' => 'TPLINK', 'purchase_price' => '140', 'sale_price' => '200',
            'wholesale_price' => '170', 'opening' => ['MAIN' => 200, 'DHK' => 100]],
        ['code' => 'UT-204', 'name_en' => 'TP-Link Archer C6 Router', 'category' => 'ACCESS', 'brand' => 'TPLINK', 'purchase_price' => '3300', 'sale_price' => '3900',
            'wholesale_price' => '3600', 'warranty_days' => 1095, 'opening' => ['MAIN' => 40, 'DHK' => 20]],
        ['code' => 'UT-301', 'name_en' => 'Software setup & training (per day)', 'category' => 'SERVICE', 'brand' => 'UNIVER', 'purchase_price' => '1', 'sale_price' => '15000', 'service' => true],
    ],

    'types' => [
        ['code' => 'B2C', 'name_en' => 'Retail customer', 'name_bn' => 'খুচরা গ্রাহক'],
        ['code' => 'B2B', 'name_en' => 'Corporate customer', 'name_bn' => 'প্রাতিষ্ঠানিক গ্রাহক'],
    ],

    'customers' => [
        ['code' => 'C-001', 'name_en' => 'Green Field School', 'name_bn' => 'গ্রিন ফিল্ড স্কুল', 'phone' => '01000910001', 'address_en' => 'Uttara Sector 4, Dhaka', 'credit_limit' => '300000', 'credit_days' => 30, 'opening_due' => '45000', 'type' => 'B2B'],
        ['code' => 'C-002', 'name_en' => 'Nodi Garments Ltd', 'name_bn' => 'নদী গার্মেন্টস লিমিটেড', 'phone' => '01000910002', 'address_en' => 'Ashulia, Savar', 'credit_limit' => '500000', 'credit_days' => 45, 'opening_due' => '120000', 'type' => 'B2B'],
        ['code' => 'C-003', 'name_en' => 'Sheba Diagnostic Centre', 'name_bn' => 'সেবা ডায়াগনস্টিক সেন্টার', 'phone' => '01000910003', 'address_en' => 'Dhanmondi 27, Dhaka', 'credit_limit' => '200000', 'credit_days' => 30, 'opening_due' => '30000', 'type' => 'B2B'],
        ['code' => 'C-004', 'name_en' => 'Tanvir Ahmed', 'name_bn' => 'তানভীর আহমেদ', 'phone' => '01000910004', 'address_en' => 'Mohakhali DOHS, Dhaka', 'type' => 'B2C'],
    ],

    'suppliers' => [
        ['code' => 'S-001', 'name_en' => 'Computer Importer (demo)', 'phone' => '01000920001', 'address_en' => 'IDB Bhaban, Agargaon, Dhaka', 'contact_person' => 'Mr. Rafiq', 'opening_due' => '250000'],
        ['code' => 'S-002', 'name_en' => 'Accessories Wholesaler (demo)', 'phone' => '01000920002', 'address_en' => 'Multiplan Center, Elephant Road, Dhaka', 'contact_person' => 'Mr. Tuhin', 'opening_due' => '40000'],
    ],

    'employees' => [
        ['code' => 'E-001', 'name_en' => 'Nusrat Jahan', 'mobile' => '01000930001', 'department' => 'Management', 'designation' => 'General Manager', 'branch' => 'MAIN', 'gender' => 'female', 'joining_date' => '2022-01-01'],
        ['code' => 'E-002', 'name_en' => 'Arif Hossain', 'mobile' => '01000930002', 'department' => 'Accounts', 'designation' => 'Accounts Officer', 'branch' => 'MAIN', 'gender' => 'male', 'joining_date' => '2022-07-01'],
        ['code' => 'E-003', 'name_en' => 'Sabbir Ahmed', 'mobile' => '01000930003', 'department' => 'Sales', 'designation' => 'Sales Executive', 'branch' => 'DHK', 'gender' => 'male', 'joining_date' => '2023-02-15'],
        ['code' => 'E-004', 'name_en' => 'Mithila Islam', 'mobile' => '01000930004', 'department' => 'Support', 'designation' => 'Support Engineer', 'branch' => 'MAIN', 'gender' => 'female', 'joining_date' => '2023-08-01'],
    ],

    'opening' => ['cash' => '800000'],

    'story' => $story,

    'extras' => [
    ],
];
