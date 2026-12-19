<?php

declare(strict_types=1);

// Free delivery over an amount: a discount, so every rule is signed first
return [
    'title' => 'Free delivery',
    'intro' => 'Home delivery is free when the goods come to at least the amount. A new rule or a new amount goes for signature first and changes nothing until it is signed; stopping needs no signature.',
    'doc' => 'Free delivery rule',
    'approval' => 'Free delivery (discount)',
    'reason' => 'Free delivery rule :code',
    'shop' => 'Shop',
    'min_goods' => 'Goods at least',
    'zone' => 'Delivery zone',
    'waived_each' => 'Charge waived per order',
    'state' => 'State',
    'actions' => 'Actions',
    'send' => 'Send for signature',
    'stop' => 'Stop',
    'none' => 'No free delivery rule yet.',
    'sent' => 'Rule :code sent for signature. It starts once it is signed.',
    'stopped' => 'Rule :code stopped.',
    'status' => [
        'draft' => 'Draft',
        'pending' => 'Waiting for signature',
        'approved' => 'On',
        'rejected' => 'Not signed',
        'ended' => 'Ended',
    ],
    'hint' => 'Free home delivery on goods of :amount or more.',
    'line' => 'Free delivery (rule :code)',
    'refuse' => [
        'amount' => 'Enter an amount above zero.',
        'waiting' => 'A rule for this shop is already waiting for signature; stop it first.',
        'locked' => 'This rule can no longer be changed.',
        'no_signer' => 'Free delivery is a discount and needs a signature, but no signer is set for it (or signing is off). Set a signing flow for free delivery first.',
    ],
];
