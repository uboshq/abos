<?php

declare(strict_types=1);

// ⭐ E7 — gift message and wrap ([[GiftOptions]], [[GiftReceiptController]])
return [
    'title' => 'Gift',
    'is_gift' => 'This is a gift',
    'message' => 'Gift message',
    'message_hint' => 'Up to 250 characters, plain text. Printed on the gift receipt, which shows no prices.',
    'wrap' => 'Gift wrap please (:name)',
    'wrapped' => 'Gift wrap asked for',
    'not_wrapped' => 'No gift wrap',
    'mark' => 'Gift',
    'receipt' => 'Gift receipt',
    'print_receipt' => 'Print gift receipt (no prices)',
    'receipt_foot' => 'This receipt shows no prices. Keep the order number for an exchange or return.',
    'order_no' => 'Order no.',
    'item' => 'Item',
    'qty' => 'Qty',
    'wrap_product' => 'Gift wrap product',
    'no_wrap' => 'No gift wrap',
    'wrap_product_hint' => 'A product published in this shop. Its price comes from the shop price list; leave empty to hide gift wrap at checkout.',
    'wrap_product_later' => 'Save the shop, publish products, then pick the gift wrap product here.',
    'wrap_note' => 'Gift wrap',
    'refuse' => [
        'repeat' => 'A repeat order cannot be a gift. Place the gift as a separate order.',
        'no_wrap' => 'This shop has no gift wrap now. Untick gift wrap and try again.',
        'wrap_off' => 'Gift wrap is not on sale now. Untick gift wrap and try again.',
    ],
];
