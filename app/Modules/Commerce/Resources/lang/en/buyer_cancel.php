<?php

declare(strict_types=1);

// Gap 33 — the buyer cancels their own order, before any money, within the minutes the shop set
return [
    'field' => 'Buyer may cancel (minutes after ordering)',
    'hint' => 'Leave empty to turn off. At most :max minutes. Only new orders with no money in and no payment under way, and not on hold.',
    'button' => 'Cancel order',
    'note' => 'Reason (optional)',
    'confirm' => 'A cancelled order cannot be brought back.',
    'reason' => 'Cancelled by the buyer',
    'by_shop' => 'Cancelled by the shop',
    'done' => 'The order is cancelled.',
    'refuse' => [
        'off' => 'This shop does not let buyers cancel — please contact the shop.',
        'not_placed' => 'The order has moved on — please contact the shop.',
        'held' => 'The shop is looking at this order — please contact the shop.',
        'late' => 'The time to cancel yourself has passed — please contact the shop.',
        'money' => 'Money has come in or a payment is under way — please contact the shop.',
    ],
];
