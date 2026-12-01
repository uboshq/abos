<?php

declare(strict_types=1);

// Sales Intelligence — messages (step 2, 1 Dec 2026)
return [
    'linked' => 'Linked',
    'not_linked' => 'No',
    'active' => 'Active',
    'inactive' => 'Inactive',
    'distributor_count' => '{0} No distributors|{1} :count distributor|[2,*] :count distributors',
    'distributor_search' => 'Search: name, code, owner, phone…',
    'no_distributors' => 'No distributors yet. Add territories to the area tree first, then distributors.',
    'distributor_saved' => ':name saved.',
    'credit_limit_hint' => 'Leave blank for no limit; 0 means no credit at all.',
    'saved' => ':name saved.',
    'route_count' => '{0} No routes|{1} :count route|[2,*] :count routes',
    'route_search' => 'Search: route name, code…',
    'no_routes' => 'No routes yet. Add a distributor first, then its routes.',
    'outlet_count' => '{0} No outlets|{1} :count outlet|[2,*] :count outlets',
    'outlet_search' => 'Search: outlet, code, shopkeeper, phone…',
    'no_outlets' => 'No outlets yet.',
    'route_of_another_distributor' => "This route belongs to another distributor — pick a route of the outlet's distributor.",
    'weekday' => [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'],
    'kind' => ['grocery' => 'Grocery', 'supershop' => 'Supershop', 'pharmacy' => 'Pharmacy', 'wholesale' => 'Wholesale', 'other' => 'Other'],
];
