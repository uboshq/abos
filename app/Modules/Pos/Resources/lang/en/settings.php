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
    'display_hours' => 'Opening hours (on the display)',
    'logo_bg' => 'Logo background on the counter bar',
    'logo_bg_is' => ['white' => 'White', 'dark' => 'Dark (for a white logo)', 'none' => 'Transparent — bar colour'],
    'bar_mode' => 'Counter bar colour',
    'bar_mode_is' => ['look' => 'As the look (changes with the look)', 'own' => 'Own colour'],
    'bar_colour' => 'Own colour (any colour)',
    'display_wifi' => 'Guest Wi-Fi name (on the display)',
    'display_paid_seconds' => 'Seconds the "paid" screen stays',
    'owned_where' => 'This changes on the Retail settings page (POS › Settings)',
    'page' => [
        'title' => 'Retail settings',
        'lead' => 'Counter printer, receipt, drawer and scale — changes apply from the next bill.',
        'save' => 'Save',
        'coming' => 'Coming',
        'scanner' => 'Barcode scanners work like a keyboard — no setting needed; they type straight into the counter scan box.',
        'display_open' => 'Open the display',
        'display_how' => 'Open this address on the second monitor, tablet or TV browser with the same login — this counter\'s bill shows at once.',
        'section' => [
            'look' => 'Counter look',
            'receipt' => 'Receipt and printer',
            'drawer' => 'Cash drawer and cash limits',
            'scale' => 'Weighing scale',
            'labels' => 'Barcode labels',
            'display' => 'Customer-facing display',
            'more' => 'More devices',
        ],
        'planned' => [
            'ecr' => 'Bank card machine (ECR)',
        ],
    ],
];
