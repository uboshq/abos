<?php

declare(strict_types=1);

/* CRM — personal data requests ([[PersonalData]]) */
return [
    'title' => 'Personal data requests',
    'note' => 'A file of what CRM keeps when a customer asks; erasing after a signature when they ask to be forgotten',
    'paper_title' => 'Personal data erase request',
    'approval_action' => 'Erase a customer\'s data',
    'no' => 'No.',
    'customer' => 'Customer',
    'kind' => 'Request',
    'kinds' => ['export' => 'Show what you keep', 'erase' => 'Erase it'],
    'asked_via' => 'Asked by',
    'vias' => ['in_person' => 'In person', 'phone' => 'Phone', 'email' => 'Email', 'letter' => 'Letter', 'portal' => 'Portal'],
    'note_label' => 'Note',
    'status_label' => 'Status',
    'status' => ['open' => 'Open', 'waiting' => 'Waiting for signature', 'done' => 'Done', 'refused' => 'Refused', 'cancelled' => 'Cancelled'],
    'when' => 'When',
    'open' => 'Open the request',
    'none' => 'No requests',
    'opened' => 'Request opened',
    'not_yours' => 'This customer is not in the branch you view',
    'signature' => 'Signature',
    'what_goes' => 'What is erased',
    'erase_scope' => 'Only CRM\'s records are erased: complaints and their messages, conversations, survey comments, campaign addresses, activity notes. The customer record and bills must be kept by law and stay; the "no" in the consent book stays too, so no message goes again. This cannot be undone.',
    'result' => 'Result',
    'parts' => ['consents' => 'Consents', 'complaints' => 'Complaints', 'complaint_messages' => 'Complaint messages', 'conversations' => 'Conversations',
        'conversation_messages' => 'Conversation messages', 'surveys' => 'Surveys', 'campaign_messages' => 'Campaign messages', 'activities' => 'Activities'],
    'download' => 'Download the file (JSON)',
    'erase' => 'Send for signature to erase',
    'cancel' => 'Cancel the request',
    'cancelled' => 'Cancelled',
    'erased_now' => 'No signing flow — erased',
    'sent_for_signature' => 'Erase request sent for signature',
    'not_open' => 'This request is no longer open',
    'only_asker_withdraws' => 'Only the person who submitted can withdraw the signature request',
];
