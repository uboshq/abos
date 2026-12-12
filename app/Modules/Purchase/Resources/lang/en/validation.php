<?php

declare(strict_types=1);

return [
    'group_takes_no_money' => '":name" is a head, not an account — money leaving it shows up in no balance. Pick one of the accounts under it.',
    'no_lines' => 'At least one line is needed — a document with no lines does nothing.',
    'no_account_for' => 'Account :code is missing from the chart, or is not postable — install the chart first.',
    'only_draft_confirms' => ':no is not a draft, so it cannot be confirmed again.',
    'only_draft_edits' => ':no is not a draft — cancel it and make a new one to change a posted document.',
    'already_cancelled' => ':no was already cancelled.',
    'cancel_paid_bill' => ':no carries :paid in payments. Cancel the payments first, then the bill.',
    'cancel_returned_bill' => ':no carries :returned in returns. Cancel the returns first, then the bill.',
    'edit_bill_with_returns' => 'Lines of :no carry returns or fixed assets. Cancel those first, then edit the bill.',
    'order_rate_missing' => 'A line of :no has no price (0). Put the prices in first, then confirm the order.',
    'edit_below_settled' => ':no already has :settled paid and returned, so the new total :total cannot be lower. Cancel a payment or return first.',
    'proposal_empty' => 'Pick at least one bill and give its amount.',
    'proposal_bill_not_open' => ':no is not an open posted bill and cannot be proposed.',
    'proposal_over_due' => ':no has :due left; no more than that can be proposed.',
    'three_hands_proposer_pays' => 'Whoever proposed :no cannot pay it; someone else must confirm.',
    'three_hands_signer_pays' => 'Whoever approved :no cannot pay it; someone else must confirm.',
    'three_hands_proposer_signed' => 'The proposer of :no approved it; another approval is needed.',
    'unknown_product' => 'That product is not in this company\'s list.',

    'gift_needs_a_lot' => '":product" is lot-tracked, and a gift row has no lot number field. Taking it in without one would make both expiry and recall wrong, so a lot-tracked product cannot be taken as a gift.',
    'unknown_order' => 'That purchase order is not in this company\'s list.',
    'unknown_warehouse' => 'That warehouse is not in this company\'s list.',
    'unknown_receipt_line' => 'That receipt line is not in this company\'s list.',
    'no_financial_year' => ':date does not fall in any open financial year.',
    'vat_is_off' => 'VAT is off for this company - a line cannot carry VAT. To turn it on: Control panel, VAT on / off.',
    'return_tax_over_bill' => 'The VAT on a return cannot exceed this share of the VAT on the bill: :max.',
    'discount_over_line' => 'A discount cannot exceed the line amount.',
    'bill_discount_over_total' => 'The bill discount cannot exceed the goods total (:total).',
    'not_a_number' => 'Please enter a number.',
    'negative_amount' => 'An amount cannot be negative.',
    'quantity_must_be_positive' => 'Quantity must be greater than zero (:field).',
    'quantity_must_not_be_negative' => 'Quantity cannot be negative (:field).',
    'zero_value_receipt' => 'A receipt worth nothing does not reach the books — enter a rate.',
    'zero_value_bill' => 'A bill worth nothing does not reach the books.',
    'line_not_in_order' => 'That line does not belong to this order.',
    'line_product_mismatch' => 'The line product does not match.',
    'over_receipt' => 'The order was for :ordered but :total would be received in total. Raise the allowance in the Control Panel to take more.',
    'order_required' => 'Receiving without an order is switched off — change it in the Control Panel.',
    'order_not_open' => ':no is not confirmed, so goods cannot be received against it.',
    'receipt_already_billed' => ':no has already been billed — cancel the bill first, then the receipt.',
    'receipt_not_confirmed' => ':no is not confirmed yet, so it cannot be billed.',
    'receipt_other_supplier' => 'That receipt belongs to another supplier.',
    'over_billed' => ':no received :received — no more than that can be billed.',
    'price_mismatch' => ':no differs from the receipt by :difference. Reconcile it, or switch this check off in the Control Panel.',
    'order_price_mismatch' => 'The order rate of :product is :ordered but the bill says :billed. Match them, or switch this block off in the Control Panel.',
    'duplicate_bill_no' => 'Bill :no already exists for this supplier — the same bill would be paid twice.',
    // Payment
    'payment_must_be_positive' => 'A payment must be more than zero.',
    'unknown_bill' => 'That bill is not in this company list.',
    'bill_other_supplier' => 'That bill belongs to another supplier.',
    'bill_not_confirmed' => ':no is not posted yet.',
    'over_allocated' => ':no has :due owing — no more than that can be put against it.',
    'allocation_over_amount' => ':allocated has been allocated but the payment is :amount.',
    'unknown_account' => 'That account is not in this company chart.',
    'not_a_money_account' => ':name is not a cash or bank account — money does not leave from there.',
    'not_enough_money_in' => ':account holds :held — :amount cannot be paid from it. Cash on hand never goes below zero.',
    'charge_needs_bank_or_mfs' => 'A charge applies only to a bank or MFS account — leave it at zero when paying from cash.',

    // Return
    'zero_value_return' => 'A return worth nothing does not go in the books.',
    'unknown_bill_line' => 'That bill line is not in this company list.',
    'over_returned' => 'Only :room more can go back against :no.',
    'not_enough_to_return' => ':available of :product is in the warehouse — no more than that can go back.',
    'return_lot_short' => 'Lot :lot of :product holds :available in this warehouse; the bill brought the goods in that lot, so the return goes from that lot and no more.',

    'missing_account' => 'Account :code is missing from the chart — the chart has not been installed.',
    /*
     * Our own number, already on another bill.
     *
     * Checked inside the transaction, because outside it two counters
     * could both pass and both save. The database unique index is still
     * the last guard — this message only turns a 500 into a sentence.
     */
    /*
     * More billed against an order than was ever ordered.
     *
     * Partial billing is allowed and normal — sixty cartons today, the
     * other forty next week. What is refused is the sum going past the
     * order: the supplier would be paid for goods nobody asked for, and
     * the order would read as over-delivered for ever.
     *
     * The numbers are in the sentence because "too much" is not an
     * answer anyone can act on.
     */
    'over_billed_order' => 'Order :no is for :ordered, and :billed is already billed. This line takes it past the order.',

    'bill_no_taken' => 'Bill number :no is already used. Pick another, or leave the box empty and let the series decide.',

    'bill_needs_warehouse' => 'This bill brings goods in without a receipt, but no warehouse is named and there is no default one. Pick a warehouse.',
    'unknown_order_line' => 'That order line was not found.',
    'order_other_supplier' => 'The order belongs to another supplier — one bill cannot mix suppliers.',
    'order_not_confirmed' => 'Order :no is not confirmed yet, so nothing can be billed against it.',

    /*
     * A cheque without a number cannot be matched to the bank statement,
     * and three cheques to the same supplier become indistinguishable.
     */
    'cheque_needs_number' => 'A cheque needs its number. Write the number printed on the cheque.',
    'slip_used_twice' => 'A payment to this supplier already carries slip :no. Check that one first — entering it twice would show the money leaving twice.',
    'requisition_not_draft' => 'This requisition has already been decided.',
    'requisition_own' => ':no is your own requisition; someone else approves it.',
    'requisition_needs_lines' => 'A requisition needs at least one line.',
    'requisition_qty_positive' => 'A quantity must be more than zero.',
    'requisition_duplicate_product' => ':product is on the requisition twice. Put the whole quantity on one line.',
    'requisition_not_approved' => 'Only an approved requisition can become an order.',
    'requisition_already_ordered' => 'This requisition already became order :no.',
    'requisition_already_cancelled' => 'This requisition is already cancelled.',
    'rfq_already_sent' => 'This request has already gone out.',
    'rfq_needs_lines' => 'A request needs at least one product.',
    'rfq_needs_suppliers' => 'Ask at least one supplier.',
    'rfq_qty_positive' => 'A quantity must be more than zero.',
    'rfq_duplicate_product' => 'The same product is on the request twice. The supplier would not know which line to price.',
    'quotation_already_given' => 'This supplier has already answered this request. Cancel the old quotation first.',
    'quotation_not_invited' => 'This supplier was not invited to this request, so their quote does not go here.',
    'quotation_product_not_asked' => 'A price for a product the request did not ask for does not go here.',
    'quotation_discount_beyond_line' => 'A discount cannot be negative or more than the line.',
    'asset_line_no_warehouse' => 'Which warehouse the goods of this bill line went into is not known. Set the warehouse on the bill or the receipt, then make the asset.',
    'quotation_needs_lines' => 'A quotation needs at least one priced line.',
    'quotation_rate_negative' => 'A rate cannot be less than zero.',
    'contract_ends_before_it_starts' => 'The contract cannot end before it begins.',
    'contract_not_draft' => 'This contract is not a draft any more.',
    'contract_needs_lines' => 'A contract needs at least one agreed rate.',
    'contract_rate_negative' => 'An agreed rate cannot be less than zero.',
    'contract_duplicate_product' => 'The same product is in the contract twice. Then there would be two answers to "what is the contract rate".',
    'requisition_over_budget' => 'This cost centre has :budget for the month and :already is already approved. Adding the :asking on this paper goes past the limit - either the budget rises or the request comes down.',

    'withheld_over_total' => 'Tax withheld at source (:withheld) cannot exceed the bill total (:total).',
    'withheld_twice' => 'Tax was already withheld on bill :no — it cannot be withheld again on the payment.',
    'withheld_takes_all' => 'The tax and VAT withheld on :no equal or exceed the whole amount — nothing is left to pay by cheque. Check the amount or the rates.',

    'serial_kind_bad' => 'Unknown number kind — choose IMEI or serial.',
    'serial_whole_qty' => ':product keeps a number for every piece — enter a whole quantity.',
    'serial_count' => ':product: :want piece numbers are needed, :got given.',
    'serial_numbers_missing' => ':product keeps a number for every piece — this paper cannot be finished without them.',
    'serial_left_cannot_cancel' => 'Piece :no is no longer in stock since this paper brought it in (sold, returned or in QC) — the paper cannot be cancelled.',
    'serial_not_in_this_warehouse' => 'Piece :no is not in this return\'s warehouse.',
    'serial_not_returnable' => 'Piece :no is not in stock — it cannot go back to the supplier.',
];
