<?php

declare(strict_types=1);

// ⭐ E9 — per-product min and max quantity per order ([[OrderLimits]], [[OrderLimitController]])
return [
    'column' => 'Per-order limits',
    'min' => 'Min',
    'max' => 'Max',
    'save' => 'Save',
    'saved' => 'Limits saved: at least :min, at most :max.',
    'hint' => [
        'both' => 'Per order: at least :min, at most :max',
        'min' => 'Per order: at least :min',
        'max' => 'Per order: at most :max',
    ],
    'refuse' => [
        'min' => ':product: at least :min per order.',
        'max' => ':product: at most :max per order.',
        'whole' => 'This product\'s unit takes no fractions; enter a whole number.',
        'max_below_min' => 'The max cannot be below the min.',
    ],
];
