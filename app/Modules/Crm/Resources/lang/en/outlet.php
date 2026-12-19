<?php

declare(strict_types=1);

/* ⭐ CRM fifth gap 33 — shop / outlet CRM */
return [
    'title' => 'Shops and outlets',
    'title_note' => 'Who has gone quiet, who owes most, and what the area sells but this shop does not keep',
    'sales_off' => 'Sales is off — these lists come from posted bills.',
    'none' => 'Nothing here.',
    'customer' => 'Shop',
    'why' => 'Why',
    'views' => [
        'quiet' => 'Not bought in :n days',
        'dues' => 'Most overdue',
        'gaps' => 'The area sells it, this shop does not',
    ],
    'why_quiet' => 'Last bill :date — :n days ago',
    'why_dues' => ':n overdue bills, :amount',
    'why_gap' => ':pct% of shops in :area buy :category; this one does not',
    'settings' => 'Rules for this page',
    'knobs' => [
        'quiet_days' => 'Quiet after (days)',
        'gap_days' => 'Look back for the area rule (days)',
        'gap_pct' => 'Share of the area\'s shops (%)',
    ],
    'save' => 'Save',
    'saved' => 'Rules saved.',
    'setting_where' => 'changed on CRM → Shops and outlets',
];
