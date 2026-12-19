<?php

declare(strict_types=1);

// ⭐ Card & MFS settlement — counter card/MFS receipts from clearing to the bank ([[CardSettleController]])
return [
    'title' => 'Card & MFS settlement',
    'note' => 'Money taken by card or MFS at the counter first waits in a clearing account. On the day the bank or MFS pays out, pick that day\'s receipts here on one paper — the money moves to the bank and the fee kept goes to expense.',
    'no_method' => 'No active card or MFS method, and no money waiting in clearing.',
    'method' => 'Method',
    'show' => 'Show',
    'report' => 'Bank or MFS report (optional)',
    'report_hint' => 'One line each: transaction number, amount[, date] — split by comma, tab or semicolon. Matched receipts get ticked.',
    'compare' => 'Match with the report',
    'waiting' => 'Receipts waiting: :n, total :total',
    'nothing_waiting' => 'No money of this method is waiting in clearing.',
    'pick' => 'Pick',
    'total' => 'Total',
    'differs' => 'Amount differs: :n',
    'not_in_report' => 'Not in the report: :n',
    'report_only' => 'Only in the report: :n',
    'report_says' => 'report says :amount',
    'posts_now' => 'On saving, the money is booked to the bank at once.',
    'goes_to' => 'On saving, the paper goes to :who; the money reaches the bank after their consent.',
    'make' => 'Make the paper',
    'posted' => 'Paper :no made — :net booked to the bank.',
    'waiting_sign' => 'Paper :no made — waiting for consent (net :net).',
];
