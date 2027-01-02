<?php

declare(strict_types=1);

/* Deferred tax (IAS 12) — [[DeferredTaxService]], 2 Jan 2027. */
return [
    'title' => 'Deferred tax (IAS 12)',
    'subtitle' => 'The gap between the books and the tax figures at the end of an income year, times the tax rate. Only the change is booked.',
    'as_of' => 'Any day in the income year',
    'year_end' => 'Income year ending :date, tax rate :rate%',
    'losses' => 'Unused tax losses (from the return)',
    'off' => 'No tax rate is set. Write "Income tax rate for deferred tax" in the Accounts settings; until then nothing can be booked.',
    'without_rate' => ':count assets are not counted: their category has no tax depreciation rate.',
    'not_taken' => 'A deferred tax asset of :amount is not booked: the setting for it is off. It may be booked only if future taxable profit is probable.',
    'first_depreciation' => 'First run the depreciation up to this date, or the book value will be too high.',
    'item' => 'Item',
    'book' => 'In the books',
    'tax_base' => 'For tax',
    'difference' => 'Difference',
    'tax' => 'Deferred tax',
    'net' => 'Net',
    'row' => [
        'assets' => 'Fixed assets',
        'lease_asset' => 'Leases — right-of-use asset',
        'lease_liability' => 'Leases — liability',
        'loss_allowance' => 'Loss allowance on receivables',
        'gratuity' => 'Gratuity payable',
        'losses' => 'Unused tax losses',
    ],
    'booking' => 'What will be booked',
    'account' => 'Account',
    'target' => 'Should be',
    'held' => 'In the books now',
    'change' => 'Change',
    'sign_note' => 'Plus is debit, minus is credit.',
    'nothing' => 'The books already show this; nothing to book.',
    'draft' => 'Write the draft journal',
    'drafted' => 'The deferred tax journal is written as a draft. It is posted the usual way for vouchers.',
    'narration' => 'Deferred tax at :date, rate :rate% (IAS 12)',
    'refuse' => [
        'no_rate' => 'No tax rate is set for deferred tax. Write it in the Accounts settings first.',
        'nothing' => 'The books already show the right deferred tax. Nothing to book.',
        'waiting' => 'Journal :no on the deferred tax accounts is not posted yet. Post or cancel it first.',
        'year_running' => 'This income year ends on :date and is not over. Choose a year that has ended.',
        'whole_company' => 'Deferred tax is for the whole company; someone who sees only some branches cannot calculate it.',
    ],
];
