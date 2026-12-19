<?php

declare(strict_types=1);

// Gap 46: the buyer fixes the delivery address and phone before the parcel goes out
return [
    'field' => 'Buyers may fix their delivery address and phone before the parcel goes out',
    'button' => 'Change address',
    'hint' => 'The area (:area) stays the same; to change the area, cancel and order again. You can change this up to :max times.',
    'address' => 'Delivery address',
    'phone' => 'Phone for delivery',
    'save' => 'Save address',
    'done' => 'The new address is saved.',
    'phone_login' => 'To change the phone number, sign in to your account.',
    'sms_changed' => ':shop: the delivery details of order :no were changed. If this was not you, call the shop.',
    'refuse' => [
        'off' => 'This shop does not take address changes online. Please call the shop.',
        'not_delivery' => 'This order is a pickup; it has no delivery address.',
        'moving' => 'The order is already on its way, so the address can no longer be changed here. Please call the shop.',
        'too_many' => 'The address has already been changed the most times allowed. Please call the shop.',
    ],
];
