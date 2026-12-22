<?php

declare(strict_types=1);

// ⭐ The overview before a direct purchase is confirmed ([[DirectPurchaseOverview]], 4 Oct 2026)
return [
    'title' => 'Purchase overview',
    'term' => 'Terms',
    'term_credit' => 'Credit',
    'term_due' => ':term, due :date',
    'lot' => 'Lot: :lot',
    'expiry' => 'Expiry: :date',
    'free' => 'Free: :qty',
    'discount' => 'Discount: :amount',
    'vat' => 'VAT: :amount',
    'sales_price' => 'Sales price: :amount',
    'gift' => 'Gift: :qty, no price',
    'subtotal' => 'Goods value',
    'discounts' => 'Discounts (line and bill)',
    'vat_total' => 'VAT',
    'net' => 'Supplier bill',
    'paying_now' => 'Paying now',
    'owed' => 'Left owed to the supplier',
    'transport' => 'Freight (:who), added to the cost of the goods',
    'import_duty' => 'Import duty, added to the cost of the goods',
    'clearing_cost' => 'C&F / clearing, added to the cost of the goods',
    'other_cost' => 'Other costs, added to the cost of the goods',
    'signature' => 'This bill needs an approval. Confirming saves it as a draft awaiting approval; until it is approved, the goods do not enter stock or the books.',
    'return_title' => 'Purchase return :no: overview',
    'return_of_bill' => 'Return of bill',
    'return_reason' => 'Reason',
    'return_total' => 'Return total',
    'return_lowers_debt' => 'What we owe the supplier drops by',
    'return_signature' => 'This return needs an approval. Confirming saves it as a draft awaiting approval; until it is approved the goods do not leave the warehouse or reach the books.',
    'sales_price_change' => 'Sale price change: :old → :new',
    'challan_seen' => 'This supplier\'s challan :no already came on bill :bill — check the goods are not entered twice.',
];
