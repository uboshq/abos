<?php

declare(strict_types=1);

// ⭐ Beauty — franchise (agreements, disclosure, royalty, cross-redemption, inspections)
return [
    'v' => [
        'not_draft' => 'A disclosure can only be given before the agreement is signed.',
        'ack_before_given' => 'The franchisee cannot acknowledge before the document was given.',
        'needs_disclosure' => 'Give the disclosure document before signing.',
        'not_acknowledged' => 'The franchisee has not acknowledged the latest disclosure document yet.',
        'cooling' => 'The waiting period runs until :date — the agreement cannot be signed before then.',
        'territory_taken' => 'This territory overlaps an exclusive agreement already in force (:docs).',
        'not_live' => 'This agreement is not in force.',
        'period_outside' => 'The agreement was not in force in that month.',
        'month_not_over' => 'Royalty is worked out only after the month is over.',
        'run_locked' => 'This month\'s royalty is already approved and cannot change.',
        'bad_period' => 'Give the month as YYYY-MM.',
        'bad_redemption' => 'Give a valid kind and an amount above zero.',
        'same_company' => 'A redemption in your own company is not a cross-company redemption.',
        'nothing_to_settle' => 'Nothing is left to settle for that month.',
        'checklist_empty' => 'This checklist has no questions or is switched off.',
        'answer_all' => 'Answer every question on the checklist.',
    ],
];
