<?php

declare(strict_types=1);

// ⭐ Beauty — restocking the backbar (§13-66)
return [
    'title' => 'Backbar stock',
    'branch' => 'Branch',
    'show' => 'Show',
    'f' => ['product' => 'Product', 'main' => 'In main warehouse', 'backbar' => 'In backbar', 'per_service' => 'Needed per service', 'state' => 'State', 'move' => 'Send'],
    'short' => 'Low',
    'enough' => 'Enough',
    'empty' => 'No product is in any service recipe.',
    'no_backbar' => 'This branch has no backbar warehouse — set it on the branch page; until then service stock is taken from the main warehouse.',
    'no_main' => 'This branch has no warehouse other than the backbar.',
    'submit' => 'Make the transfer',
    'nothing' => 'Enter a quantity for at least one product.',
    'narration' => 'Backbar restock',
    'created' => 'Transfer drafted — dispatch it, then receive it at the backbar.',
];
