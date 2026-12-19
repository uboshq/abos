<?php

declare(strict_types=1);

/*
 * Price file — prices of existing products at once, MRG 21 December 2026.
 */
return [
    'kind' => 'Product price change (sample with today\'s prices)',
    'button' => 'Prices in Excel',
    'paper' => 'Price file',
    'name_only' => 'Name (to recognise only)',
    'purchase_next' => 'Purchase price (for the next purchase)',
    'refused' => 'If any row is wrong no price changes — fix the wrong rows and upload the whole file again.',
    'zero' => ':column is zero — a price cannot be zero. Leave the cell empty to keep it.',
    'cost_key' => 'You may not change the purchase price — leave the cell empty.',
    'twice' => ':product is also on an earlier row of this file.',
    'no_code' => 'No product with code ":code".',
    'no_barcode' => 'No product with barcode ":barcode".',
    'barcode_many' => 'Barcode ":barcode" belongs to more than one product — write the code.',
    'code_or_barcode' => 'Code or barcode — one is needed.',
    'barcode_as_number' => 'Excel turned the barcode into a figure (like 8.9E+12) — write the code, or set the column to Text and enter the barcode again.',
    'change' => ':what :old → :new',
    'no_change' => 'No change',
    'filters' => 'Which products in the sample',
    'all' => 'All',
    'download' => 'Download the sample with today\'s prices',
    'preview' => 'Before → after',
];
