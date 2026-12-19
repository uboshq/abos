<?php

declare(strict_types=1);

/*
 * Old dues of parties already in the books, from a file — MRG, 21 December 2026.
 */
return [
    'customer_kind' => 'Customers\' old dues (existing customers)',
    'supplier_kind' => 'Suppliers\' old dues (existing suppliers)',
    'code' => 'Code',
    'phone' => 'Phone',
    'amount' => 'Old due',
    'date' => 'Due date',
    'zero' => 'The due is zero — nothing to bring in. Remove the row or write the amount.',
    'no_code' => 'Nobody with code ":code" in the books.',
    'no_phone' => 'Nobody with phone ":phone" in the books.',
    'phone_many' => 'Phone ":phone" belongs to more than one — write the code.',
    'code_or_phone' => 'Code or phone — one is needed.',
    'already' => ':party — the old due is already in the books.',
    'twice' => ':party is also on an earlier row of this file.',
];
