<?php

declare(strict_types=1);

// ⭐ Exchange — the customer's old phone pays part of the new bill (owner, 11 Dec 2026; [[TradeInService]])
return [
    'needs_customer' => 'An exchange needs a named customer — not the walk-in customer. Open the customer first.',
    'needs_nid' => 'An exchange needs the customer\'s NID number.',
    'needs_declaration' => 'The customer has not signed the declaration that the phone is theirs, not stolen or pledged.',
    'needs_wipe' => 'The phone\'s data has not been wiped — wipe it, then take it.',
    'needs_neir' => 'The number has not been checked on NEIR — check it and tick.',
    'needs_price' => 'Enter the exchange price — more than zero.',
    'needs_model' => 'Choose the phone\'s model — a new product that keeps numbers.',
    'needs_grade' => 'Choose the phone\'s grade.',
    'needs_imei' => 'Enter the phone\'s IMEI or serial.',
    'over_bill' => 'The exchange price ৳:price is more than the bill ৳:total — take the rest as a used-goods buy (BB), not an exchange.',
    'came_back' => 'Sold by us (bill :bill), taken back in exchange :no',
    'narration' => 'Old phone taken in exchange :no · bill :bill',
    'audit' => ':no · IMEI :imei · ৳:price · bill :bill',
    'needs_approver' => 'The buy price is above the limit (৳:limit) — choose a manager and enter their PIN.',
    // Price guide (NEXUS rule, 12 December 2026)
    'needs_approver_over_guide' => 'The price is above this model and grade\'s guide (৳:guide) — choose a manager and enter their PIN.',
    'needs_approver_no_guide' => 'This model and grade has no price guide — choose a manager and enter their PIN.',
    'approver_is_you' => 'You cannot approve your own buy — choose someone else.',
    'paid_narration' => 'Paid for an old phone :no',
    'buy_audit' => ':no · IMEI :imei · ৳:price · paid by voucher :voucher',
    'bought' => 'Old phone bought :no — pay ৳:amount from the drawer. The phone waits for QC.',
    'bought_by' => 'Old phone bought :no — ৳:amount to the seller, by :way. The phone waits for QC.',
    'needs_checks' => 'Condition check incomplete — answer ":check" (all twelve are needed).',
    'needs_nid_photo' => 'A photo of the seller\'s NID is needed — both sides in one photo.',
    'needs_asked' => 'What the seller asked — an amount only.',
    'needs_pay_way' => 'How the seller is paid — drawer, MFS, bank or kept as credit.',
    'needs_pay_method' => 'Choose which MFS or bank pays.',
    'needs_pay_ref' => 'Give the MFS or bank transaction number — needed to match later.',
    'pay_way' => ['cash' => 'Drawer', 'mfs' => 'MFS', 'bank' => 'Bank transfer', 'credit' => 'Kept as credit'],
    'check' => [
        'power' => 'Powers on, screen lights',
        'screen' => 'Screen — cracks/marks/dead pixels',
        'body' => 'Body and frame',
        'battery' => 'Battery health',
        'camera' => 'Cameras front and back',
        'biometric' => 'Face ID / fingerprint',
        'ports' => 'Charging port, speaker, mic',
        'network' => 'Wi-Fi, SIM, network',
        'water' => 'Signs of water',
        'opened' => 'Opened before / parts changed',
        'box' => 'Box',
        'charger' => 'Charger / cable',
    ],
    'answer' => [
        'ok' => 'OK', 'no' => 'No', 'marks' => 'Marks', 'broken' => 'Broken', 'dent' => 'Dent', 'fault' => 'Fault',
        'none' => 'None', 'signs' => 'Signs', 'yes' => 'Yes', 'full' => 'Full', 'cable' => 'Cable only',
    ],
];
