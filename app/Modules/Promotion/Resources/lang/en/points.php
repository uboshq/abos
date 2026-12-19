<?php

declare(strict_types=1);

// ⭐ Points programme — page, ledger notes, SMS (CO/owner, 20 Dec 2026; [[PointsProgram]])
return [
    'title' => 'Points programme',
    'lead' => 'How many points customers earn, how they spend them and when they expire — every rule in one place. Everything starts off.',
    'save' => 'Save',
    'owned_where' => 'this is changed on Promotion → Points programme',
    'only_super' => 'Only a super admin can change these rules — you can view them.',
    'no_categories' => 'No categories.',
    'section' => [
        'earn' => 'Earning',
        'spend' => 'Spending',
        'expiry' => 'Expiry',
        'bonus' => 'Bonuses',
        'campaign' => 'Campaign',
    ],
    'hint' => [
        'earn' => 'A gift card line never earns points. When a bill is returned, the returned share of its points is taken back.',
        'expiry' => 'Expired points close every night. The SMS goes only when days are set.',
        'bonus' => 'The birthday bonus is given once a year, at night. Welcome and referral bonuses only once.',
        'campaign' => 'Between the two dates every bill\'s points are multiplied (on top of the membership tier).',
    ],
    'note' => [
        'join' => 'Welcome bonus — first bill',
        'referral' => 'Referral bonus — new customer\'s first bill',
        'birthday' => 'Birthday bonus',
        'return' => 'Bill returned — returned share of points taken back',
    ],
    'sms' => [
        'expiring' => 'Your :points points expire on :date. Spend them before then.',
    ],
];
