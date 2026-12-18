<?php

declare(strict_types=1);

return [
    'title' => 'Data quality',
    'title_note' => 'How complete the records are, which fields are most often empty, and which records to fill first. Nothing here changes a record by itself.',
    'objects' => ['leads' => 'Open leads', 'customers' => 'Customers', 'contacts' => 'Contacts'],
    'owner' => 'Salesperson',
    'everyone' => 'Everyone',
    'show' => 'Show',
    'totals' => ':n records, :avg% complete on average',
    'by_field' => 'How often each field is filled',
    'worklist' => 'Fill these first',
    'worklist_note' => 'Least complete first, with the empty fields named.',
    'none' => 'No records.',
    'record' => 'Record',
    'score' => 'Complete',
    'missing' => 'Empty',
    'quiet' => ':n open leads untouched for :days days',
    'no_quiet' => 'No open lead has been left untouched.',
    'fields' => [
        'phone' => 'Phone', 'email' => 'Email', 'contact_person' => 'Contact person', 'address' => 'Address', 'location_id' => 'Place',
        'source' => 'Source', 'expected_value' => 'Expected value', 'address_en' => 'Address', 'owner_name' => 'Owner name',
        'customer_type' => 'Customer type', 'party_type_id' => 'Kind', 'job_title' => 'Job title',
    ],
];
