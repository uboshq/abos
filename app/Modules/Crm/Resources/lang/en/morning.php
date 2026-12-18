<?php

declare(strict_types=1);

/* ⭐ CRM fifth gap 35 — the owner's morning page */
return [
    'title' => 'Morning page',
    'title_note' => 'What came in on :date and what went wrong — nothing is sent on its own',
    'day' => 'Day',
    'show' => 'Show',
    'leads' => 'New leads',
    'deals' => 'Deals',
    'deals_line' => 'new :new · won :won · lost :lost',
    'won_value' => 'Won value :amount',
    'tickets' => 'Tickets',
    'tickets_line' => 'new :new · resolved :resolved · escalated :escalated',
    'returns' => 'Returns',
    'sales_line' => ':n bills, net sales :amount',
    'sales_off' => 'Sales is off',
    'problems' => 'What went wrong',
    'no_problems' => 'Nothing went wrong.',
    'why' => [
        'tickets_late' => ':n open tickets are past their resolve time',
        'tasks_late' => ':n tasks are late and still open',
        'deals_stuck' => ':n deals have sat in a stage too long or have no next step',
        'customers_at_risk' => ':n customers fell to at risk that day',
        'leads_unowned' => ':n new leads of that day went to no one',
    ],
];
