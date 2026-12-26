<?php

declare(strict_types=1);

/*
 * What this module's approvable actions are called in the flow builder.
 *
 * Only the module knows the name — ApprovalFlowService::labels() turns
 * "accounts · expense" into human words from here.
 */

return [
    'cash_count' => 'Accepting a cash-count difference',
    'transfer' => 'Money transfer',
    'year_end' => 'Year-end closing',
    'expense' => 'Expense voucher',
    'counter_deposit' => 'Counter deposit',
    'counter_payment' => 'Counter payment',
    'receipt' => 'Receipt voucher',
    'payment' => 'Payment voucher',
    'journal' => 'Journal voucher',
    'contra' => 'Contra voucher',
    // ⭐ গ১ — ৪ অক্টোবর ২০২৬
    'note' => 'Credit or debit note',
    'cheque_clear' => 'Cheque cleared',
    'cheque_bounce' => 'Cheque bounced',
    'inter_company' => 'Inter-company transfer',
    'till_opening' => 'Opening balance of a new cash till',
    'fixed_asset_register' => 'Fixed asset registered (with funding)',
    'fixed_asset_dispose' => 'Fixed asset sold or written off',
    'fixed_asset_opening' => 'Fixed asset brought in from before UBOS',
    'till_handover' => 'Handover of a cash box',
    'loan_draw' => 'Loan drawdown',
    'loan_instalment' => 'Loan instalment payment',
    'loan_repay' => 'Loan repayment',
    'loan_interest' => 'Loan interest charge',

    // ⭐ Fixed assets phase 3
    'fixed_asset_addition' => 'Fixed asset addition',
    'fixed_asset_repair' => 'Fixed asset repair',
    'fixed_asset_revalue' => 'Fixed asset revaluation',
    'fixed_asset_impair' => 'Fixed asset impairment',
    'sales_voucher' => 'Sales voucher (no stock)',
    'purchase_voucher' => 'Purchase voucher (no stock)',
    'damage_pass' => 'Damage pass list',
];
