<?php

declare(strict_types=1);

return [
    'imei_check_digit' => 'The IMEI check digit does not match — check the 15 digits again',
    'kind_not_allowed' => '":kind" does not apply to this device — no warranty on record, or voided by its condition',
    'move_not_allowed' => 'Cannot go from ":from" to ":to" — paid work needs the customer\'s approval first',
    'outcome_needed' => 'Pick the outcome — repaired, could not repair, or customer declined',
    'reason_needed' => 'Write the reason for cancelling',
    'technician_inactive' => 'This technician is switched off',
    'job_closed' => 'The card is no longer open',
    'quote_wrong_stage' => 'A quote can only follow the start of diagnosis',
    'part_unknown' => 'No product has the code ":code"',
    'consent_via' => 'Pick how the approval was taken',
    'not_awaiting_consent' => 'The card is not waiting for approval',
    'clock_wrong_stage' => 'The clock runs only during diagnosis and repair',
    'rma_needs_warranty' => 'Only our own sale, in warranty, can go to the brand',
    'rma_wrong_stage' => 'It can go only from check-in or diagnosis, and only once',
    'rma_not_out' => 'The device is not out with a brand',
    'claim_state' => 'Pick the claim status',
    'claim_needs_warranty' => 'Claims are only for warranty jobs',
    'bill_when_ready' => 'A job is billed only once it is ready.',
    'already_billed' => 'This job is already billed (:no).',
    'nothing_to_bill' => 'There is nothing to charge on this job.',
    'deliver_when_ready' => 'A device is handed over only once the job is ready.',
    'pay_first' => 'Take the bill\'s payment at the counter first, then hand over the device.',
    'part_without_product' => 'Part ":part" is not linked to a product — give a product code in the quote.',
    'service_product_missing' => 'Set ":setting" in settings — the code of a service product (no stock).',
];
