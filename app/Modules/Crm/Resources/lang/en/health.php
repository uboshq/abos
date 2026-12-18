<?php

declare(strict_types=1);

// ⭐ CRM তৃতীয় ফাঁক ১২ — গ্রাহকের স্বাস্থ্য ([[CustomerHealth]])
return [
    'title' => 'Customer health',
    'title_note' => 'Who is going quiet, owes too long or is unhappy — lowest score first. Worked out every night by plain rules, each one shown.',
    'average' => 'Average score',
    'showing' => 'Showing: :band.',
    'all' => 'Show all',
    'none' => 'No scores yet — they are worked out every night.',
    'customer' => 'Customer',
    'score' => 'Score',
    'band' => 'Band',
    'why' => 'Why',
    'as_of' => 'As of',
    'newly' => 'New',
    'panel_title' => 'Customer health',
    'all_good' => 'Nothing pulls the score down.',
    'rules_note' => 'Plain rules from purchases, overdue bills, open complaints and surveys — no guessing.',
    'bands' => [
        'healthy' => 'Healthy',
        'watch' => 'Watch',
        'at_risk' => 'At risk',
    ],
    'reasons' => [
        'quiet_30' => 'No purchase for 30+ days',
        'quiet_60' => 'No purchase for 60+ days',
        'quiet_120' => 'No purchase for 120+ days',
        'no_purchase' => 'No purchase in a year',
        'sales_halved' => 'Buying half or less than before',
        'sales_down' => 'Buying a quarter less',
        'sales_up' => 'Buying a quarter more',
        'overdue' => 'An overdue bill',
        'overdue_many' => 'Three or more overdue bills',
        'open_tickets' => 'Open complaints',
        'sla_breached' => 'A complaint past its promised time',
        'detractor' => 'Low NPS answer',
        'promoter' => 'High NPS answer',
        'unhappy' => 'Unhappy with support',
    ],
];
