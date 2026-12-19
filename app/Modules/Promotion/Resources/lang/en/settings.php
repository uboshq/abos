<?php

declare(strict_types=1);

return [
    'combines_default' => 'Starting value for a new offer when more than one fits a bill',
    'needs_approval' => 'A promotion needs approval before it runs',
    'points_auto' => 'Points on every bill (no offer needed)',
    'points_per_amount' => 'Spend for 1 point (taka)',
    'loyalty_point_value' => '1 point = taka off',
    'loyalty_valid_days' => 'Points valid for (days; 0 = never expire)',
    'points_min_redeem' => 'Minimum points to spend',
    'points_max_bill_percent' => 'Max % of a bill payable by points',
    'points_no_earn_above_discount' => 'No points when extra discount is above this % (0 = no limit)',
    'cashback_days' => 'Cashback store credit valid for (days, 0 = no expiry)',
    'points_excluded_categories' => 'Categories that earn no points',
    'points_campaign_multiplier' => 'Campaign multiplier (e.g. 2 = double points; 1 = none)',
    'points_campaign_from' => 'Campaign from',
    'points_campaign_to' => 'Campaign to',
    'points_join_bonus' => 'Welcome bonus on the first bill (points; 0 = none)',
    'points_birthday_bonus' => 'Birthday bonus (points; 0 = none)',
    'points_referral_bonus' => 'Referral bonus to the referrer on the new customer\'s first bill (points; 0 = none)',
    'points_defer' => 'Hold the value of points as a liability — IFRS 15 (part of the sale deferred until points are spent or expire)',
    'points_redemption_rate' => 'Expected share of points that will be spent (%) — the liability is measured at this rate',
    'points_expiry_warn_days' => 'SMS the customer this many days before points expire (0 = off)',
];
