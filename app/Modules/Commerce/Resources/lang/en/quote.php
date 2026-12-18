<?php

declare(strict_types=1);

// ⭐ E2 — trade buyer asks the shop for a price (a sales quotation)
return [
    'ask' => 'Ask for a quote',
    'ask_hint' => 'Send these quantities to the shop for a price. Nothing is ordered yet.',
    'asked' => 'Your quote request was sent. You will see the price here once the shop sends it.',
    'narration' => 'Web quote request :shop',
    'no_reason' => 'Declined by the buyer on the web',
    'accepted' => 'You accepted the quote. The shop will turn it into an order.',
    'rejected' => 'You declined the quote.',
    'see_order' => 'See order :no',
    'ordered' => 'The shop has turned this into an order.',
    'mine' => 'My quotes',
    'waiting' => 'Waiting for the shop',
    'valid_until' => 'valid until :date',
    'accept' => 'Accept',
    'reject' => 'Decline',
    'reason' => 'Reason (optional)',
    'list_title' => 'Quote requests',
    'list_note' => 'Requests from trade buyers on the web. Each one is a sales quotation: change the price, sign and send it there.',
    'none' => 'No quote requests yet.',
    'col' => [
        'quotation' => 'Quotation',
        'shop' => 'Shop',
        'buyer' => 'Buyer',
        'note' => 'Note',
        'total' => 'Total',
        'status' => 'Status',
        'asked' => 'Asked',
    ],
    'refuse' => [
        'trade_only' => 'Only a logged-in trade buyer can ask for a quote.',
        'too_many' => 'You already have :n quotes waiting for the shop. Please wait for an answer first.',
        'lines' => 'Enter a quantity for at least one product on sale (up to 50 lines).',
        'not_open' => 'This quote is no longer open for an answer.',
    ],
];
