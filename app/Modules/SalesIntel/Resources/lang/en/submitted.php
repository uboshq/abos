<?php

declare(strict_types=1);

// ⭐ My submitted reports (sample v4 screen 18, owner "ok", 5 Dec 2026)
return [
    'info' => 'Every entry I wrote, by state. After submitting nothing changes quietly; only drafts and entries returned for correction can be fixed. Each opens its full page.',
    'tab' => ['draft' => 'Draft', 'waiting' => 'Waiting', 'returned' => 'Returned for correction', 'approved' => 'Approved', 'rejected' => 'Rejected'],
    'count' => '{0} No entries|{1} :count entry|[2,*] :count entries',
    'search' => 'Search: number, reference, distributor…',
    'col_no' => 'Number',
    'col_source' => 'From',
    'col_with' => 'With',
    'col_when' => 'Submitted',
    'source' => ['sr' => 'SR', 'distributor' => 'Distributor', 'office' => 'Office', 'abos' => 'From ABOS'],
    'with_me' => 'Me (not submitted)',
    'with_boss' => 'AM :name',
    'with_reviewer' => 'Reviewer',
    'today' => 'Today',
    'yesterday' => 'Yesterday',
    'fix' => 'Fix',
    'none' => [
        'draft' => 'No drafts.',
        'waiting' => 'Nothing is waiting for review.',
        'returned' => 'Nothing was returned for correction.',
        'approved' => 'No entry has been approved yet.',
        'rejected' => 'No entry was rejected.',
    ],
];
