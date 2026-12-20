<?php

declare(strict_types=1);

return [
    'challan_needs_an_order' => 'A challan is written against an order. Goods that leave without one have no paper saying who asked for them.',

    'direct_sale_discount_held' => ':invoice kept as a draft — the bill carries a discount, so it waits for the owner to approve. Once approved, the sale finishes by itself; the goods go out and the invoice can be printed then.',
    'direct_sale_held' => ':invoice kept as a draft — the deposit is waiting for approval. Once approved, confirm the sale from invoice :invoice; the goods go out and the invoice can be printed then.',
    'draft_parked' => 'Draft kept — invoice :invoice, challan :challan. Open it from "Pending" on this screen to confirm.',
    'held_view_only' => 'Awaiting approval — view only. Bring it back to draft to change it.',
    'held_withdrawn' => ':no is back to draft — change it and confirm again.',
    'held_withdrawn_reason' => 'Sale brought back to draft',
    'held_not_withdrawable' => 'This sale is no longer awaiting an approval — nothing to bring back.',
    'held_withdraw_only_requester' => 'Only the person who sent it for approval can bring it back to draft.',
    'delivery_view_only' => 'Sale confirmed — goods not delivered yet. View only; delivery is confirmed on the challan page.',
    'editing_sale_hint' => 'Update reverses the earlier entries and posts the new ones — the invoice and challan keep their numbers.',
    'sale_edited' => ':no updated — earlier entries reversed and posted again, same number.',
    'sale_edited_awaiting' => ':no edited — the new version waits for an approval and is posted under the same number once approved.',
    'draft_discarded' => 'Draft :no cancelled.',
    'bill_voided' => 'The bill is voided — the reason stays in the audit.',
    'held_sale_finished' => ':no confirmed — the goods are out, and the invoice and deposit are on the books.',
    'held_explain' => 'Until approval the challan and invoice stay drafts, no goods have left, and the invoice is not printed.',

    // চালান নিশ্চিত হলে খতিয়ানে যে বর্ণনাটা বসে
    'transport_for_challan' => 'Vehicle hire for challan :no',

    'stock_in' => ':no — goods into the warehouse',
    'awaiting_bill' => ':no — goods received, bill awaited',
    'bill_clears_pending' => ':no — clears the pending liability',
    'input_vat' => ':no — input VAT',
    'price_variance' => ':no — purchase price variance',
    'payable_to_supplier' => ':no — payable to the supplier',
    'order_created' => 'Sales order created.',
    'order_updated' => 'Order updated.',
    'order_confirmed' => 'Order confirmed — the goods are held when the depot confirms the challan.',
    'order_cancelled' => 'Order cancelled and the held stock released.',
    'receipt_created' => 'Receipt created — confirming it puts the goods in the warehouse.',
    'receipt_updated' => 'Receipt updated.',
    'receipt_confirmed' => 'Goods are in the warehouse and the liability is in the books.',
    'receipt_cancelled' => 'Receipt cancelled — stock and books both reversed.',
    'bill_created' => 'Bill created.',
    'bill_updated' => 'Bill updated.',
    'bill_confirmed' => 'Bill posted — the liability is now in the supplier\'s name.',
    'bill_cancelled' => 'Bill cancelled.',
    'no_orders' => 'No sales orders yet.',

    'order_track_note' => 'Where each order stands — how much has gone out, and whether it is billed',
    'order_track_search' => 'Search by order number or customer…',
    'no_orders_to_track' => 'No orders to track.',
    'no_receipts' => 'Nothing received yet.',
    'no_bills' => 'No purchase bills yet.',
    'order_search' => 'Search by number or customer…',
    'receipt_search' => 'Search by number, challan no or supplier…',
    'bill_search' => 'Search by number, bill no or supplier…',
    'order_note' => 'An order holds no stock — its page shows what is there and what is short; goods are held when the depot confirms the challan.',
    'receipt_note' => 'Confirming puts the goods in the warehouse and the liability in the books, together.',
    'bill_note' => 'A bill brings in no new goods — it moves the liability into the supplier\'s name.',
    // Return
    'return_created' => 'The return was created — confirming it brings the goods back in.',
    'return_updated' => 'The return was updated.',
    'return_confirmed' => 'The goods came back and the customer owes less, together.',
    'return_cancelled' => 'The return was cancelled — both the stock and the ledger went back.',
    'return_rejected' => 'Approval refused — the return is cancelled.',
    'return_awaiting' => 'Awaiting approval — on the last one the goods go back to their lot and the customer owes less.',
    'coupon_note' => 'Discount of coupon :code',
    'no_returns' => 'No sales returns yet.',
    'return_search' => 'Search by number or customer…',
    'return_note' => 'Against an invoice the rate comes from the invoice. Tick damaged goods — they come into the warehouse but cannot be sold again.',
    'return_lowers_sales' => ':no — sales return',
    'return_lowers_receivable' => ':no — customer owes less',
    'return_vat' => ':no — output VAT reversed',
    'return_stock_back' => ':no — goods back in the warehouse',
    'return_cost_back' => ':no — cost of goods sold reversed',

    'lines' => 'Lines',
    'cancel_reason' => 'Reason for cancelling',
    'pending_of_order' => ':count line(s) of this order are still to arrive.',
    'receivable' => ':no — receivable from the customer',
    'sale' => ':no — sale',
    'output_vat' => ':no — output VAT',
    'freight_charged' => ':no — freight charged to the customer',
    'free_from_own_stock' => ':no — free goods out of our own stock (promotion cost)',
    'taken_now' => 'Taken now — from the counter',
    'held_for_gate' => ':no — goods held, they leave at the gate pass',
    'cost_of_goods' => ':no — cost of goods sold',
    'stock_out' => ':no — inventory reduced',
    'money_in' => ':no — money received',
    'bank_charge_on' => ':no — bank charge (kept by the bank)',
    'against_receivable' => ':no — against the receivable',
    'challan_created' => 'Challan created — confirming it sends the goods out.',
    'challan_updated' => 'Challan updated.',
    'challan_confirmed' => 'Goods have left, and the order hold is released.',
    'challan_cancelled' => 'Challan cancelled — the goods are back in stock.',
    'invoice_created' => 'Invoice created.',
    'invoice_updated' => 'Invoice updated.',
    'invoice_confirmed' => 'Invoice posted — income, receivable and cost, all three.',
    'invoice_cancelled' => 'Invoice cancelled.',
    'collection_created' => 'Collection recorded.',
    'collection_updated' => 'Collection updated.',
    'collection_confirmed' => 'Money is in the books and the receivable is down.',
    'collection_cancelled' => 'Collection cancelled.',
    'cheque_bounced_via_receipt' => 'Cheque :no bounced — the receipt was reversed and the bill is due again.',
    'no_challans' => 'No challans yet.',
    'no_invoices' => 'No invoices yet.',
    'no_collections' => 'No collections yet.',
    'challan_search' => 'Search by number, vehicle or customer…',
    'invoice_search' => 'Search by number or customer…',
    'claim_search' => 'Search by customer, code, reference or note…',
    'commission_search' => 'Search by number, customer, company or note…',
    'print_queue_search' => 'Search by document number…',
    'collection_search' => 'Search by number, cheque no or customer…',
    'challan_note' => 'Confirming holds the goods — they leave at the gate pass where the company bills at the gate, otherwise now.',
    'invoice_note' => 'The invoice posts income, the receivable and the cost of goods, all at once.',
    'collection_note' => 'Say which invoices the money is against and the chasing list stays right by itself.',
    'unallocated' => 'Unallocated',
    'pos_search' => 'Scan a barcode or type a name…',
    'pos_hint' => 'A scan goes straight into the basket. Enter adds the first product.',
    'pos_empty_cart' => 'Basket is empty — tap a product or scan a barcode.',
    'pos_today' => 'Your sales today',
    'pos_done' => ':no — sale complete. Change :change.',
    'pos_narration' => ':no — cash at the counter',

    // Bills held at the counter
    'pos_parked' => ':no is waiting at the counter. Nothing has been posted.',
    'pos_resumed' => ':no is back on the counter.',
    'pos_park' => 'Hold',
    'pos_parked_bills' => 'Waiting at the counter',
    'pos_parked_none' => 'Nothing is waiting.',
    'pos_parked_line' => ':no · :lines items · :total',
    'direct_note' => 'Goods go out without an order and the bill is raised there and then — challan, invoice and deposit in one press.',
    'direct_done' => ':challan and :invoice created.',
    'direct_extra_kept' => 'The extra :amount stays on the customer account and comes off the next invoice.',
    'direct_narration' => ':no — deposit against a direct sale',
    'not_for_sales' => 'Not for Sales',

    /* ⓘ An opportunity, not a warning — reasons in bn/message.php. */
    'free_ratio' => ':per:1 (the lot came as :paid + :free free)',
    'free_next_at' => 'Take :more more and another free comes with it.',
    'pick_item_to_see_stock' => 'Pick an item to see its stock.',
    'nothing_added' => 'Nothing added yet. Pick an item above and press Add to Cart.',
    'gift_none' => 'No gifts.',
    'type_or_pick' => 'Type or pick an item…',
    'search_customer' => 'Search customer…',

    /*
     * An unfinished invoice, kept through a refresh or a power cut.
     *
     * ⚠️ A statement, not a question — the two buttons ask it. "Restore it?"
     * would suggest the system wants to; the decision is wholly the user's,
     * because the cost of the wrong one is a whole invoice.
     */
    'draft_found' => 'An unfinished invoice is waiting',
    'no_customer_match' => 'No customer matches that.',
    'pick_an_item' => 'Pick an item',
    'upcoming' => 'coming soon',
    // Recall — where did this lot go
    'trace_note' => 'Pick a lot to see what is still on the shelf and who received the rest.',
    'trace_on_hand' => 'Still on the shelf',
    'trace_on_hand_note' => 'This much can be stopped right now — take it off sale.',
    'trace_gone' => 'With customers',
    'trace_gone_note' => 'Went to :count customers — they need a phone call.',
    'trace_nobody' => 'None of this lot has gone out yet.',
    // Counter shift
    'shift_opened' => ':till is open. The closing count goes in here at the end of the day.',
    'shift_closed' => 'Shift closed — the figures are below.',
    'shift_note' => 'Someone answers for the drawer. Enter what you counted on opening, count again and close at the end.',

    // The queue screen — the paper did not come out, the sale did not wait
    'print_queue_note' => 'The sale finished; the paper did not come out. When the printer is working, press again from here.',
    'print_queue_empty' => 'Every paper came out',
    'print_queue_empty_note' => 'Nothing is waiting. If a printer jams, those papers collect here.',
    'print_job_settled' => ':no — taken off the waiting list.',
    'print_waiting' => 'Not printed',
    'print_failed' => 'Failed',
    'shift_none_open' => 'You have no shift open.',
    'shift_no_till' => 'Someone is at every drawer right now.',
    'shift_opening' => 'Counted at open',
    'shift_cash_in' => 'Came in',
    'shift_cash_out' => 'Went out',
    'shift_expected' => 'Should be in the drawer',
    'shift_counted' => 'Counted',
    'shift_difference' => 'Difference',
    'shift_short' => 'Short — and now there is someone to ask.',
    'shift_over' => 'Over — a collection somewhere was not written down.',
    'shift_matched' => 'It matches.',
    'shift_bills' => 'Bills this shift',
    'shift_day' => 'Day',
    'shift_till' => 'Counter',
    'shift_all_tills' => 'All counters',
    'shift_today' => 'Closed today',
    /*
     * The one-line keyboard map on the counter — not `pos_keys`, which is the
     * heading of the help panel.
     *
     * Both were called `pos_keys`, and PHP keeps the last, so this line read
     * "Keyboard shortcuts" instead: the keys themselves were written nowhere.
     * That was the line's whole job — "don't touch the mouse" only holds when
     * the keys are in front of you.
     */
    'pos_keys_map' => 'F2 payment · F4 hold · F8 search · Esc clear · Enter in payment completes the sale',
    'pos_not_found' => 'No product for this code:',
    'no_brand' => 'No brand set',
    'pos_return_narration' => 'Counter return against :no',
    'pos_refund_narration' => 'Cash refunded against :no',
    'pos_returned' => ':no — :amount taken back.',
    'pos_keys' => 'Keyboard shortcuts',
    'key_help' => 'This list',
    'key_paid' => 'Jump to the amount',
    'key_return' => 'Take back against a bill',
    'key_hold' => 'Hold the cart',
    'key_split' => 'Split the payment',
    'key_customer' => 'Pick the customer',
    'key_search' => 'Find a product',
    'key_exact' => 'Exact amount',
    'key_checkout' => 'Complete the sale',
    'key_close' => 'Close',

    /*
     * Direct Sales shortcuts — deliberately the POS keys.
     *
     * ⚠️ Somebody who learned F8 = search on POS should not have to learn a
     * second set here. At a counter the habit is the speed.
     *
     * ⓘ F4 is left free on purpose: on POS it parks a bill, and that action
     * is coming to this screen too. Spending it now would mean taking it
     * back later.
     */
    /*
     * Out of stock — the centre-screen notice.
     *
     * ⚠️ The heading is three words on purpose: the customer is standing
     * there and nobody reads a paragraph at a counter. What failed goes in
     * the heading, what to do about it goes underneath.
     */
    'no_stock_title' => 'No stock',
    'no_stock_hint' => 'This product cannot be sold right now. Receive stock and try again, or pick another product.',

    'key_chart' => 'Chart Entry',
    'key_add_line' => 'Add to cart',
    'direct_keys' => 'Keyboard shortcuts',
    'pos_return' => 'Take back against a bill',
    'pos_refund_cash' => 'Refund the cash from the drawer',
    'pos_bill_not_found' => 'No confirmed bill with that number was found.',
    'collected_amount' => ':amount collected',
    'returned_amount' => ':amount returned',
    'shipment_created' => 'Trip sheet created — press Dispatch when the van leaves.',
    'shipment_updated' => 'Trip sheet updated.',
    'shipment_dispatched' => 'The van has left.',
    'shipment_line_settled' => 'That row is settled.',
    'shipment_closed' => 'Trip finished — every challan is accounted for.',
    'shipment_cancelled' => 'The trip was cancelled; its challans are free again.',
    'targets_saved' => 'Targets saved.',

    'pos_needs_approval' => 'This discount needs the manager. If they are beside you, let them type their own email and password — the sale then goes through at once.',

    // ডিলারের কমিশন — কোম্পানির কাছে দাবি
    'commission_claim_on' => 'Commission for :name',
    'commission_saved' => 'Commission recorded — :no.',
    'commission_settled' => 'Adjusted against the principal.',
    'commission_rejected' => 'The claim has been written off.',
    'commission_cancelled' => 'The claim is cancelled: its entry is reversed and the bill owes what it did before.',

    // ডিলারের কমিশন
    'commission_note' => 'Commission given to a dealer is claimed back from the principal — it is not your discount, so it never touches your margin.',
    'no_commissions' => 'No commission has been recorded yet.',
    'commission_nothing_charged' => 'Nothing was charged on this invoice.',
    'commission_no_scheme' => 'No scheme was live on :date.',
    'commission_no_rule_matched' => 'A scheme is live, but no band covers this amount — check that the top band is left open.',
    'scheme_note' => 'Who earns what — the rule is written here, not carried in someone’s head.',
    'scheme_created' => 'Scheme :code created. Now add its bands.',
    'scheme_rule_added' => 'Band added.',
    'scheme_activated' => 'Scheme is live — invoices will earn from now on.',
    'scheme_cancelled' => 'Scheme stopped.',
    'scheme_no_band' => 'No band has been set — a scheme with no band pays nothing.',
    'no_scheme' => 'No schemes yet.',
    'scheme_lapsed_note' => 'Past its end date — this scheme no longer earns on any invoice, even though it still reads as live.',
    'scheme_basis_hint' => 'On money or on quantity — the bands are counted in the same unit.',
    'leave_top_band_open' => 'Leave this empty on the highest band, or the biggest sale of the year earns nothing.',
    'fixed_beats_rate' => 'A fixed amount wins; the rate is then ignored.',
    /* ⭐ No party, no product list — the owner's rule, 6 Sep 2026.
       ⚠️ The line says what to DO, not merely what is refused. */
    'pick_customer_first' => 'Choose the customer first — the rate and the credit limit depend on who is buying.',

    /*
     * ⭐ অর্ডারের পর্দার সতর্কবার্তা — ২১ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ সীমা ছাড়ানো অর্ডার নেওয়ার আগেই জানা দরকার, ডেলিভারির দিন নয়।
     * ⚠️ এটা কিছু **আটকায় না** — অর্ডার নেওয়া যাবে, কেবল জানা থাকবে।
     */
    'credit_limit_crossed' => 'Past the credit limit',
    /* An invoice is a result, not a starting point - 21 September 2026. */
    'invoice_needs_a_paper' => 'An invoice is not made from nothing - start from an order or a direct sale.',
    'no_receipts_yet' => 'No receipt has been written against this invoice yet.',

    /* ⛔ বাকির সীমার পপ-আপ — মালিকের ভাষা, ২৫–২৬ সেপ্টেম্বর ২০২৬ */
    'credit_wall_title' => 'Over the limit — this bill cannot go',
    'credit_wall_body' => 'This customer has ৳:left of credit left, and this bill is ৳:short over it. Take a deposit at the counter, or reduce the bill. No one may cross the credit limit — not even the owner.',
    'credit_wall_ok' => 'Understood',
    'approval_notice_title' => 'Waiting for approval',
    'credit_warning_title' => 'Over the credit limit',
    'credit_held' => 'Unbilled DOs and drafts',
    'credit_over' => 'Over the limit',
    'open_draft_title' => 'This customer has an open draft',
    'lot_changed_title' => 'Stock changed since the draft was kept',
    'lot_changed_line' => ':product — lot :lot has :have, the row wants :want.',
    'lot_changed_hint' => 'Edit the rows marked in red to lower the quantity, and put the rest on another lot in a new row.',
    'lot_short_badge' => 'Lot :lot now has :have, the row wants :want',
    'stuck_challan_signature' => 'Waiting for approval: delivery challan',
    'stuck_invoice_signature' => 'Waiting for approval: bill',
    'stuck_deposit_signature' => 'Waiting for approval: deposit :no',
    'stuck_parked' => 'Kept at the counter, not confirmed',
    'stuck_unfinished' => 'Not confirmed',
    'draft_opens_at_counter' => 'To open, change or confirm this draft, pick it from the Pending dropdown on Direct Sale.',
    'stuck_paused' => 'Inactive: holds no credit',
    'draft_paused' => 'Draft :no deactivated.',
    'draft_resumed' => 'Draft :no is active again.',
    'discount_cap_hint' => 'Discount limit — :line% per line, :bill% per bill (0 = no limit)',
    // ⭐ তালিকার মোটে কী নেই — ওয়েব আর ফোন এক নিয়মে (১৭ অক্টোবর ২০২৬)
    'total_leaves_out_quotation' => 'Total leaves out rejected, cancelled and superseded',
    'total_leaves_out_delivery_order' => 'Total leaves out rejected and cancelled',
    'total_leaves_out_order' => 'Total leaves out rejected and cancelled',
    'edit_line_hint' => 'Change it and press "Update" — the entry fields above stay empty',
    'confirm_ready' => 'Ready to confirm — every field is in order',
    'confirm_view_only' => 'Awaiting approval — view only; send it back to draft to change it',
    'confirm_need_customer' => 'No customer chosen',
    'confirm_need_lines' => 'The cart is empty',
    'confirm_need_fare' => 'The fare amount is still blank (F4)',
    'confirm_credit_over' => 'Credit limit exceeded by :amount — confirming will be stopped; take money or reduce goods',
    'final_confirm_question' => 'Once final it cannot be changed — sure?',
    'final_draft_question' => 'The draft can be opened from "Pending" and finished later. Keep it?',
    'scheme_hint' => 'Company scheme — how much came free with how much bought, the last time this product came in',
    'pos_emi_narration' => 'EMI: :plan',
    'pos_emi_charge_narration' => ':no — bank charge on EMI (:plan, :rate%)',
];
