<?php

declare(strict_types=1);

// Card instalment (EMI) plans — 12 Dec 2026 ([[EmiPlan]], [[EmiPlanService]])
return [
    'plan_label' => ':method · :months months',
    'method_not_card' => 'An EMI plan is only for a bank card method whose account is a bank.',
    'months_not_offered' => 'The tenor must be one of: :list months.',
    'rate_out_of_range' => 'The shop charge is between 0 and 100%.',
    'min_negative' => 'The minimum amount cannot be negative.',
    'plan_exists' => 'This method already has a :months-month plan.',
];
