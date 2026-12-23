<?php

declare(strict_types=1);

// Counter and shift — POS plan step 2 (4 Dec 2026, abos-82)
return [
    'pin_user_gone' => ':name is no longer active in this company — their PIN cannot approve or witness.',
    'pin_not_set' => ':name has no counter PIN yet — set one first on the profile settings page (/profile), box «Counter PIN».',
    'pin_locked' => 'Wrong PIN five times — try again in :minutes minutes.',
    'pin_wrong' => 'The PIN does not match — :left tries left, then a 15-minute lock.',
    'pin_shape' => 'A PIN has 4 to 6 digits, digits only; not all one digit (1111) or a run (1234).',
    'giver_is_you' => 'You cannot hand the money to yourself — the PIN of the person handing over the drawer is needed.',
    'giver_not_allowed' => ':name does not hold this drawer and is not a supervisor — they cannot hand the money over.',
    'handover_waits' => 'The drawer handover (:no) is waiting for its signature — the shift opens once it is signed.',
    'notes_empty' => 'Count by notes — write the count of at least one note.',
    'not_your_shift' => 'This shift is not yours — only the person who opened it can close it or take money out.',
    'shift_z_done' => 'This shift has its Z (:time) — nothing more can be written on it.',
    'x_only_open' => 'X is for an open shift only — see the Z for a closed one.',
    'witness_is_you' => 'You cannot be your own witness — another person\'s PIN is needed.',
    'movement_over_drawer' => 'The drawer should hold ৳:expected now — no more than that can be taken out.',
    'movement_amount' => 'The amount must be above zero, with at most two decimals.',
    'movement_to_cash' => 'Money taken out goes to a cash account (safe or main cash), not this drawer.',
    'movement_to_bank' => 'A bank deposit goes to a bank account.',
    'movement_slip' => 'Write the bank deposit slip number.',
    'movement_pickup_open' => 'A pickup is for an open shift only — deposit a closed shift\'s money in the bank.',
    'count_opening' => 'Shift opening count — :till, :name',
    'count_closing' => 'Shift closing count (Z) — :till, :name',
    'movement_pickup' => 'Cash pickup — :till → :to (witness :witness)',
    'movement_bank_deposit' => 'Bank deposit — :till → :to, slip :slip (witness :witness)',
    'difference_over_limit' => 'The count differs from the book by ৳:difference — above the ৳:limit limit. With that much difference only a supervisor may hand over the money, with their PIN.',
];
