<?php

declare(strict_types=1);

// Gap 20 — shop paused for a while
return [
    'title' => 'Shop pauses',
    'intro' => 'During a holiday or stock count the shop stays visible with your message and the reopening time on top, but takes no online orders. Orders placed by staff still work.',
    'none' => 'No pauses yet.',
    'col' => [
        'shop' => 'Shop',
        'from' => 'From',
        'until' => 'Until',
        'message' => 'Message',
        'state' => 'State',
    ],
    'field' => [
        'message_en' => 'Message (English)',
        'message_bn' => 'Message (Bangla)',
    ],
    'from_hint' => 'Empty = now',
    'until_hint' => 'Empty = until lifted by hand',
    'until_stopped' => 'Until lifted',
    'active' => 'Active',
    'ended' => 'Ended',
    'new_title' => 'New pause',
    'save' => 'Set',
    'saved' => 'Shop pause set (any earlier one ended).',
    'stop' => 'Lift',
    'stopped' => 'Pause lifted — the shop takes orders again.',
    'back_on' => 'Taking orders again from: :when',
    'refuse' => [
        'ends_before' => 'The end must be after the start.',
        'closed' => 'The shop is paused for now — it is not taking online orders at the moment.',
    ],
];
