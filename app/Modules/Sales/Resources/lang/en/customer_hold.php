<?php

declare(strict_types=1);

// ⭐ Keeping stock for a customer (owner, MRG, 20 Dec 2026) - [[CustomerHoldController]]
return [
    'title' => 'Keep stock for a customer',
    'open_title' => 'Kept now',
    'none_open' => 'Nothing of this product is kept for anyone.',
    'new_title' => 'Keep some',
    'customer' => 'Customer',
    'warehouse' => 'Warehouse',
    'lot' => 'Lot',
    'lot_any' => 'No lot',
    'qty' => 'Quantity',
    'keep_until' => 'Keep until',
    'note' => 'Reason',
    'note_hint' => 'e.g. paid an advance, collects on Friday',
    'free_n' => 'for sale :n',
    'keep' => 'Keep',
    'release' => 'Release',
    'nothing_free' => 'No warehouse has stock of this product for sale.',
    'rule' => 'Kept goods leave the stock for sale at the counter. Past the date they are released overnight.',
    'kept' => ':product - :qty kept for :customer.',
    'released' => ':qty released, for sale again.',
    'narration' => 'Kept for :customer - :note',
    'note_needed' => 'Write why you keep it.',
    'qty_needed' => 'The quantity must be more than zero.',
    'date_past' => 'The date must be today or later.',
    'not_goods' => 'A service cannot be kept - only goods.',
    'lot_not_this' => 'This lot is not of this product.',
    'no_reason' => 'The reason "Kept for a customer" is not in the reason list - bring it back in master data.',
    'kept_line' => 'kept :n',
    'held_short' => 'kept',
];
