<?php

declare(strict_types=1);

// Digital Commerce D5a (21 Dec 2026) — online returns (RMA)
return [
    'title' => 'Returns',
    'list_title' => 'Online returns',
    'ask_title' => 'Want to send something back?',
    'ask' => 'Ask for a return',
    'up_to' => 'up to :qty',
    'reason' => 'Reason',
    'goods' => 'Goods',
    'status_label' => 'Status',
    'next' => 'Next',
    'answer' => 'Answer (needed to reject)',
    'approve' => 'Approve',
    'reject' => 'Reject',
    'receive' => 'Goods arrived — draft sales return',
    'bill' => 'Against bill',
    'reason_code' => 'Return reason (for the books)',
    'no_bill' => 'This order has no posted bill yet — bill it first.',
    'none' => 'No return requests.',
    'status' => [
        'requested' => 'Requested',
        'approved' => 'Approved — waiting for the goods',
        'received' => 'Goods received',
        'rejected' => 'Rejected',
    ],
    'by' => [
        'buyer' => 'buyer',
        'staff' => 'staff',
    ],
    'decided' => [
        'approve' => 'Request approved.',
        'reject' => 'Request rejected.',
    ],
    'asked' => 'Return request :no raised.',
    'buyer_asked' => 'We have your return request — the shop will reply soon.',
    'received' => 'Draft sales return :no created — confirm it on the sales return screen, then refund.',
    'narration' => 'Online order :no — return :rma',
    'refund' => 'Give the money back',
    'refunded' => 'Refund of :amount sent through online refunds (waits for signing if that is on).',
    'money_back_done' => 'Money given back',
    'write_number' => 'Enter the number on the order page',
    // ⭐ E3 ফাঁক — পুরো কিট ফেরত
    'whole_kit' => 'Whole kit: :name (up to :max)',
    'kit_note' => 'kit returned: :kits',
    'refuse' => [
        'kit' => 'That kit is not on this order, or more kits than were bought.',
        'not_returnable' => 'A return cannot be asked for on this order now — not delivered yet, or past the day limit.',
        'too_many' => 'You cannot return more than was ordered.',
        'no_lines' => 'Enter which goods and how many.',
        'wrong_step' => 'This request is not at that step.',
        'busy' => 'This refund is going through right now — try again shortly.',
        'already_refunded' => 'This return has already been refunded.',
        'not_in_books' => 'Confirm the sales return first — no money back until the goods are back in the books.',
        'no_online_payment' => 'This order has no online payment that large — refund cash takings through an accounts payment.',
        'not_its_bill' => 'That bill is not this order\'s, or is not posted.',
    ],
];
