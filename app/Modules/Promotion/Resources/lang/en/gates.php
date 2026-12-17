<?php

declare(strict_types=1);

// ⭐ ক্রেতা-দরজা — জন্মদিন, রেফারেল, স্ট্যাম্প ([[CustomerGates]])
return [
    'title' => 'Customer conditions',
    'hint' => 'Set one to make this a birthday, referral or stamp-card offer. The offer then opens only for that customer and moment.',
    'off' => 'not set',
    'save' => 'Set',
    'clear' => 'Remove',
    'saved' => 'Condition set.',
    'cleared' => 'Condition removed.',
    'stamps_min' => 'A stamp card needs at least 2 purchases.',
    'is' => [
        'birthday' => 'on the birthday and the :n days after',
        'referral' => 'first bill of a referred customer; the referrer gets ৳:n store credit',
        'stamps' => 'every :nth purchase is rewarded',
    ],
    'value' => [
        'birthday' => 'Days after the birthday (0 = the day only)',
        'referral' => 'Store credit for the referrer (৳, 0 = none)',
        'stamps' => 'Reward on every Nth purchase',
    ],
];
