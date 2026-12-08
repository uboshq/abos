<?php

declare(strict_types=1);

// ⭐ Distributor summary (sample v4 screen 15, owner "ok", 5 Dec 2026)
return [
    'info' => 'Each distributor\'s period: primary, secondary, delivery, return and collection in separate columns (never added together). Due = opening due + lifting − collection matched with the bank. Target achieved = lifting ÷ lifting target. Approved figures only; every figure opens its entries.',
    'tab_year' => 'Year',
    'period' => ':from to :to',
    'area' => 'Area',
    'search' => 'Search: distributor…',
    'sort_due' => 'Due',
    'sort_primary' => 'Lifting',
    'col_opening' => 'Opening due',
    'col_primary' => 'Primary (lifting)',
    'col_secondary' => 'Secondary (IMS)',
    'col_delivery' => 'Net delivery',
    'col_return' => 'Return',
    'col_collected' => 'Collected (bank-matched)',
    'col_due' => 'Due now',
    'col_achieved' => 'Target achieved',
    'pending' => ':amount waiting',
    'none' => 'No distributors.',
    // ⭐ Morning summary email (plan item 10)
    'morning' => [
        'subject' => ':company — sales summary, :date',
        'greeting' => 'Good morning,',
        'intro' => 'What your team sent on :date (drafts and rejected left out):',
        'month' => 'Approved secondary (IMS) this month: :amount',
        'reported' => ':reported of :srs SRs sent their IMS.',
        'missing' => 'Did not send: :names',
        'and_more' => 'and :n more',
        'waiting' => 'Waiting for approval: :n, :amount',
        'open' => 'Open the dashboard',
        'outro' => 'This mail goes every morning by itself. To stop it: Sales Intelligence → Settings.',
    ],
];
