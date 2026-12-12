<?php

declare(strict_types=1);

/*
 * ⭐ bKash/Nagad/Rocket online checkout — 12 Dec 2026 ([[MfsPaymentService]]).
 */
return [
    'unknown_gateway' => 'This MFS checkout gateway was not found.',
    'gateway_off' => 'This MFS gateway or its account is switched off.',
    'not_mfs' => 'Online checkout works only on a bKash/Nagad/Rocket account — not on cash or bank.',
    'bad_amount' => 'The amount is not valid — above zero, at most two decimals.',
    'bad_bill_no' => 'A bill number is needed (at most 40 characters).',
    'not_waiting' => 'This checkout is no longer waiting.',
    'by_hand_not_here' => 'This gateway is connected to the provider — the provider sends the TrxID; it cannot be typed by hand.',
    'bad_trx' => 'The TrxID is 8 to 20 letters or digits, as in the customer\'s phone message.',
    'bad_msisdn' => 'The customer\'s number is not valid — 11 digits starting with 01.',
    'unknown_driver' => 'This gateway\'s connection type is not known.',
    'payment_required' => 'An online checkout is tied to :method — pay-bill money goes on the bill only after the provider reports it paid.',
    'payment_unknown' => 'This MFS checkout was not found.',
    'payment_not_paid' => 'No money has arrived on this checkout yet.',
    'trx_used' => 'TrxID :trx has already been used on another payment or bill.',
    'payment_other_method' => 'This checkout belongs to another account.',
    'payment_other_amount' => 'The checkout received ৳:payment, but this part is ৳:part — they must be equal.',
];
