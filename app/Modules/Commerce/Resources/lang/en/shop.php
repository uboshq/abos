<?php

declare(strict_types=1);

return [
    'status' => [
        'draft' => 'Draft',
        'live' => 'Live',
        'closed' => 'Closed',
    ],
    'refuse' => [
        'move' => 'The shop cannot go from ":from" to ":to".',
        'no_price_list' => 'Choose the shop\'s price list before it goes live.',
        'no_warehouse' => 'Add at least one warehouse before the shop goes live.',
        'no_domain' => 'Give the shop its main address (domain) before it goes live.',
        'host_taken' => 'The address ":host" belongs to another shop.',
        'warehouse_elsewhere' => 'That warehouse is in another branch — choose one of the shop\'s branch.',
    ],
];
