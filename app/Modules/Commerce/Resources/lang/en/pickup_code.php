<?php

declare(strict_types=1);

// Gap 32 — a pickup needs the buyer's code
return [
    'sms' => 'Your order :no is ready at the shop. Say this code when you collect it: :code',
    'show' => 'Say this code when you collect at the shop:',
    'ask' => 'Buyer\'s code',
    'not_in_bulk' => 'This order needs the buyer\'s code — hand it over from the order page.',
    'refuse' => [
        'wrong' => 'The code does not match. Ask the buyer again.',
        'locked' => 'Too many wrong codes today and no more new codes will be sent — try again tomorrow.',
        'renewed' => 'Too many wrong codes — a new code was made for safety; the buyer finds it on their page (and by SMS with consent).',
    ],
];
