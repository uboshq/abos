<?php

declare(strict_types=1);

// ⭐ E3 — kits (several products in one click; no own price or discount)
return [
    'title' => 'Kits',
    'note' => 'A kit adds its products to your order. The price shown is the sum of the products; the final price is set at checkout.',
    'line_note' => 'Kit :name × :n',
    'billed' => 'Kit :name × :n at billed prices: :sum',
    'max_hint' => 'most :n',
    'list_title' => 'Kits',
    'list_note' => 'A kit is several products of one shop sold in one click. Its price is the sum of the product prices; any discount comes only from a signed promotion.',
    'none' => 'No kits yet.',
    'new_title' => 'New kit',
    'edit_title' => 'Edit kit: :name',
    'edit' => 'Edit',
    'save' => 'Save kit',
    'deleted' => 'Kit deleted.',
    'delete' => 'Delete kit',
    'saved' => 'Kit saved.',
    'on' => 'Active',
    'off' => 'Off',
    'col' => [
        'name' => 'Name',
        'shop' => 'Shop',
        'items' => 'Products',
        'state' => 'State',
    ],
    'field' => [
        'name_en' => 'Name (English)',
        'name_bn' => 'Name (Bangla)',
        'sort' => 'Order on the page',
        'items_hint' => 'One product per line: code or barcode, then quantity (TEA250 2). 2 to :max products, published in this shop.',
    ],
    'refuse' => [
        'unknown' => 'That kit is not on sale in this shop.',
        'rows' => 'Not a product published in this shop, or a wrong quantity: :rows',
        'too_much' => 'Too much of one product (most :max).',
        'decimal' => 'Whole numbers only for :rows (its unit is not split).',
        'barcode_twice' => 'This barcode belongs to more than one product, use the code: :rows',
        'count' => 'A kit needs 2 to :max different products.',
    ],
];
