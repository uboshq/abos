<?php

declare(strict_types=1);

// ⭐ বিউটি — রোস্টার (Service Mgt)
return [
    'title' => 'Rota',
    'week_of' => 'Week of :date',
    'prev' => 'Previous week',
    'next' => 'Next week',
    'copy' => 'Copy last week here',
    'hours' => 'Hours',
    'off' => 'Off',
    'leave' => 'On leave',
    'elsewhere' => 'At another branch',
    'transfer' => 'Transfer',
    'empty' => 'No one works at this branch this week.',
    'edit' => 'Set a shift',
    'save' => 'Save shift',
    'remove' => 'Remove shift',
    'f' => [
        'week' => 'Week', 'has' => 'Who', 'has_shift' => 'Has a shift',
        'professional' => 'Person', 'branch' => 'Branch', 'date' => 'Date', 'start' => 'From', 'end' => 'To', 'breaks' => 'Breaks',
    ],
    'h' => [
        'breaks' => 'e.g. 13:00-14:00, 17:30-17:45 (Friday prayer too)',
        'transfer' => 'Pick another branch to send the person there that day.',
    ],
    'm' => [
        'saved' => 'Shift saved.',
        'removed' => 'Shift removed.',
        'copied' => ':n shift(s) copied, :skipped skipped (leave, already set or clashing).',
    ],
    'v' => [
        'bad_time' => 'The shift must end after it starts (HH:MM).',
        'bad_break' => 'Break :break must sit inside the shift and not overlap another.',
        'overlap' => 'The person already works :from–:to at another branch that day.',
        'on_leave' => 'The person is on approved leave that day.',
        'bookings_outside' => ':n booking(s) of this person fall outside — move them first.',
        'nothing_to_copy' => 'Last week has no shifts at this branch.',
    ],
    // ⭐ Rota against attendance (§13-58)
    'att' => [
        'title' => 'Rota vs attendance',
        'branch' => 'Branch', 'from' => 'From', 'to' => 'To', 'outcome' => 'Outcome', 'show' => 'Show', 'all' => 'All',
        'date' => 'Day', 'person' => 'Staff', 'shift' => 'Shift', 'in' => 'In', 'out' => 'Out', 'late' => 'Late (min)',
        'empty' => 'No shift at this branch in this period.',
        'hint' => 'Attendance is kept by HR; arriving more than :grace minutes after the shift start counts as late.',
        'late_total' => 'Total late (min)',
        'outcomes' => ['ok' => 'On time', 'late' => 'Late', 'absent' => 'Absent', 'leave' => 'On leave', 'holiday' => 'Holiday', 'missing' => 'Not marked', 'no_hr' => 'Not linked to HR'],
    ],
];
