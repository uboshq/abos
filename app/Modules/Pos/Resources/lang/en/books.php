<?php

declare(strict_types=1);

return [
    'from' => 'From',
    'to' => 'To',
    'show' => 'Show',
    'empty' => 'Nothing in this period.',
    'limited' => 'Showing the latest :n — narrow the dates to see the rest.',
    'print' => 'Print receipt',
    'open_counter' => 'Open counter',
    'buy_now' => 'Go to purchase counter',
    'closed' => 'Closed',
    'open_by' => 'Open — :name (since :since)',
    'move' => ['pickup' => 'Cash pickup', 'bank_deposit' => 'Bank deposit'],
    'lead' => [
        'receipts' => 'Posted sales bills — open one by its number, or print the receipt again.',
        'held_bills' => 'Bills held at the counter — reopen them from the counter\'s held bills.',
        'void_audit' => 'Cancelled bills — who, when and why. A control page.',
        'cash_variance' => 'Cash counted at shift close against the books — red is short, amber is over.',
        'cash_in_out' => 'Cash taken from the drawer and bank deposits during shifts, with the witness.',
        'cashiers' => 'Shifts per cashier and their total variance.',
        'registers' => 'Every cash drawer — open or not, who runs it, its cash limit.',
        'reorder' => 'Products below their reorder level — lowest first, with how much to order.',
    ],
    'col' => [
        'no' => 'No.', 'date' => 'Date', 'customer' => 'Customer', 'total' => 'Total', 'held_at' => 'Held at',
        'cancelled_at' => 'Cancelled at', 'by' => 'By', 'reason' => 'Reason', 'till' => 'Counter', 'cashier' => 'Cashier',
        'shift' => 'Shift', 'expected' => 'Expected', 'counted' => 'Counted', 'difference' => 'Variance', 'when' => 'When',
        'kind' => 'Kind', 'amount' => 'Amount', 'reference' => 'Slip / reference', 'witness' => 'Witness', 'shifts' => 'Shifts',
        'open_now' => 'Open now', 'last_shift' => 'Last shift', 'code' => 'Code', 'name' => 'Name', 'branch' => 'Branch',
        'state' => 'State', 'limit' => 'Cash limit', 'product' => 'Product', 'have' => 'On hand', 'level' => 'Level', 'to_order' => 'To order',
    ],
];
