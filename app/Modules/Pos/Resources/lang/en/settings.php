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
];
