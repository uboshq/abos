<?php

declare(strict_types=1);

return [
    'dealer_screens' => 'Dealer screens (dealer list, bindings, field force)',
    'require_bn_name' => 'Bangla name required for customers',
    'credit_limit_enabled' => 'Credit limit',
    'block_over_limit' => 'Block confirming a bill over the limit',
    'show_photo_on_print' => 'Customer photo on printouts',
    'alert_over_limit' => 'Say on the home screen when a customer is over their credit limit',
    'alert_receivable_over' => 'Say when total receivable passes this amount (0 = do not)',
    'overdue_stop' => 'Stop new credit once any bill is past its due date — even with limit room left',
    'overdue_block_days' => 'Grace days after the due date before new credit stops (0 = from the day after the due date)',

    // শূন্য লিমিটের অর্থ — মালিকের সুইচ
    'zero_limit_blocks' => 'No limit means no credit (zero means zero)',
];
