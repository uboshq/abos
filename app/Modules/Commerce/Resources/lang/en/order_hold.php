<?php

declare(strict_types=1);

// Gap 29 — an online order held with a reason; nothing moves until it is released
return [
    'reason' => 'Reason for the hold',
    'hold' => 'Hold the order',
    'release' => 'Release the hold',
    'is_held' => 'On hold:',
    'since' => 'since :when',
    'held' => 'The order is on hold.',
    'released' => 'The order moves again.',
    'badge' => 'On hold',
    'refuse' => [
        'no_reason' => 'Say why you are holding it.',
        'already' => 'The order is already on hold.',
        'not_held' => 'The order is not on hold.',
        'held' => 'The order is on hold (:reason) — release it first.',
    ],
];
