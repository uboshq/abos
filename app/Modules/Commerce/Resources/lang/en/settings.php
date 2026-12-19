<?php

declare(strict_types=1);

return [
    'enabled' => 'Digital Commerce on',
    'online_credit_rule' => 'Credit limit on online orders',
    'credit_rule' => [
        'prepaid_free' => 'Not checked when paid ahead; checked on cash on delivery',
        'always' => 'Checked on every online order',
        'never' => 'Never checked on online orders',
    ],
    'new_buyer_credit_limit' => 'Starting credit limit for a new online buyer (cash on delivery; 0 = none)',
    'return_days' => 'Days to ask for an online return (after delivery; 0 = off)',
    'demo_seeded_at' => 'Sample shop filled on',
    'demo_extras_at' => 'Sample shop second batch (bundles, pages, tests) filled on',
    'demo_buyers_at' => 'Sample shop third batch (referral, repeat order, price asked, trade) filled on',
    'demo_seeded_where' => 'Only the sample-shop fill (commerce:demo) sets this; it cannot be changed by hand.',
];
