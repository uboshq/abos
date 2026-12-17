<?php

declare(strict_types=1);

// ⓘ Online payments — SSLCommerz, bKash (D3, 19 Dec 2026)
return [
    'title' => 'Online payments',
    'gateways' => 'Payment gateways',
    'gateways_note' => 'Enter keys once — they are never shown again. Money lands in the chosen method\'s clearing account; when the bank settles, it is matched and signed into the bank like card receipts.',
    'no_method' => 'First create a card or mobile-money method that says which account its money lands in.',
    'method' => 'Payment method',
    'not_set' => 'Not set',
    'on' => 'On',
    'off' => 'Off',
    'sandbox' => 'Test environment (sandbox)',
    'emi' => 'Offer instalments (EMI)',
    'keep_hint' => 'Leave blank to keep the saved key.',
    'save' => 'Save',
    'saved' => 'Gateway saved.',
    'pay_now' => 'Pay online now — :amount',
    'or' => 'or',
    'book' => 'Put in the books',
    'booked' => 'In the books — receipt :no.',
    'not_booked' => 'Not in the books: :why',
    'in_books' => 'In the books',
    'narration' => 'Online order :no · :gateway :ref',
    'gateway' => [
        'sslcommerz' => 'Card / bank / mobile (SSLCommerz)',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
    ],
    'field' => [
        'store_id' => 'Store ID',
        'store_password' => 'Store password',
        'username' => 'Username',
        'password' => 'Password',
        'app_key' => 'App key',
        'app_secret' => 'App secret',
        'merchant_id' => 'Merchant ID',
        'merchant_private_key' => 'Merchant private key',
        'nagad_public_key' => 'Nagad public key',
    ],
    'status' => [
        'started' => 'Started',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
        'refunded' => 'Refunded',
    ],
    'refuse' => [
        'gateway_down' => 'The gateway cannot be reached right now — please try again shortly.',
        'no_gateway' => 'This gateway is not on.',
        'closed' => 'This order cannot take payment now.',
        'nothing_due' => 'Nothing is left to pay on this order.',
        'no_method' => 'The gateway has no payment method attached.',
    ],
];
