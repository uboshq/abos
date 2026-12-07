<?php

declare(strict_types=1);

// Sales Intelligence dashboard — sample v2 screen 1 (owner "ok", 1 Dec 2026)
return [
    'kpi' => [
        'secondary' => 'Secondary (IMS) · this month',
        'primary' => 'Primary (lifting) · this month',
        'delivery' => 'Delivery (net) · this month',
        'return' => 'Outlet returns · this month',
        'collection' => 'Collection · this month',
    ],
    'kpi_hint' => 'Approved entries only',
    'this_month' => 'This month',
    'c_trend' => 'By month: secondary and primary',
    'c_trend_sub' => 'Twelve months · approved net',
    'c_mix' => 'Secondary by product',
    'c_mix_sub' => 'Before discount; "Without product" = value-only entries, so the parts add up to the total',
    'c_top' => 'Secondary by distributor',
    'c_top_sub' => 'This month · top eight',
    'others' => 'Others',
    'without_product' => 'Without product (value only)',
    'problems' => 'Problem centre',
    'p_missing' => 'Not reported today',
    'p_missing_text' => 'Active SRs with no secondary submitted today',
    'p_waiting' => 'Waiting for approval',
    'p_waiting_text' => 'Submitted, not yet counted',
    'p_returned' => 'Sent back',
    'p_returned_text' => 'Waiting to be corrected and resubmitted',
    'see' => 'See',
    'check' => 'Review',
    // Own-look extra charts (owner, 7 Dec 2026)
    'c_conversion' => 'Primary to secondary conversion',
    'c_conversion_sub' => 'This month · secondary ÷ primary',
    'c_conversion_gauge' => 'Secondary :secondary · primary :primary',
    'c_daily' => 'Secondary by day',
    'c_daily_sub' => 'This month · approved net',
    'c_pairs' => 'Distributors: primary vs secondary',
    'c_pairs_sub' => 'This month · the six largest in secondary',
];
