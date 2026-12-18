<?php

declare(strict_types=1);

// Gap 12 — edit an order before it ships
return [
    'title' => 'Edit order',
    'open' => 'Reduce quantities',
    'note' => 'Before shipping you can reduce a line or drop it; the reason is kept, held stock is released and only the rest is billed. Prices and discounts do not change here and no new products are added.',
    'col' => [
        'ordered' => 'Ordered',
        'cut' => 'Reduced',
        'open' => 'Open',
        'action' => 'Reduce',
    ],
    'field' => [
        'qty' => 'Reduce by',
        'reason' => 'Reason',
    ],
    'cut' => 'Reduce',
    'done' => 'Order changed; the buyer gets an SMS.',
    'due' => 'Now due',
    'back' => 'Back to the order',
    'sms' => ':shop: your order :no was changed. Now due: :due.',
    'refuse' => [
        'not_open' => 'The order is no longer placed — ready, handed-over or cancelled orders do not change.',
        'not_confirmed' => 'The sales order is not confirmed (or is closed), so it cannot change.',
        'shipped' => 'A courier parcel is booked — cancel the parcel first.',
        'paid' => 'Money or a gift card came in online — use the refund path to reduce it.',
        'all_gone' => 'Every line would be zero — cancel the order instead.',
    ],
];
