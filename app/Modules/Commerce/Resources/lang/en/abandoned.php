<?php

declare(strict_types=1);

// Gap 49: abandoned checkouts (read-only list for staff)
return [
    'recovery' => 'Last :days days: :converted of :all checkouts ended in an order.',
    'status_label' => 'Show',
    'show' => 'Show',
    'none' => 'Nothing here.',
    'when' => 'Last touched',
    'shop' => 'Shop',
    'buyer' => 'Buyer',
    'phone' => 'Phone',
    'items' => 'Items',
    'reminders' => 'Reminders sent',
    'no_consent' => 'The buyer did not ask to be reminded, so the number is hidden.',
    'status' => [
        'open' => 'Left without an order',
        'converted' => 'Ordered later',
        'stopped' => 'Buyer stopped reminders',
        'expired' => 'Expired',
    ],
];
