<?php

declare(strict_types=1);

return [
    'doc' => 'Settlement paper',
    'approval' => 'Card & MFS settlement (clearing to bank)',
    'method' => 'Method',
    'lands_in' => 'Money lands in',
    'bank_date' => 'Bank date',
    'bank_reference' => 'Bank reference',
    'gross' => 'Gross',
    'fee' => 'Fee the bank kept',
    'net' => 'Net reaching the bank',
    'asked_by' => 'Raised by',
    'col_receipt' => 'Receipt',
    'col_date' => 'Sale date',
    'col_reference' => 'Slip code',
    'col_cashier' => 'Cashier',
    'col_amount' => 'Amount',
    'not_a_clearing_method' => 'This method\'s money does not wait in clearing — only card or MFS with its account set.',
    'lines' => 'One paper holds 1 to :max receipts.',
    'bad_fee' => 'The fee must be a number of zero or more.',
    'fee_eats_all' => 'The fee is the whole amount or more — nothing reaches the bank.',
    'receipt_not_waiting' => ':count receipts are not waiting in this method\'s clearing — on another paper, or another method\'s.',
    'bank_date_before_sale' => 'The bank date cannot be before the sale date.',
    'bank_date_in_future' => 'The bank date cannot be after today.',
    'bad_date' => 'The bank date could not be read.',
    'refunds' => 'Refunds this day',
    'refund_not_waiting' => 'This refund is no longer waiting — reopen the page.',
    'approval_word' => ':no — :method, :n receipts, net :net to the bank',
    'narration' => ':no — card or MFS money from clearing to the bank',
];
