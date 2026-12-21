<?php

declare(strict_types=1);

return [
    'trial_balance' => 'The trial balance balances',
    'trial_balance_q' => 'Whether total debits equal total credits across the whole ledger.',
    'trial_balance_broken' => 'If it does not, the trial balance, the balance sheet and the P&L are all wrong, and none of them says so.',

    'each_document' => 'Every document balances on its own',
    'each_document_q' => 'Whether each posting has equal debits and credits.',
    'each_document_broken' => 'Two broken postings can cover for each other — the grand total balances perfectly while both documents are wrong.',

    'orphan_entries' => 'Every entry has an account',
    'orphan_entries_q' => 'Whether any ledger row points at an account that no longer exists.',
    'orphan_entries_broken' => 'Money on an account-less row is counted in no balance, yet sits in the trial balance total — it is invisible.',
    'chart_meaning' => 'Every standard code holds its own account',
    'chart_meaning_q' => 'Whether an account of another kind (a bank, another type) sits on a code of the standard chart.',
    'chart_meaning_broken' => 'Papers that find their account by code stop here instead of posting; move the stranger to a new code, then install the chart.',
    'chart_meaning_detail' => ':name (:type:money) sits on the code of :standard',

    'the_whole_ledger' => 'The whole ledger',
    'dr_cr_detail' => 'Debit :debit · credit :credit · difference :diff',
    'orphan_detail' => 'Account #:account is missing',
    'paper_gone' => 'Every entry still has its paper',
    'paper_gone_q' => 'Are there ledger entries whose paper was deleted while the entries were never reversed?',
    'paper_gone_broken' => 'The money is still in the books but its paper can no longer be opened — restore the paper or reverse the entries.',
    'paper_gone_detail' => ':type #:id — the paper is gone',
    'party_control' => 'Party balances add up to their control account',
    'party_control_q' => 'On every account that holds parties (receivable, payable, advances…), does the account balance equal the sum of its parties\' balances?',
    'party_control_broken' => 'The account has lines with no party (or a party of another kind), so the balance sheet and the party ledger disagree. Nothing was changed; find the lines and move them to the right party with a journal.',
    'party_control_detail' => 'Account balance :control, parties add up to :parties, difference :diff',
    'and_more_what' => 'More',
    'and_more' => 'The first hundred are shown; :more more (:total in all).',

    // ⭐ Fixed assets phase 5
    'asset_register' => 'Asset register vs ledger',
    'asset_register_q' => 'Do the register\'s cost and accumulated depreciation equal the asset accounts\' balances?',
    'asset_register_broken' => 'The asset pages say one figure and the ledger another — look for a hand journal, an asset registered as "already in the books", or a row changed by hand.',
    'asset_register_detail' => 'Register :register, ledger :ledger, difference :diff',
    'stock_value' => 'Stock value vs ledger',
    'stock_value_q' => 'Is the cost of the goods in stock equal to the inventory account (1120) balance?',
    'stock_value_broken' => 'The stock pages say one figure and the ledger another — look for a hand journal on the inventory account, or goods that came back to the shelf without their cost.',
    'stock_value_detail' => 'Stock at cost :stock, ledger :ledger, difference :diff',
];
