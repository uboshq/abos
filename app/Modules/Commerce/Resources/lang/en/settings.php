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
];
