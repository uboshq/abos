<?php

declare(strict_types=1);

/*
 * ⭐ Card machine (ECR) — owner, 12 Dec 2026 ([[CardChargeService]]).
 */
return [
    'unknown_terminal' => 'This card machine was not found.',
    'terminal_off' => 'This card machine or its bank account is switched off.',
    'not_bank' => 'A card machine can only be tied to a bank account.',
    'bad_amount' => 'The amount is not valid — above zero, at most two decimals.',
    'bad_bill_no' => 'A bill number is needed (at most 40 characters).',
    'busy' => 'The machine is still running bill :bill — finish or cancel it first.',
    'not_waiting' => 'This card transaction is no longer waiting.',
    'by_hand_too_soon' => 'This machine is connected — the code can be typed by hand only after it has been silent for :seconds seconds.',
    'bad_code' => 'The approval code is 6 letters or digits, as on the machine slip.',
    'bad_last4' => 'Enter the last 4 digits of the card.',
    'by_hand_needs_manager' => 'The machine is connected but silent — a manager\'s PIN is needed to type the slip code by hand.',
    'approver_is_you' => 'You cannot approve a code you typed yourself — another person (a manager) is needed.',
    'unknown_driver' => 'This machine\'s connection type is not known.',
    'charge_required' => 'A card machine is tied to :method — card money goes on the bill only after the machine approves it.',
    'charge_unknown' => 'This card machine transaction was not found.',
    'charge_not_approved' => 'The card machine has not approved this transaction yet.',
    'charge_used' => 'Approval code :code has already been used on another bill.',
    'charge_other_method' => 'This card transaction belongs to another account\'s machine.',
    'charge_other_amount' => 'The machine approved ৳:charge, but this part is ৳:part — they must be equal.',
    'name_needed' => 'Give the machine a name (at most 60 characters).',
    'name_taken' => 'A machine with this name already exists.',
    'method_locked' => 'This machine already has card payments, so its bank card cannot change. Add a new machine.',
    'ref_long' => 'The terminal ID can have at most 40 characters.',
    'charge_running' => 'A card payment is still running on this machine. Turn it off once it is finished or cancelled.',
];
