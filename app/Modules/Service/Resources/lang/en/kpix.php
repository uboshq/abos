<?php

declare(strict_types=1);

return [
    'csv' => 'Download CSV',
    'csv_period' => 'Period :from to :to',
    'csv_col' => ['key' => 'Key', 'label' => 'Measure', 'now' => 'This period', 'before' => 'Previous period', 'change' => 'Change'],
    'weekly_title' => 'Service last week (:from – :to)',
    'weekly_body' => 'In :in · out :out · revenue :revenue · first-time fix :ftf',
    'ret_title' => 'Returning customers',
    'ret_hint' => 'Jobs received in the period from a customer who had another job in the 12 months before. Customers are known by phone, else by their customer record.',
    'ret_is' => ['jobs' => 'Received', 'known' => 'Jobs of known customers', 'returning' => 'Jobs of returning customers', 'rate' => 'Return rate', 'avg_gap_days' => 'Average gap (days)'],
    'util_title' => 'Technician utilisation — last 12 weeks',
    'util_hint' => 'Clocked work time in the week ÷ :h hours a week (a setting). Blank = no clock ran that week.',
    'util_tech' => 'Technician',
    'util_hours' => 'Total hours',
    'util_none' => 'No active technician in the branches you see.',
    'util_total' => 'Total',
];
