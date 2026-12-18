<?php

declare(strict_types=1);

// ⭐ E9 — per-product min and max quantity per order ([[OrderLimits]], [[OrderLimitController]])
return [
    'column' => 'Per-order limits',
    'min' => 'Min',
    'max' => 'Max',
    // gap 45: per buyer across all their orders
    'each' => 'Per buyer',
    'save' => 'Save',
    'saved' => 'Limits saved: at least :min, at most :max per order; at most :each per buyer in all.',
    'hint' => [
        'both' => 'Per order: at least :min, at most :max',
        'min' => 'Per order: at least :min',
        'max' => 'Per order: at most :max',
        'each' => 'At most :each per buyer',
    ],
    'refuse' => [
        'min' => ':product: at least :min per order.',
        'max' => ':product: at most :max per order.',
        'whole' => 'This product\'s unit takes no fractions; enter a whole number.',
        'max_below_min' => 'The max cannot be below the min.',
        'per_buyer' => ':product: at most :max per buyer across all orders; you can still order :left.',
        'each_below_min' => 'The per-buyer limit cannot be below the per-order min.',
    ],
];
