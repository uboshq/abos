<?php

// ⭐ D5ঙ (24 Dec 2026) — subscriptions (repeat orders).
return [
    'list_title' => 'Subscriptions',
    'mine' => 'My repeat orders',
    'repeat' => 'Repeat this order',
    'repeat_hint' => 'The same goods again at that day\'s price; we send the pay link by SMS. Pause or stop any time from My account.',
    'every' => 'every :days days',
    'every_label' => 'How often',
    'next' => 'Next order',
    'last_order' => 'Last order',
    'customer' => 'Customer',
    'goods' => 'Goods',
    'actions' => 'Actions',
    'none' => 'No subscriptions yet.',
    'missed' => 'missed :n time(s)',
    'status_label' => 'State',
    'status' => ['active' => 'Running', 'paused' => 'Paused', 'cancelled' => 'Stopped'],
    'act' => ['pause' => 'Pause', 'resume' => 'Resume', 'skip' => 'Skip next', 'cancel' => 'Stop'],
    'done' => [
        'pause' => 'Paused.',
        'resume' => 'Running again.',
        'skip' => 'The next order is skipped.',
        'cancel' => 'Stopped.',
    ],
    'order_note' => 'Subscription #:id',
    'sms_placed' => ':shop: your repeat order is placed. See and pay: :link',
    'sms_paused' => ':shop: your repeat order could not be placed three times and is paused. Resume it from My account.',
    'refuse' => [
        'every' => 'Choose 7, 14 or 30 days.',
        'login' => 'Log in to make this a repeat order.',
        'state' => 'This subscription cannot do that now.',
    ],
];
