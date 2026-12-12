<?php

declare(strict_types=1);

/*
 * ⭐ Bangla QR step C — the bank's payment notice settles the bill (12 Dec 2026; [[QrPaymentService]]).
 */
return [
    'not_bank_or_mfs' => 'Bangla QR works only on a bank or bKash/Nagad account — not on cash.',
    'not_waiting' => 'This QR is no longer waiting.',
    'payment_required' => 'Bank notices are connected for :method — Bangla QR money goes on the bill only after the bank reports it paid.',
    'payment_unknown' => 'This bill QR was not found.',
    'expired' => 'This QR has expired (:minutes minutes) — show a new one.',
    'not_paid' => 'The bank has not reported this QR paid yet.',
    'ref_used' => 'Bank reference :ref has already been used on another bill.',
    'other_method' => 'This QR belongs to another account.',
    'other_amount' => 'The QR received ৳:qr, but this part is ৳:part — they must be equal.',
];
