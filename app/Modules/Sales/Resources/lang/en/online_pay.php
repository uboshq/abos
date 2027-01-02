<?php

declare(strict_types=1);

// অনলাইনে বিল পরিশোধ (২ জানুয়ারি ২০২৭; [[App\Modules\Sales\Services\InvoicePayLinks]])
return [
    'title' => 'Pay a bill online',
    'button' => 'Online payment link',
    'hint' => 'The customer opens the link and pays what the bill owes by bKash, Nagad or card',
    'made' => 'Payment link ready. It works for :days days. Copy it and send it to the customer.',
    'bill' => 'Bill number',
    'owed' => 'Amount due',
    'paid_now' => 'Amount paid',
    'paid_note' => 'Payment received. Thank you.',
    'waiting_note' => 'The gateway has not answered yet. If money was taken, do not pay again; it will be matched shortly.',
    'not_paid_note' => 'No payment was received. Open the link again to retry.',
    'note' => 'The payment is taken on the gateway\'s own secure page. We never see card or PIN details.',
    'narration' => 'Bill :no paid online (:gateway, :ref)',
    'narration_advance' => 'Online advance, bill :no was already paid or cancelled (:gateway, :ref)',
    'gateway' => [
        'sslcommerz' => 'Card or mobile banking',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
    ],
    'refuse' => [
        'off' => 'Online payment is not switched on.',
        'nothing_owed' => 'This bill has nothing left to pay now.',
        'no_money_account' => 'The gateway\'s payment method has no money account.',
    ],
];
