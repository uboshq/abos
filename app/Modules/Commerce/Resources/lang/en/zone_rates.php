<?php

// Gap 56 - delivery charge steps by the goods amount, per zone.
return [
    'field' => 'Charge by goods amount',
    'hint' => 'One line each: goods from = charge, e.g. 3000=120. A step cannot be below the zone charge (lower is a discount; use free delivery, which is signed).',
    'weight_field' => 'Charge by weight (grams)',
    'weight_hint' => 'One line each: grams from = charge, e.g. 2000=100. Used only when every product in the order has a weight; the higher of the two steps applies.',
    'refuse' => [
        'line' => 'Write each line as goods=charge, e.g. 3000=120 (wrong: :line).',
        'twice' => 'The goods amount :from is written twice.',
        'below_base' => 'Charge :charge is below the zone charge. A lower charge is a discount; use free delivery, which is signed.',
        'too_many' => 'At most :n steps per zone.',
    ],
];
