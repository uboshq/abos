<?php

declare(strict_types=1);

// Beauty digital D3 - deposits and pay links
return [
    'title' => 'Pay',
    'purpose' => ['deposit' => 'Deposit', 'balance' => 'Amount due', 'order' => 'Total to pay', 'membership' => 'Membership renewal'],
    'vat' => 'VAT',
    'gateway' => ['sslcommerz' => 'Card / mobile banking (SSLCommerz)', 'bkash' => 'bKash', 'nagad' => 'Nagad'],
    'note' => 'You pay on the payment company\'s own page; we never see your card or PIN.',
    'paid_note' => 'Paid. Thank you - a receipt SMS follows.',
    'waiting_note' => 'Your payment is being checked. If money was taken, do not pay again — open this page again shortly.',
    'not_paid_note' => 'The payment did not go through. Nothing was taken; you can try again from the link.',
    'closed_note' => 'This link is closed or has expired.',
    'deposit_note' => 'A deposit of :amount holds this booking. Pay it before the hold ends and the booking is confirmed.',
    'pay_now' => 'Pay the deposit',
    'sent' => 'Pay link sent by SMS.',
    'sms_link' => 'Pay :amount for your booking: :url',
    'sms_deposit' => 'Pay the deposit :amount to confirm your booking: :url',
    'narration' => 'Booking :purpose online - :gateway :ref',
    'refuse' => [
        'amount' => 'Enter an amount above zero, not more than what is due.',
        'closed' => 'This booking cannot take a payment now.',
        'no_gateway' => 'Online payment is not set up for this business.',
        'no_money_account' => 'The gateway has no money account in the books.',
        'no_phone' => 'The booking has no customer phone to send the link to.',
    ],
    // a paid web deposit that did not confirm its booking - shown at the desk
    'desk' => [
        'confirm_failed' => 'Deposit paid online, but the booking is still not confirmed: :reason',
        'hold_lapsed' => 'the time was no longer held when the money came - call the customer, then confirm or refund',
    ],
];
