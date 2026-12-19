<?php

return [
    'guests' => 'Salon guests from the old book',
    'packages' => 'Package balances from the old book',
    'packages_all_or_nothing' => 'The package file is a book of balances: either every package comes in, or none does.',
    'col' => [
        'name' => 'Name', 'phone' => 'Phone', 'email' => 'Email', 'birth_date' => 'Birthday', 'branch_code' => 'Branch code',
        'preferences' => 'Likes and notes', 'allergies' => 'Allergies', 'sms_ok' => 'SMS allowed (yes/no)',
        'ref' => 'Old package number', 'plan' => 'Package plan', 'sessions_left' => 'Sessions left', 'value_left_ex_vat' => 'Money left, without VAT',
        'expires_on' => 'Expires on',
    ],
    'err' => [
        'name_long' => 'Name: at most 191 letters.',
        'phone' => 'Phone: not a phone number.',
        'phone_known' => 'This phone already belongs to guest :code — one person, one profile.',
        'email' => 'Email: not an email address.',
        'date' => ':column: a date like 2026-12-01 or 01/12/2026, not in the future.',
        'branch' => 'Branch code: unknown, or not the branch you have open.',
        'long' => ':column: at most :max letters.',
        'sensitive' => 'Allergies are private: you need the key to see private health notes.',
        'preferences_key' => 'Likes and notes: you need the key to change appointments.',
        'yes_no' => ':column: yes or no.',
        'ref_known' => 'Package :ref is already here.',
        'no_guest' => 'No guest with this phone — bring the guests in first.',
        'plan' => 'Package plan: no plan with this name.',
        'sessions' => 'Sessions left: a number for a one-service plan, or CODE:number;CODE:number within the plan, at least one.',
        'money' => ':column: a plain amount, like 3000 or 3000.50.',
        'expiry' => 'Expires on: a date like 2027-06-30 or 30/06/2027, not in the past.',
        'changed' => 'The row changed between the check and the import — check the file again.',
    ],
];
