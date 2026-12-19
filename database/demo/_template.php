<?php

/*
 * The shape of a demo business file - copy to database/demo/<kind>.php (kind = file name, lower case) and fill in.
 * Run: php artisan demo:business <kind> --demo      (only where ABOS_DEMO_SITE=true; see [[BusinessFile]] for the checks)
 *
 * Rules the loader checks: company code starts with DEMO; every phone/mobile starts with 010; every email ends with
 * @demo.invalid; codes unique per list; every code a row points to exists. Money and quantities are strings or numbers;
 * prices are in taka, without commas. Files starting with _ are not businesses.
 */

return [
    'kind' => '_template',

    'company' => [
        'code' => 'DEMOTPL', 'name_en' => 'Template Store Ltd', 'name_bn' => 'টেমপ্লেট স্টোর লিমিটেড',
        'address_en' => 'House 1, Road 1, Dhanmondi, Dhaka', 'address_bn' => 'বাড়ি 1, রোড 1, ধানমন্ডি, ঢাকা',
        'phone' => '01000000000', 'email' => 'template@demo.invalid', 'bin' => null,
    ],

    // 2-3 branches; the first is the main one (the default store, where a story row without 'branch' happens)
    'branches' => [
        ['code' => 'MAIN', 'name_en' => 'Dhanmondi', 'name_bn' => 'ধানমন্ডি', 'address_en' => 'House 1, Road 1, Dhanmondi, Dhaka', 'phone' => '01000000001'],
        ['code' => 'UTT', 'name_en' => 'Uttara', 'name_bn' => 'উত্তরা', 'address_en' => 'Sector 7, Uttara, Dhaka', 'phone' => '01000000002'],
    ],

    // the shop's one user: login = the name CO gave (mobile, pharmacy, ...); its password is set by CO, never here
    'user' => ['login' => 'template', 'name' => 'Template Store (demo)'],

    'categories' => [['code' => 'CAT-A', 'name_en' => 'Category A', 'name_bn' => 'শ্রেণি ক']],
    'brands' => [['code' => 'BR-A', 'name_en' => 'Brand A']],

    /*
     * Products. Required: code, name_en, purchase_price, sale_price. Unit is a company unit code (PCS DOZ CTN KG LTR BAG GM ML
     * MTR PAIR SET PKT BOX ROLL BTL CAN JAR STRIP ...), PCS when left out.
     *   opening       - branch code => qty in that branch's store on the opening day
     *   batch         - true for lot-tracked goods (medicine, cosmetics, food); expiry_days = the opening lot's expiry from the
     *                   opening day (and a purchase lot's from its day)
     *   serials       - IMEI or serial numbers of the pieces on hand at opening, per branch ['MAIN' => [...], 'UTT' => [...]]
     *                   (a flat list = the main branch); the product becomes serial-tracked; serial_kind 'imei' (default, 15
     *                   digits with a valid check digit) or 'serial'; a branch's opening qty may not exceed its pieces
     *   service       - true for a service (no stock, no opening, no lots or pieces)
     *   pharmacy only - generic_name, strength, mrp, rx_required
     */
    'products' => [
        ['code' => 'P-001', 'name_en' => 'Sample item', 'name_bn' => 'নমুনা পণ্য', 'category' => 'CAT-A', 'brand' => 'BR-A', 'unit' => 'PCS',
            'purchase_price' => '80', 'sale_price' => '100', 'wholesale_price' => '92', 'barcode' => '8900000000017', 'reorder_level' => 10,
            'opening' => ['MAIN' => 40, 'UTT' => 20]],
        ['code' => 'P-002', 'name_en' => 'Sample phone 128GB', 'category' => 'CAT-A', 'brand' => 'BR-A',
            'purchase_price' => '18000', 'sale_price' => '21000', 'wholesale_price' => '19500', 'warranty_days' => 365,
            'serials' => ['MAIN' => ['350000000000006', '350000000000014'], 'UTT' => ['350000000000022']], 'serial_kind' => 'imei',
            'opening' => ['MAIN' => 2, 'UTT' => 1]],
        ['code' => 'P-004', 'name_en' => 'Home delivery', 'category' => 'CAT-A', 'purchase_price' => '1', 'sale_price' => '60', 'service' => true],
        ['code' => 'P-003', 'name_en' => 'Sample syrup 100ml', 'category' => 'CAT-A', 'unit' => 'BTL',
            'purchase_price' => '70', 'sale_price' => '85', 'mrp' => '85', 'batch' => true, 'expiry_days' => 540, 'opening' => ['MAIN' => 30]],
    ],

    // customer kinds a customer row may name in 'type' (made in the company when missing; name = code when not listed here)
    'types' => [['code' => 'B2C', 'name_en' => 'Retail customer', 'name_bn' => 'খুচরা গ্রাহক'], ['code' => 'B2B', 'name_en' => 'Wholesale customer', 'name_bn' => 'পাইকারি গ্রাহক']],

    // customers: opening_due = what they owe on the opening day; credit_limit/credit_days for credit customers; type = a party type code
    'customers' => [
        ['code' => 'C-001', 'name_en' => 'Rahim Uddin', 'name_bn' => 'রহিম উদ্দিন', 'phone' => '01000000101', 'address_en' => 'Road 4, Dhanmondi, Dhaka',
            'credit_limit' => '20000', 'credit_days' => 15, 'opening_due' => '3500', 'type' => 'B2B'],
    ],

    // suppliers: opening_due = what the shop owes them on the opening day
    'suppliers' => [
        ['code' => 'S-001', 'name_en' => 'Sample Distribution', 'phone' => '01000000201', 'address_en' => 'Kawran Bazar, Dhaka',
            'contact_person' => 'Karim', 'opening_due' => '15000'],
    ],

    // employees: department and designation by English name (made when missing); branch = where they work
    'employees' => [
        ['code' => 'E-001', 'name_en' => 'Salma Akter', 'mobile' => '01000000301', 'department' => 'Sales', 'designation' => 'Sales Executive',
            'branch' => 'MAIN', 'gender' => 'female', 'joining_date' => '2025-01-01'],
    ],

    // the opening day's cash in the main branch's till
    'opening' => ['cash' => '50000'],

    /*
     * The story - the shop's last days, oldest first. day: 0 = today, -1 = yesterday ... (down to -60). branch: optional.
     *   purchase  supplier, lines [[product, qty, rate?, [pieces]?]], paid ('all' | amount | 0) - a direct purchase (bill + stock
     *             in; a lot per line for lot goods; serial goods must name their new pieces; rate null = purchase_price)
     *   sale      customer? (none = cash customer), lines [[product, qty, rate?]], paid ('all' | amount | 0), price ('retail'|'wholesale')
     *   collect   customer, amount, method? ('cash' | 'bank')                                  - money in against their dues
     *   pay       supplier, amount, method?                                                     - money out against the shop's dues
     *   expense   head (a key of BusinessFile::EXPENSE_HEADS: rent, electricity, salary, transport, misc ... or a 52xx code), amount, note?
     *   return    of = index of an earlier sale in this list, lines [[product, qty]]           - goods back from that sale
     *   close_day                                                    - the day's counter shift (opened before the day's first row) closed
     * Every row is paid from / into the company's main cash till. A row the books refuse is noted and counted as failed.
     * Serial goods: a sale line may name the pieces: [product, qty, rate?, ['IMEI', ...]]; left out = the oldest pieces in stock.
     */
    'story' => [
        ['day' => -6, 'do' => 'purchase', 'supplier' => 'S-001', 'lines' => [['P-001', 50], ['P-003', 20], ['P-002', 1, null, ['350000000000030']]], 'paid' => 'all'],
        ['day' => -5, 'do' => 'sale', 'lines' => [['P-001', 3], ['P-003', 2]], 'paid' => 'all'],
        ['day' => -5, 'do' => 'sale', 'customer' => 'C-001', 'lines' => [['P-002', 1, null, ['350000000000006']]], 'paid' => '5000'],
        ['day' => -5, 'do' => 'sale', 'customer' => 'C-001', 'price' => 'wholesale', 'lines' => [['P-001', 10]], 'paid' => 0],
        ['day' => -4, 'do' => 'collect', 'customer' => 'C-001', 'amount' => '8000'],
        ['day' => -3, 'do' => 'pay', 'supplier' => 'S-001', 'amount' => '10000'],
        ['day' => -3, 'do' => 'expense', 'head' => 'electricity', 'amount' => '4200', 'note' => 'DESCO bill'],
        ['day' => -2, 'do' => 'return', 'of' => 1, 'lines' => [['P-001', 1]]],
        ['day' => -1, 'do' => 'sale', 'lines' => [['P-001', 2], ['P-004', 1]], 'paid' => 'all'],
        ['day' => -1, 'do' => 'close_day'],
    ],

    // the kind's own steps (DemoStep classes), run after the common ones - e.g. a salon's services, rota and bookings
    'extras' => [
    ],
];
