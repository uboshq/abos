<?php

declare(strict_types=1);

// ⭐ কাউন্টারের টাকার সীমা ([[CounterDesk]]) — মালিকের ok করা নমুনার মান। ⓘ সংখ্যা ইংরেজি অঙ্কে।
return [
    'difference_limit' => 'Opening/closing count difference limit (Tk) — above it a supervisor PIN',
    'drawer_limit' => 'Cash-in-drawer limit (Tk) — above it "take cash out"',
    'scale_prefix' => 'Scale barcode prefix (usually 2)',
    'scale_code_digits' => 'Product code digits in the scale barcode (usually 6)',
    'scale_value' => 'Scale barcode value',
    'scale_value_is' => ['weight' => 'Weight', 'price' => 'Price'],
    'scale_decimals' => 'Decimal places of the value (3 when the weight is in grams)',
    'drawer_port' => 'Drawer kick through (receipt printer)',
    'drawer_baud' => 'Drawer/printer speed (baud)',
    'scale_port' => 'Scale connected through',
    'scale_baud' => 'Scale speed (baud)',
    'port_is' => ['none' => 'None', 'serial' => 'Serial/USB (Web Serial)'],
    'receipt_paper' => 'Counter receipt paper',
    'label_paper' => 'Label paper',
    'label_price' => 'Print the price on labels',
    'owned_where' => 'This changes on the Retail settings page (POS › Settings)',
    'page' => [
        'title' => 'Retail settings',
        'lead' => 'Counter printer, receipt, drawer and scale — changes apply from the next bill.',
        'save' => 'Save',
        'coming' => 'Coming',
        'scanner' => 'Barcode scanners work like a keyboard — no setting needed; they type straight into the counter scan box.',
        'section' => [
            'receipt' => 'Receipt and printer',
            'drawer' => 'Cash drawer and cash limits',
            'scale' => 'Weighing scale',
            'labels' => 'Barcode labels',
            'more' => 'More devices',
        ],
        'planned' => [
            'ecr' => 'Bank card machine (ECR)',
            'display' => 'Customer-facing display',
        ],
    ],
];
