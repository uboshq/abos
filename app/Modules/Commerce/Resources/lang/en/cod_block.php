<?php

declare(strict_types=1);

// Gap 21 — cash on delivery stopped for one buyer
return [
    'title' => 'Cash on delivery stops',
    'intro' => 'For a buyer who often refuses parcels or places fake orders: cash on delivery is hidden for them at checkout and refused when an order is placed. They can still pay online first. Only this branch\'s customer record is affected.',
    'none' => 'No buyer has cash on delivery stopped.',
    'col' => [
        'customer' => 'Customer',
        'reason' => 'Reason',
        'since' => 'Since',
        'state' => 'State',
    ],
    'field' => [
        'customer_code' => 'Customer code',
    ],
    'reason_hint' => 'Staff see this; the buyer does not.',
    'new_title' => 'Stop cash on delivery for a buyer',
    'save' => 'Stop cash on delivery',
    'saved' => 'Cash on delivery is stopped for this buyer.',
    'lift' => 'Allow again',
    'lifted' => 'Cash on delivery is allowed again.',
    'active' => 'Stopped',
    'lifted_state' => 'Allowed again',
    'refuse' => [
        'blocked' => 'Cash on delivery is not available for this account. Please pay online first.',
        'no_customer' => 'No customer with this code in the branch you are viewing.',
    ],
];
