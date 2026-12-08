<?php

declare(strict_types=1);

// ⭐ POS counter opening — owner-approved sample screen 1 (8 Dec 2026).
return [
    'title' => 'Open the counter',
    'closed_pill' => 'Counter not open yet — sales are off',
    'online' => 'Online',

    'step_who' => '1 · Who you are',
    'who_hint' => 'Taken from your sign-in — cannot be changed here',
    'name' => 'Name',
    'right' => 'Right',
    'right_yes' => 'May run a counter',
    'signed_in' => 'Signed in',

    'step_till' => '2 · Which counter',
    'till_hint' => 'Only free counters can be chosen',
    'till_busy' => ':name · since :time',
    'till_last_closed' => 'Last closed by :name · :time',
    'till_never' => 'Never opened yet',
    'till_shut' => 'Inactive',
    'tag_free' => 'Free',
    'tag_busy' => 'Running',
    'tag_shut' => 'Closed',
    'no_tills' => 'This branch has no counter (cash till) — create one under Accounts › Cash tills.',

    'step_count' => '3 · Count the drawer note by note',
    'blind' => 'What the system expects is not shown — it is matched when you submit (blind count). Write only how many of each note.',
    'col_note' => 'Note / coin',
    'col_count' => 'Count',
    'col_amount' => 'Amount',
    'note_count' => 'How many :note notes',
    'coins' => '৳5 · ৳2 · ৳1 (total taka)',
    'coins_label' => 'Total taka in coins',
    'counted' => 'Total counted',

    'step_giver' => '4 · Who handed it over',
    'giver_hint' => 'The person who handed the cash enters their own PIN — the counter opens only with two people',
    'giver' => 'Handed by',
    'giver_pick' => 'Choose',
    'giver_self' => 'From the safe myself (my PIN)',
    'giver_none' => 'Nobody may hand over this counter — give someone the supervisor key (sales.shift.supervise).',
    'alt' => 'Other ways: from the previous cashier (handover) · from the safe yourself (if allowed)',
    'pin' => 'PIN of the person who handed it',
    'float' => 'Opening float',
    'difference_limit' => 'Difference limit',
    'difference_rule' => ':limit — above it, the supervisor\'s PIN',
    'drawer_limit' => 'Cash-in-drawer limit',
    'drawer_rule' => ':limit — then asks for a pickup',
    'rule' => 'Rule',
    'rule_own_drawer' => 'Each cashier has their own drawer',
    'narration' => 'Note (optional)',
    'open' => 'Open the counter · start the shift',
    'foot' => 'Everything is kept in the audit trail',
    'opened' => ':till is open — start selling.',
];
