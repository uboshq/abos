<?php

declare(strict_types=1);

return [
    'title' => 'Notification dashboard',
    'subtitle' => 'Notifications, deliveries and channel state for the last 30 days — for the branch picked in the header.',
    'total' => 'Total notifications',
    'total_hint' => 'Notifications in the bell in the last 30 days (per recipient)',
    'unread' => 'Unread',
    'unread_hint' => 'Not read yet and not archived',
    'delivered' => 'Delivered outside',
    'delivered_hint' => 'Delivered by e-mail or push in the last 30 days',
    'failed' => 'Failed',
    'failed_hint' => 'In the failed list — no further tries by themselves',
    'pending' => 'Pending',
    'pending_hint' => 'Queued, in progress, due for a retry, or held for a digest',
    'health' => 'Channel success',
    'health_hint' => 'Share of deliveries finished in the last 7 days that arrived',
    'trend' => 'Last 14 days',
    'trend_bell' => 'In the bell',
    'trend_out' => 'Delivered outside',
    'by_channel' => 'Deliveries by channel',
    'by_channel_hint' => 'How many deliveries each channel got in the last 30 days',
    'recent' => 'Recent notifications',
    'recent_empty' => 'No notifications yet.',

    // ⭐ Chart board (owner, 20 Nov 2026)
    'funnel' => 'Notified → seen → read',
    // ⓘ with the names of the three number boxes the chart replaced
    'funnel_hint' => 'Total notifications :total · :unread unread now · :range',
    'funnel_bell' => 'Sent',
    'funnel_seen' => 'Delivered (seen)',
    'funnel_read' => 'Read',
    'deliveries' => 'deliveries',
    'daily' => 'Notifications per day — 30 days',
    'daily_hint' => 'Delivered outside :delivered · :range · daily total on top',
    'today' => 'Today',
    'health_chart_hint' => 'Last 7 days, by channel · black mark = 95% goal',
    'by_module' => 'Notifications by kind of work',
    'by_module_hint' => ':range · by module',
    'others' => 'Others',
    'when_read' => 'When they are read',
    'when_read_hint' => ':range · weekday × time of day',
    'weekdays' => [0 => 'Sun', 1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat'],
    'bands' => ['Morning', 'Midday', 'Afternoon', 'Evening', 'Night'],
    'viz_funnel' => 'Sent → delivered → read',
    'viz_by_channel' => 'By channel',
    'viz_health' => 'Channel health',
    // Own-look extra (7 Dec 2026)
    'by_priority' => 'By priority',
    'by_priority_hint' => ':range · bell notifications',
    'by_priority_center' => 'notifications',
];
