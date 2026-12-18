<?php

declare(strict_types=1);

// Gap 5 - several buyers of one B2B business, a per-person order limit and approval
return [
    'list_title' => 'Business buyers (B2B)',
    'intro' => 'People of a B2B customer log in with their own phone and order in the business\'s name. An order over their limit waits for an approver; prices and the credit limit follow Sales\' own rules.',
    'none' => 'No people added yet.',
    'col' => ['customer' => 'Business', 'name' => 'Name', 'phone' => 'Phone', 'role' => 'Role', 'limit' => 'Limit per order', 'state' => 'State'],
    'role' => ['buyer' => 'Buyer', 'approver' => 'Approver'],
    'no_limit' => 'No limit',
    'active' => 'Active',
    'stopped_state' => 'Stopped',
    'field' => [
        'customer_code' => 'Customer code (B2B)',
        'limit_hint' => 'Empty = no limit; 0 = every order needs approval. Approvers need no limit.',
    ],
    'new_title' => 'New person',
    'edit_title' => 'Edit :name',
    'edit' => 'Edit',
    'save' => 'Save',
    'stop' => 'Stop',
    'saved' => 'Saved.',
    'stopped' => 'Stopped - they can no longer log in.',
    'the_business' => 'The business',
    'title' => 'Business approvals',
    'you_are' => 'You are :name (:role)',
    'your_limit' => 'your limit per order is :amount',
    'status' => ['waiting' => 'Waiting for approval', 'approved' => 'Approved, ordered', 'refused' => 'Refused'],
    'none_asks' => 'Nothing here.',
    'note' => 'Note (optional)',
    'approve' => 'Approve and order',
    'refuse_btn' => 'Refuse',
    'asked' => 'The order (:total) is over your limit - it was sent to your business\'s approver.',
    'approved' => 'Approved - order :no placed.',
    'refused' => 'Refused; no order was placed.',
    'sms_ask' => ':shop: :name sent an order (:total) for approval. See your account.',
    'sms_yes' => ':shop: your order (:total) was approved.',
    'sms_no' => ':shop: your order (:total) was not approved.',
    'refuse' => [
        'too_many' => 'You already have :max orders waiting for approval.',
        'own' => 'You cannot approve your own order.',
        'decided' => 'This was already decided.',
        'phone' => 'This phone is not valid, or is already used in this branch.',
        'customer' => 'No B2B customer with this code in the header branch.',
        'too_many_people' => 'At most :max people per business.',
    ],
];
