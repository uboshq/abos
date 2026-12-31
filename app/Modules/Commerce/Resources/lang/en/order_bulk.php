<?php

declare(strict_types=1);

// Gap 28 — many online orders made ready or handed over at once from the list
return [
    'pick' => 'Pick',
    'ready' => 'Mark picked ready',
    'hand_over' => 'Hand over picked',
    'ship' => 'Send selected by courier (up to :max)',
    'hint' => 'Up to :max at a time. Each is checked on its own — any that cannot move are listed with the reason.',
    'done' => ':count order(s) moved on.',
    'failed' => 'These did not move:',
    'pickup_only' => 'Home-delivery orders are handed over through the courier — bulk hand-over is for pickup orders only.',
    'missing' => ':count order(s) were not found in this branch.',
];
