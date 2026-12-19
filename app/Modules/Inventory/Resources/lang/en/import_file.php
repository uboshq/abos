<?php

declare(strict_types=1);

/*
 * Products and opening stock from a file — MRG, 21 December 2026.
 */
return [
    'refused_products' => 'If any row is wrong no product is added — fix the wrong rows and upload the whole file again.',
    'refused_opening' => 'If any row is wrong no stock is added — fix the wrong rows and upload the whole file again.',
    'yes_no' => ':column has ":value" — write yes/no (or 1/0).',
    'serial_kind_bad' => 'Number type ":value" is not known — write imei or serial.',
    'imei' => 'IMEI',
    'pieces_needed' => ':product keeps a number for every piece — give the numbers in the imei or serial column.',
    'imei_as_number' => 'Excel turned the number into a figure (like 3.57E+14) and lost the last digits. Set the column to Text and enter the numbers again.',
    'serial_product_no_imei' => ':product takes serial numbers — put them in the serial column, not imei.',
    'serial_count' => ':imei IMEIs but :serial serials — one each per piece, they must match.',
    'rows_differ' => ':product — :warehouse: the rows differ in date, lot or expiry. Rows of one product and store go in together, so keep them the same.',
    'twice_in_file' => ':product — :warehouse appears twice in the file. Put it on one row.',
];
