<?php

// Gap 75 - order queue: zone and courier filters, tracking CSV import.
return [
    'zone' => 'Delivery zone',
    'courier' => 'Courier',
    'file' => 'Tracking CSV',
    'import' => 'Mark shipped from CSV',
    'hint' => 'Columns: order number, tracking number, consignment number (optional). Up to :max rows. Each row is checked on its own.',
    'imported' => ':count order(s) marked shipped.',
    'row' => 'Row :n',
    'no_order' => 'no such order in this branch.',
    'tracking_twice' => 'this tracking number is already on another row of the file.',
    'tracking_used' => 'tracking number :code is already on another parcel of this courier.',
    'too_many' => 'The file has more than :max rows. Split it and upload again.',
    'bad_row' => 'Row :n is not right: give an order number and a tracking number of letters and digits.',
    'empty' => 'The file has no rows.',
];
