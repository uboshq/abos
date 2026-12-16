<?php

declare(strict_types=1);

// ⭐ Retail মেনুর প্রমোশনের পাতা ([[RetailPromosController]])
return [
    'offer' => 'Offer',
    'type' => 'Kind',
    'period' => 'Period',
    'status' => 'Status',
    'by' => 'Made by',
    'new' => 'New offer',
    'empty' => 'No offers of this kind yet.',
    'hint' => [
        'bundles' => 'Buy the set together, get the price: every product of the set must be on the bill. Each offer is signed before it runs.',
        'happy_hours' => 'Offers that open only in a daily window (for example 3–5 pm, Fri–Sat). Set the hours on the offer while it is a draft.',
        'special_discounts' => 'Discounts for a named customer or a customer group (staff, student, senior). Add the customer or group on the offer.',
        'cashback' => 'After the bill is paid, the customer gets store credit on a card in their name (spend ≥ X, get ৳Y). Each offer is signed before it runs; the credit is booked as discount given.',
        'stamp_cards' => 'Buy N times, the Nth purchase gets the reward. Make an offer and set "Stamp card" on it; a stamp is added on each matching paid bill.',
        'referrals' => 'A referred customer gets the offer on their first bill, and the customer who brought them can get store credit. Set "Referred by" on the customer.',
        'birthday_rewards' => 'Opens on the customer\'s birthday (and the days after, if set). Needs the date of birth on the customer.',
        'markdowns' => 'Clearance price cuts on products, categories or brands, for everyone, for a set period. Add the products on the offer.',
    ],
];
