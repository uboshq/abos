<?php

declare(strict_types=1);

// Gap 23 — shop announcement bar with a schedule
return [
    'title' => 'Shop announcements',
    'intro' => 'A short line on top of every shop page — free delivery tonight, slower delivery over the holiday. Each one shows from its start time until its end time or until you take it down; at most three show at once.',
    'none' => 'No announcements yet.',
    'bar_label' => 'Announcements',
    'col' => [
        'shop' => 'Shop',
        'text' => 'Announcement',
        'from' => 'From',
        'until' => 'Until',
        'state' => 'State',
    ],
    'field' => [
        'text_en' => 'Text (English)',
        'text_bn' => 'Text (Bangla)',
        'link_url' => 'Link (optional)',
        'tone' => 'Colour',
    ],
    'tone' => [
        'info' => 'Information',
        'success' => 'Good news',
        'warning' => 'Caution',
    ],
    'from_hint' => 'Empty = now.',
    'until_hint' => 'Empty = until you take it down.',
    'link_hint' => 'Only an https address.',
    'until_stopped' => 'Until taken down',
    'active' => 'On',
    'ended' => 'Taken down',
    'new_title' => 'New announcement',
    'save' => 'Put it up',
    'saved' => 'The announcement is up.',
    'stop' => 'Take down',
    'stopped' => 'The announcement is taken down.',
    'refuse' => [
        'ends_before' => 'The end must be after the start.',
        'https' => 'The link must be an https address.',
        'too_many' => 'A shop can have at most :max announcements on. Take one down first.',
    ],
];
