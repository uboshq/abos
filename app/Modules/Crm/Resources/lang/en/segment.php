<?php

declare(strict_types=1);

/* CRM C5 — customer segments ([[SegmentController]]) */
return [
    'segments' => 'Segments',
    'segments_note' => 'Customers by rule or picked by hand — campaigns go to them',
    'new' => 'New segment',
    'none' => 'No segments',
    'name' => 'Name',
    'kind' => 'Kind',
    'kinds' => ['dynamic' => 'By rule', 'static' => 'Picked by hand'],
    'kind_fixed' => 'The kind does not change — open a new segment',
    'rules' => 'Rules',
    'rules_hint' => 'Every rule you fill must match; a rule segment needs at least one',
    'rule' => [
        'branch' => 'Branch', 'customer_type' => 'Customer type', 'mark' => 'Mark', 'tier' => 'Tier',
        'has_phone' => 'Phone', 'has_email' => 'Email', 'created_within_days' => 'New within days',
        'bought_within_days' => 'Bought within days', 'not_bought_days' => 'Not bought for days',
    ],
    'any' => 'Any',
    'yes' => 'Has one',
    'no' => 'None',
    'count' => 'People (in your view)',
    'members' => 'Members',
    'add' => 'Add',
    'remove' => 'Remove',
    'customer' => 'Customer',
    'not_yours' => 'This customer is not in the branch you view',
    'retire' => 'Retire',
    'retire_hint' => 'No longer picked for new campaigns; old campaigns stay',
    'retired' => 'Retired',
    'show_retired' => 'Show retired too',
    'retired_now' => 'Retired',
];
