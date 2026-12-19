<?php

declare(strict_types=1);

return [
    'menu' => 'Field access',
    'title' => 'Field access',
    'title_note' => 'Hide phone numbers, emails and deal amounts from staff who do not hold the key for them.',
    'on' => 'Guard is on',
    'off' => 'Guard is off — everyone who sees a record sees all its fields',
    'contact_rule' => 'Phone and email need the key "See phone and email" (crm.fields.contact).',
    'value_rule' => 'Deal and lead amounts need the key "See deal amounts" (crm.fields.value); without it the amount columns leave reports and their CSV.',
    'where' => 'Covers CRM lists, panels, reports and report CSV. Records themselves never change.',
    'turn_on' => 'Turn the guard on',
    'turn_off' => 'Turn the guard off',
    'now_on' => 'Field guard turned on.',
    'now_off' => 'Field guard turned off.',
    'forecast_needs_value' => 'The forecast shows deal amounts only — it needs the key "See deal amounts" while the field guard is on.',
    'setting' => 'CRM field guard',
    'owned_where' => 'changed on CRM → Field access',
    'recording' => 'Call recording',
    'recording_days' => 'Keep call recordings (days)',
    'recording_where' => 'changed on CRM → My day',
    'demo_seeded_at' => 'Sample CRM filled on',
    'demo_seeded_where' => 'Only the sample CRM fill (crm:demo) sets this; it cannot be changed by hand.',
];
