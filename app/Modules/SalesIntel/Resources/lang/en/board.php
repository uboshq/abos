<?php

declare(strict_types=1);

// ⭐ Depots and SRs this month (sample v6 screen 28)
return [
    'info' => "Each depot's approved secondary sales (net), the paths it came by, and its share of the total. Share % = depot amount × 100 ÷ all depots' total. Top SR targets come from the approved target plan; % of target = achieved × 100 ÷ target. Entries stuck on unmatched codes are not counted; they are shown apart.",
    'period' => ':from to :to',
    'k_secondary' => 'Secondary sales',
    'of_target' => ':pct of the month target :target',
    'no_target' => 'No approved target for this month',
    'k_srs' => 'SRs who sold',
    'k_srs_note' => 'counted up to the top 10',
    'k_outlets' => 'Outlets visited',
    'k_outlets_note' => 'distinct outlets of the top SRs, added',
    'k_waiting' => 'Waiting entries',
    'k_waiting_note' => 'they land once the codes match',
    'by_depot' => 'Secondary by depot',
    'source' => 'Came by',
    'secondary' => 'Secondary',
    'share' => 'Share',
    'total' => 'Total',
    'top_srs' => 'Top SRs',
    'outlets' => 'Outlets',
    'target' => 'Target',
    'of_target_col' => 'Of target',
    'none' => 'No approved secondary sales in this period.',
    'check' => 'Check the sums:',
];
