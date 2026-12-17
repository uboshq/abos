<?php

declare(strict_types=1);

return [
    'enabled' => 'Service Management module on',
    'terms' => 'Job slip terms (blank = standard terms)',
    'sms_on_intake' => 'SMS the customer on check-in',
    'slip_paper' => 'Job slip paper',
    'tag_paper' => 'Device tag size',
    'sms_on_progress' => 'SMS the customer the quote and the ready notice',
    'sla_received' => 'SLA: check-in to technician (hours)',
    'sla_diagnosing' => 'SLA: diagnosis (hours)',
    'sla_awaiting_consent' => 'SLA: customer approval (hours)',
    'sla_awaiting_parts' => 'SLA: waiting for parts (hours)',
    'sla_in_repair' => 'SLA: repair (hours)',
    'sla_qc' => 'SLA: quality check (hours)',
    'sla_ready' => 'SLA: ready to collection (hours)',
    'sla_sent_to_brand' => 'SLA: back from the brand (hours)',
    'labour_code' => 'Labour service product code',
    'diagnosis_code' => 'Diagnosis fee service product code',
    'fee_waived_on_repair' => 'Waive the diagnosis fee when repaired',
    'sms_feedback' => 'Feedback SMS after handover',
    'remind_days' => 'Reminder days for uncollected devices (comma separated, e.g. 30,60,90)',
    'abandon_days' => 'Days until a device counts as abandoned',
    'repair_warranty_days' => 'Repair warranty (days)',
    'warranty_reason' => 'Warranty parts reason code (stock issue)',
    'trip_code' => 'Pickup/drop fee service product code',
    'contract_code' => 'Service contract service product code',
    'sms_visit_reminder' => 'SMS three days before maintenance',
    'sms_stages' => 'SMS the customer on entering these stages (comma-separated, e.g. in_repair,qc)',
    'quote_signature' => 'Customer signs on screen to approve a quote (in store or by link)',
    'booking_enabled' => 'Customers can ask for a repair online (public page)',
];
