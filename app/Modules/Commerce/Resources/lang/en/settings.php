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
    'return_days' => 'Days to ask for an online return (after delivery; 0 = off)',
    'demo_seeded_at' => 'Sample shop filled on',
    'demo_seeded_where' => 'Only the sample-shop fill (commerce:demo) sets this; it cannot be changed by hand.',
];
