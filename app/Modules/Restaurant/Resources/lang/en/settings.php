<?php

declare(strict_types=1);

/*
 * The restaurant switch — off by default.
 *
 * ABOS's user is a depot, not a restaurant. The day somebody really runs
 * a kitchen, turning this on brings the module back.
 */
return [
    'enabled' => 'Restaurant module on',
    'equipment_warn_days' => 'Warn about equipment service this many days ahead',
    'hygiene_checks_per_day' => 'Hygiene checks expected per day',
    'table_alert_minutes' => 'Mark a table red on the floor after this many minutes open — 0 = never',
    'service_charge_percent' => 'Service charge (%) — added by itself to dine-in bills; 0 = none',
    'analytics_days' => 'Days shown first on the analytics page (7 / 30 / 90)',
    'demo_seeded_at' => 'Sample restaurant filled on',
    'demo_seeded_where' => 'Only the sample-restaurant fill (restaurant:demo) sets this; it cannot be changed by hand.',
];
