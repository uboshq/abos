<?php

declare(strict_types=1);

// ⭐ Products & SKU (sample v4 screen 14, owner "ok", 5 Dec 2026)
return [
    'info' => 'The ABOS product list itself. New products are made in Inventory; here only the three rates are set (pack size comes from the Inventory pack). Primary uses the distributor rate; secondary, delivery and return use the shop rate. A rate change records its start date; earlier entries do not change.',
    'tab' => ['active' => 'Active', 'missing' => 'Rate missing', 'closed' => 'Closed'],
    'count' => '{0} No products|{1} :count product|[2,*] :count products',
    'search' => 'Search: product code, name…',
    'col_unit' => 'Unit',
    'col_carton' => 'Per carton',
    'col_company_rate' => 'Company rate',
    'col_distributor_rate' => 'Distributor rate',
    'col_outlet_rate' => 'Shop rate (TP)',
    'col_from' => 'From',
    'col_by' => 'Set by',
    'no_price' => 'No rate',
    'none' => [
        'active' => 'No active products — products are made in Inventory.',
        'missing' => 'Every active product has its rates.',
        'closed' => 'No closed products.',
    ],
    'import' => 'Rates from Excel',
    'import_go' => 'Import rates',
    'import_hint' => 'CSV in this order: product code, company rate, distributor rate, shop rate, from (YYYY-MM-DD). If any row is wrong, nothing is saved.',
    'imported' => ':count rates saved.',
    'import_unknown_code' => 'Row :row — no product with code ":code".',
    'import_bad_row' => 'Row :row — a rate or the date is not valid.',
    'import_twice' => 'Row :row — :code has the same date twice in the file.',
    'import_empty' => 'The file has no rates.',
    'bad_rate' => 'A rate is a number of zero or more, up to four decimals.',
    'no_rate' => 'Enter at least one rate.',
    'bad_date' => '"From" needs a valid date.',
    'back' => 'All products',
    'open_inventory' => 'Product in Inventory',
    'new_price' => 'New rate',
    'rule_hint' => 'Setting the same date again changes that day\'s rate; another date adds a new rate and keeps the old one. Entries keep their own rate, so earlier entries do not change.',
    'save' => 'Set rate',
    'saved' => 'Rate saved.',
    'history' => 'Earlier rates',
    'history_count' => '{0} No rates|{1} :count rate|[2,*] :count rates',
    'no_history' => 'No rate has been set for this product yet.',
];
