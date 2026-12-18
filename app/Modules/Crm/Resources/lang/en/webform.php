<?php

declare(strict_types=1);

/* CRM C5 — website lead forms ([[WebFormController]]) */
return [
    'forms' => 'Web forms',
    'forms_note' => 'Leads straight from a website form — into one branch, owned by one person',
    'new' => 'New form',
    'none' => 'No forms',
    'name' => 'Name',
    'branch' => 'Branch',
    'owner' => 'Lead owner',
    'owner_not_allowed' => 'This person cannot see leads — pick someone else',
    'consent_text' => 'Consent text',
    'consent_hint' => 'Shown beside the form\'s tick box; campaigns go only when ticked',
    'thank_you' => 'Thank-you text after sending',
    'per_hour_limit' => 'Sends per hour from one address',
    'active' => 'Active',
    'closed' => 'Closed',
    'entries' => 'Entries',
    'no_entries' => 'No entries yet',
    'at' => 'When',
    'contact' => 'Who',
    'status_label' => 'Result',
    'status' => ['lead' => 'Became a lead', 'duplicate' => 'Matched an earlier lead', 'spam' => 'Spam', 'limited' => 'Too many — held back', 'invalid' => 'Fields not valid'],
    'lead' => 'Lead',
    'embed' => 'Put it on the website',
    'embed_hint' => 'POST to this address — fields: name, phone, email, company, message, consent; leave the website field empty (a trap)',
    'close' => 'Close the form',
    'closed_now' => 'Form closed',
];
