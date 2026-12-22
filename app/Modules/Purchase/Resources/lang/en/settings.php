<?php

declare(strict_types=1);

return [
    'receipt_needs_order' => 'Goods can only be received against an order',
    'field_free_qty' => 'Show the free quantity field',
    'over_receipt_percent' => 'Percent over the ordered quantity that may be received',
    'unloading_rate_per_carton' => 'Unloading rate per carton (Tk) — the expected unloading cost is cartons × this rate',
    'block_price_mismatch' => 'Block a bill whose value does not match the receipt',
    'block_order_price_mismatch' => 'Block a bill whose rate does not match the order',
    'payment_three_hands' => 'Proposer, approver and payer are three different people',
    'requisition_maker_checker' => 'Whoever asks for a requisition does not approve it',

    'screen_direct' => 'Show the Direct Purchase screen',
    'screen_orders' => 'Show the Purchase Orders screen',
    'screen_receipts' => 'Show the Goods Receipt (GRN) screen',
    'paper_bill' => 'Paper for the purchase bill',
    'design_bill' => 'Purchase bill design',
    'design_bill_modern' => 'New (approved 1 Oct 2026)',
    'design_bill_standard' => 'Plain (the old paper)',
    'paper_order' => 'Paper for the purchase order',
    'paper_receipt' => 'Paper for the goods receipt',
    'full_process' => 'Full purchase process (requisitions, RFQs, contracts, orders and every report)',
    'screen_requisitions' => 'Show the purchase requisition screen',
    'screen_contracts' => 'Show the purchase contract screen',
    'vat_enabled' => 'VAT on purchases (off: no VAT box, and the server takes no VAT)',
    'part_shop' => 'Purchase shop part — buying counter and direct purchase',
    'part_restaurant' => 'Purchase restaurant part — bazar list, daily bazar, raw-material receipt, wastage',
    'part_factory' => 'Purchase factory part — raw-material demand, quality check, import costs',
];
