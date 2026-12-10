<?php

declare(strict_types=1);

// ⭐ Depot stock (plan item 5; sample v6 screen 24 "depot stock · seen by: NSM")
return [
    'info' => "The day-end stock each depot's own software sends, by product. By default each depot's last day sent; pick a date to see only that day. Quantities are in units (piece/pack), so different products are never added up. Zero means \"out\"; a product with no news is not listed.",
    'col_code' => 'Product code',
    'col_product' => 'Product',
    'col_qty' => 'Stock (units)',
    'col_as_of' => 'Stock day',
    'col_came' => 'Arrived',
    'out' => 'Out (0)',
    'last_day' => "Each depot's last day sent",
    'on_day' => 'Stock on :date',
    'pick_day' => 'Day',
    'show' => 'Show',
    'back_to_last' => 'Back to the last day',
    'search' => 'Search: depot, product or code…',
    'none' => "No depot has sent stock yet. Give an API key the \"stock\" scope and the depot's software can send it at day end.",
];
