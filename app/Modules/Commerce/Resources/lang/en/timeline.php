<?php

declare(strict_types=1);

// Gap 42 — the order timeline on the staff order page
return [
    'title' => 'Timeline',
    'placed' => 'Order placed (:channel)',
    'terms' => 'Buyer accepted the shop\'s terms',
    'pay_started' => 'Payment started — :amount, :via',
    'pay_paid' => 'Payment received — :amount, :via',
    'pay_failed' => 'Payment did not go through — :via',
    'pay_refunded' => 'Refunded — :amount',
    'gift_card' => 'Gift card or store credit — :amount',
    'address_changed' => 'Buyer changed the delivery address (change :n)',
    'held' => 'Put on hold — :reason',
    'ready' => 'Made ready',
    'handed_over' => 'Handed over',
    'cancelled' => 'Cancelled — :reason',
    'shipment' => 'Parcel booked — :courier :code',
    'courier' => 'Courier update — :status',
    'return_asked' => 'Buyer asked for a return',
    'return_decided' => 'Return decided — :status',
];
