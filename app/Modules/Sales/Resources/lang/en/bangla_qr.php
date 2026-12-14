<?php

declare(strict_types=1);

// Bangla QR: a QR carrying the bill's own amount (owner, 12 December 2026)
return [
    'unknown_method' => 'This payment method was not found, or it is turned off.',
    'none' => 'This payment method has no Bangla QR from the bank. Add the QR to the payment method in the list.',
    'not_taka' => 'The saved QR is not in taka or not for Bangladesh. Use the shop\'s Bangla QR.',
    'bad_amount' => 'The QR amount must be more than zero, with up to two decimals.',
    'bad_bill_no' => 'The bill number cannot go into the QR: up to 25 English letters and digits.',
    'broken' => 'The saved QR cannot be read. Paste the bank\'s text into the payment method again.',
    'no_crc' => 'The saved QR is incomplete. Paste the bank\'s text into the payment method again.',
    'bad_crc' => 'The saved QR check does not match. Paste the bank\'s text into the payment method again.',
    'too_long' => 'With the bill number the QR becomes too long. Use a shorter bill number.',
];
