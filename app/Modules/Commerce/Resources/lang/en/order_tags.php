<?php

declare(strict_types=1);

// Gap 44 — staff tags on an online order
return [
    'field' => 'Tags',
    'hint' => 'Comma separated, for example: urgent, big buyer. Letters, numbers, spaces, - and _. Empty clears all.',
    'save' => 'Keep tags',
    'saved' => ':n tags kept.',
    'filtered' => 'Orders tagged ":tag"',
    'clear' => 'All orders',
    'refuse' => [
        'bad' => '":tag" is not a tag — letters, numbers, spaces, - and _ only, at most :max characters.',
        'too_many' => 'At most :max tags.',
    ],
];
