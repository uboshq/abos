<?php

declare(strict_types=1);

return [
    'rate_first' => 'Enter the purchase rate first — markup is measured on the rate and margin on the price, so neither can be worked out without it.',
    'stock_in' => ':no — goods into the warehouse',
    // ⭐ The supplier's bill number and the goods receipt on each ledger line (checklist ভা-১৩)
    'their_bill' => 'supplier bill :no',
    'grn' => 'GRN :no',
    'awaiting_bill' => ':no — goods received, bill awaited',
    'bill_clears_pending' => ':no — clears the pending liability',
    'input_vat' => ':no — input VAT',
    'price_variance' => ':no — purchase price variance',
    'price_to_stock' => ':no — goods restated at the bill price (on the shelf and sold)',
    'bringing_in_cost' => ':no — cost of bringing the goods in, into their cost',
    'bringing_in_not_in_stock' => ':no — cost of bringing in received goods, not yet in their cost',
    'payable_to_supplier' => ':no — payable to the supplier',
    'order_created' => 'Purchase order created.',
    'order_updated' => 'Purchase order updated.',
    'order_confirmed' => 'Order confirmed — goods can now be received against it.',
    'order_cancelled' => 'Order cancelled.',
    'receipt_created' => 'Receipt created — confirming it puts the goods in the warehouse.',
    'receipt_updated' => 'Receipt updated.',
    'receipt_confirmed' => 'Goods are in the warehouse and the liability is in the books.',
    'bill_from_receipt' => 'Made automatically from goods receipt :no',
    'auto_bill_made' => 'Bill :no was made and confirmed at the receipt rates. If the supplier\'s bill differs in price or discount, open the bill and edit it.',
    'auto_bill_held' => 'Bill :no was made and is waiting for approval.',
    'auto_bill_draft' => 'Bill :no is still a draft — :why Fix it and confirm it from the bill page.',
    'auto_bill_failed' => 'No bill was made — :why Try again with the "Bill the rest" button on this page.',
    'auto_bill_nothing_left' => 'Everything on this receipt has already been billed.',
    'receipt_cancelled' => 'Receipt cancelled — stock and books both reversed.',
    'bill_created' => 'Bill created.',
    'bill_updated' => 'Bill updated.',
    'bill_confirmed' => 'Bill posted — the liability is now in the supplier\'s name.',
    'bill_cancelled' => 'Bill cancelled.',
    'cancel_reason_prompt' => 'Why is this being cancelled?',
    'bill_reposted' => 'The bill was changed - the old entries were reversed and the new ones posted.',
    'bill_edit_reposts' => 'This bill is already confirmed. Saving will reverse its old ledger entries and stock, and post new ones from what you save here.',
    'edited_after_posting' => ':no was edited - the earlier entries are reversed.',
    'no_orders' => 'No purchase orders yet.',
    'no_receipts' => 'Nothing received yet.',
    'no_bills' => 'No purchase bills yet.',
    'order_search' => 'Search by number or supplier…',
    'receipt_search' => 'Search by number, challan no or supplier…',
    'bill_search' => 'Search by number, bill no or supplier…',
    'order_note' => 'An order moves nothing — not stock, not the books. That happens when goods arrive.',
    'receipt_note' => 'Confirming puts the goods in the warehouse and the liability in the books, together.',
    'bill_note' => 'A bill brings in no new goods — it moves the liability into the supplier\'s name.',
    // Payment
    'payment_created' => 'The payment was created.',
    'payment_updated' => 'The payment was updated.',
    'payment_confirmed' => 'The payment is posted.',
    'payment_sent_to_sign' => 'The payment has been sent for approval — it posts once approved.',
    'payment_cancelled' => 'The payment was cancelled.',
    'no_payments' => 'No payments yet.',
    'payment_search' => 'Search by number, cheque number or supplier',
    'payment_note' => 'Split it across the bills it settles — otherwise nobody can say later which bill is still owed.',
    'payment_lines' => 'Against which bills',
    'payment_unallocated' => 'Not split across any bill — it stays on the supplier account and comes off the next bill.',
    'money_out' => ':no — money paid out',
    'against_payable' => ':no — against payable',
    'charge_on_payment' => ':no — bank charge on the payment (our expense)',

    // Return
    'return_created' => 'The return was created — confirming it takes the goods out.',
    'return_updated' => 'The return was updated.',
    'return_confirmed' => 'The goods left the warehouse and the payable came down, together.',
    'return_cancelled' => 'The return was cancelled — both the stock and the ledger went back.',
    'no_returns' => 'No purchase returns yet.',
    'return_search' => 'Search by number or supplier…',
    'return_note' => 'Against a bill the rate comes from the bill, and no more can go back than was bought.',
    'return_lowers_payable' => ':no — payable reduced by return',
    'stock_out' => ':no — goods left the warehouse',
    'return_vat' => ':no — input VAT reversed',

    'lines' => 'Lines',
    'cancel_reason' => 'Reason for cancelling',
    'pending_of_order' => ':count line(s) of this order are still to arrive.',
    'paid_against' => 'Paid against :no',
    'proposal_narration' => 'Payment proposal :no',
    /*
     * Said once, at the moment it matters.
     *
     * The screen used to carry this as a standing blue notice above the
     * item box. It was read on the first day and furniture by the
     * fiftieth — and a place where nothing is ever read is where the
     * real warnings go to die.
     *
     * It belongs here because here it is news: the goods have just
     * landed, and the next thing to do is put them on a shelf.
     */
    'direct_held' => ':no is kept as a draft — once approved, press “Confirm” on this page. Until then the goods are not in stock.',
    'direct_done' => ':no — the goods are in and the bill is on the books. :qty are waiting to be placed.',
    'search_product' => 'Search a product here — name or code',
    'on_hand' => 'In stock',
    'last_rate' => 'Last rate',

    'last_from_supplier' => 'Last from this supplier',
    'first_from_supplier' => 'First time from this supplier',
    'no_lines_yet' => 'No products added yet.',
    'cart_empty_hint' => 'Nothing added yet. Pick an item above and press Add to cart.',
    'paid_more_confirm' => 'This pays more than the invoice. The extra stays on the supplier account and comes off the next bill. Continue?',
    'order_not_confirmed' => ':no is still a draft — no bill can be raised against it yet. Open the order, confirm it, then come back.',
    'order_not_found' => 'That order could not be found. The blank form below is yours to fill by hand if you want.',

    'draft_found' => 'An unfinished purchase is waiting',

    'no_account_for_method' => 'No account of this kind is set up yet. Add one under the chart of accounts, then it will show here.',

    /*
     * The carrier list is empty on day one: no supplier is marked as a
     * transport party yet. Saying so — and saying where to fix it — is
     * the difference between a screen that looks broken and one that
     * asks for something.
     */
    'no_carrier_party' => 'No transporter is on the party list yet. Mark a supplier as a transport party, or just type the name below.',
    'transport_needs_carrier' => 'Freight is entered, but not who is owed it. Pick a transporter or type the name.',
    'transport_not_in_cost_yet' => 'Recorded on the bill. It does not go into the item cost yet.',

    /*
     * The counter screen (the owner's pictures, 4 September 2026).
     *
     * 'goods_wait_for_placement' is the one that has to be there. The
     * warehouse is picked here, but the goods land as *not yet placed*
     * — in the building, not on a shelf, and not sellable. Without a
     * word saying so, the person at the counter would read the green
     * confirmation as "it is on the shelf" and sell it the same hour.
     */
    'pick_item_hint' => 'Pick an item to see what is already in stock.',
    'as_printed' => 'as printed',
    'on_confirm' => 'on confirm',
    'credit_back_to_terms' => 'Back to the terms list',
    'bill_no_editable' => 'The next number in the series. Change it if you are entering an older paper.',
    'search_supplier' => 'Search supplier…',
    'no_supplier_match' => 'No supplier matches that.',
    'no_default_warehouse' => 'No default warehouse is set, so the box is empty. Pick a default under Inventory ▸ Warehouses, or choose one here every time.',
    'sales_rate_hint' => 'leave blank to keep the current price',
    'goods_wait_for_placement' => 'Goods land as not yet placed. Put them on a shelf under Inventory ▸ Stock placement — until then they are in the warehouse but not sellable.',
    'costing_no_transport' => 'Freight is not inside this figure. It is recorded on the bill, but it does not reach the item cost yet.',
    'rate_chart_empty' => 'Nothing has been bought from this supplier before, so there is no rate to show.',
    'rate_chart_needs_supplier' => 'Pick the supplier first — the chart is their rates, not everybody\'s.',
    'discount_over_line_screen' => 'The discount is larger than the line itself.',
    'shipment_not_in_cost_yet' => 'The numbers stay on the bill so the bank and customs can be answered later. Duty and C&F/clearing charges written here are added to the item cost; import VAT and advance income tax are recoverable — do not write them here.',
    'import_charges' => ':no — import duty and clearing, into the cost of the goods',
    /* ⭐ A changed purchase rate proposes a new sales rate; it never
       applies one. The owner's decision, 6 Sep 2026. */
    'rate_moved' => 'Purchase rate moved',
    'price_would_become' => 'sales rate would become',
    /* ⭐ No party, no product list — the owner's rule, 6 Sep 2026.
       ⚠️ The line says what to DO, not merely what is refused. */
    'pick_supplier_first' => 'Choose the supplier first — the rate depends on who you are buying from.',
    'prices_raised' => 'Sales rate raised on :count item(s) — the purchase rate had outrun it. :list',
    'price_raised_one' => ':product :from → :to',
    'no_requisitions' => 'No requisitions yet.',
    'requisition_note' => 'Say what is needed and roughly what it costs. Who to buy it from is the buying department\'s call, not this paper\'s.',
    'requisition_created' => 'The requisition is saved. Nothing is committed yet.',
    'requisition_approved' => 'The requisition is approved and an order can be made from it.',
    'requisition_ordered' => 'Requisition :no is now a purchase order.',
    'requisition_cancelled' => 'The requisition is cancelled.',
    'requisition_approve_note' => 'Approving does not buy anything. It says the money may be spent.',
    'requisition_order_note' => 'Rates are not carried over - the estimate was a guess. Put the real rates on the order.',
    'order_from_requisition' => 'From requisition :no',
    'no_rfqs' => 'No requests yet.',
    'rfq_note' => 'Say what you want and who to ask. Rates are what you are asking for - do not put your own guess in.',
    'rfq_ask_note' => 'Tick everyone you will ask. Who you asked is kept even if they never answer - that silence is a fact too.',
    'rfq_no_suppliers' => 'There are no suppliers to ask yet.',
    'rfq_created' => 'The request is saved. Nothing has gone out yet.',
    'rfq_sent' => 'The request has gone out. The supplier list is fixed now.',
    'rfq_send_note' => 'After sending, the products and the supplier list cannot change - otherwise the record of who was asked would be false.',
    'no_quotations_yet' => 'Nobody has answered yet.',
    'quotation_saved' => 'The quotation is recorded.',
    'rfq_silent_note' => 'These suppliers were asked and have not answered. This is the list to chase.',
    'everyone_has_answered' => 'Everyone who was asked has answered.',
    'rfq_from_requisition' => 'From requisition :no',
    'no_contracts' => 'No contracts yet.',
    'contract_note' => 'The rate agreed at the start of the year. Every order will be measured against it.',
    'contract_limit_note' => 'Leave a limit empty if there is none. Some contracts cap the quantity, some cap the money, some neither.',
    'contract_created' => 'The contract is saved as a draft. It binds nothing yet.',
    'contract_activated' => 'The contract is live. Orders are measured against these rates now.',
    'contract_activate_note' => 'Making it live turns these rates into the company\'s word. Draft rates bind nothing.',
    'need_a_line' => 'Add at least one product first — an empty cart cannot be sent.',
    'need_a_carrier' => 'There is a transport cost but nobody to carry it — pick a carrier or type a name.',
    // No zero price, no missing sales price (owner, 3 Oct 2026)
    'need_rate' => 'Type the purchase rate — a line cannot go into the cart at 0.',
    'need_sales_price' => 'Type the sales rate, or give a markup % or margin % — a line cannot go into the cart without one.',
    'need_priced_lines' => 'A cart line has no purchase rate or sales rate — fix it, then receive the goods.',

    'withheld_ait' => ':no — income tax withheld at source (AIT), owed to the Government',
    'withheld_vds' => ':no — VAT withheld at source (VDS), owed to the Government',
    'withholding_undone_on_bounce' => 'Cheque :cheque bounced — the tax/VAT withheld on :no is reversed too',
    'ready_ok' => 'Ready — every field is in order',
    'ready_need_supplier' => 'No supplier chosen',
    'ready_need_lines' => 'The cart is empty',
    'ready_need_carrier' => 'There is a fare but no carrier (transport)',
    'final_confirm_question' => 'Once final it cannot be changed — sure?',
    'final_draft_question' => 'The draft can be opened from "Pending" and finished later. Keep it?',
    'many_need_supplier' => 'Choose the supplier first — the sheet takes each rate from the last price paid to them.',
    'many_stopped' => ':name was not added —',
    'many_need_qty' => 'enter a quantity (a purchase line cannot be free only).',
    'many_nothing_until_apply' => 'Nothing goes on the bill until you press "Add to cart". Cancel leaves everything as it was. · Esc = close',
    'scheme_hint' => 'Company scheme — how much came free with how much bought, on the last bill from this supplier',

    'serials_in' => ':product: :count pieces recorded — :nos',
    'serials_taken_back' => 'Cancelled: :count pieces taken off the books — :nos',
    'serials_to_supplier' => ':product: :count pieces returned to the supplier — :nos',
    'serials_back_from_supplier' => 'Return cancelled: :count pieces back in stock — :nos',
];
