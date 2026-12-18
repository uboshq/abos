<?php

declare(strict_types=1);

// Gap 13 — a business's own catalog
return [
    'title' => 'Business catalogs',
    'intro' => 'Give one business its own price list in a B2B shop and, if you want, show it only chosen products. Prices change in the price list itself; this only decides who sees what.',
    'none' => 'No catalogs yet.',
    'col' => [
        'shop' => 'Shop',
        'customer' => 'Business',
        'list' => 'Price list',
        'scope' => 'Products',
        'items' => 'Chosen products',
        'state' => 'State',
    ],
    'field' => [
        'customer_code' => 'Business customer code',
        'only_listed' => 'Show and sell only the products below',
        'codes' => 'Product codes',
        'codes_hint' => 'One per line or comma-separated; only products listed in the shop.',
    ],
    'shop_list' => 'Shop trade price list',
    'only_listed' => 'Chosen products only',
    'whole_shop' => 'Whole shop',
    'active' => 'Active',
    'stopped_state' => 'Stopped',
    'edit' => 'Edit',
    'edit_title' => 'Edit catalog',
    'new_title' => 'New catalog',
    'no_trade_shop' => 'No shop in the header branch is open to B2B.',
    'save' => 'Save',
    'saved' => 'Catalog saved.',
    'stop' => 'Stop',
    'stopped' => 'Catalog stopped; the business sees the shop\'s usual trade shelf again.',
    'refuse' => [
        'not_trade' => 'No active B2B customer with this code in the shop\'s branch.',
        'no_list' => 'The price list was not found or is not active.',
        'too_many' => 'A catalog holds at most :n products.',
        'codes' => 'These codes were not found or are not listed in the shop: :codes',
        'empty' => 'With "chosen products only" on, give at least one product.',
    ],
];
