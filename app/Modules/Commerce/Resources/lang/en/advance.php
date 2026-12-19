<?php

// Gap 65 - pre-order and back-order per shop product.
return [
    'column' => 'Pre-order / back-order',
    'available_on' => 'Ships from',
    'saved' => 'Saved.',
    'mode' => [
        'none' => 'Normal (from stock)',
        'preorder' => 'Pre-order',
        'backorder' => 'Back-order when sold out',
    ],
    'badge' => [
        'preorder' => 'Pre-order',
        'backorder' => 'Back-order',
    ],
    'from' => 'ships from :day',
    'refuse' => [
        'mixed' => 'Pre-order and back-order items go in their own order. Please order them separately from items in stock.',
    ],
];
