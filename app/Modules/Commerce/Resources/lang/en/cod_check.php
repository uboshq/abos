<?php

// Gap 61 - a phone code for big cash-on-delivery orders, and returned parcels per phone for staff.
return [
    'field' => 'Phone code for cash on delivery from',
    'hint' => 'A buyer who is not signed in must enter a code sent to the phone when cash on delivery (with delivery) reaches this amount. 0 = off.',
    'code' => 'Phone code',
    'code_hint' => 'Needed for cash on delivery of :over or more. Place the order once and we text you the code.',
    'needed' => 'Cash on delivery of :over or more needs a code. We have texted it to your phone; enter it and place the order again.',
    'needed_all' => 'This shop needs a phone code for every order. We have texted it to your phone; enter it and place the order again.',
    'code_hint_all' => 'This shop needs a phone code for every order. Place the order once and we text you the code.',
    'sms' => ':shop: your order code is :code. It works for :minutes minutes.',
    'returned' => 'Parcels returned before on this phone: :n',
];
