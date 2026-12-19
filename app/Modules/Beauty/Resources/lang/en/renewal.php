<?php

declare(strict_types=1);

return [
    'title' => 'Membership renewals',
    'hint' => 'An SMS with a pay link :days days before the end; the next period starts by itself once paid. At the end the membership stops; the link works for :grace more days.',
    'auto_off' => 'Automatic SMS is off (settings) — you can send links one by one from here.',
    'tab' => ['due' => 'Renewal due', 'grace' => 'In grace', 'stopped' => 'Stopped', 'stuck' => 'Paid, not renewed'],
    'customer' => 'Customer',
    'phone' => 'Phone',
    'plan' => 'Plan',
    'ends_on' => 'Ends on',
    'price' => 'Price',
    'asked_col' => 'Link sent',
    'action' => 'Action',
    'link_open' => 'link open',
    'link_closed' => 'link closed',
    'send_link' => 'Send pay link',
    'asked' => 'The renewal pay link went out by SMS.',
    'cannot_ask' => 'Could not send now — the plan is off, there is no phone, no online payment gateway, or the membership is not active.',
    'refund_due' => 'Paid after a newer membership was already set — refund the money',
    'stuck_because' => 'Paid but not renewed: :why',
    'none' => 'Nobody in this list.',
    'total' => 'Total',
    'label' => 'Membership renewal · :plan',
    'sms' => 'Your :plan membership ends on :ends. Renew for Tk :amount: :url',
];
