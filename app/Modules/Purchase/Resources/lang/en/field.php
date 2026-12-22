<?php

declare(strict_types=1);

return [
    'receipts' => 'Deliveries',
    'promised' => 'With a promised date',
    'on_time' => 'On time',
    'late_days' => 'Average days late',
    'previous_rate' => 'Previous rate',
    'rate_change' => 'Change',
    'match_state' => 'Match',
    'match_gap' => 'Gap',
    'supplier' => 'Supplier',
    'product' => 'Product',
    'gift' => 'Gift',
    'gift_against' => 'Came with',
    'warehouse' => 'Warehouse',
    'branch' => 'Branch',
    'ordered' => 'Ordered',
    'received' => 'Received',
    'pending' => 'Pending',
    'unbilled' => 'Not billed',
    'unbilled_value' => 'Value not billed',
    'bill_count' => 'Bills',
    'subtotal' => 'Subtotal',
    'discount' => 'Discount',
    'tax' => 'VAT',
    'total' => 'Total',
    'rate' => 'Rate',
    'typed_rate' => 'Rate as typed (with VAT)',
    'quantity' => 'Quantity',
    'amount' => 'Amount',
    'document_no' => 'Number',
    'date' => 'Date',
    'expected_on' => 'Expected on',
    'due_on' => 'Due on',
    'supplier_challan_no' => 'Supplier\'s challan no',
    'supplier_bill_no' => 'Supplier\'s bill no',
    // ⭐ ক্রয়-বিলের তালিকার দুই কলাম — আমাদের বিল নং আর সরবরাহকারীর নিজের নম্বর (মালিক, ৩০ সেপ্টেম্বর ২০২৬)
    'supp_inv_no' => 'Supp INV No.',
    'inv_number' => 'INV Number',
    'bill_paid' => 'Paid',
    'bill_due' => 'Due',
    'created_by' => 'Created by',
    'narration' => 'Narration',
    'status' => 'Status',
    'order' => 'Purchase order',
    'receipt' => 'Receipt',
    'unit' => 'UOM',
    'line_no' => 'No',

    // Payment fields
    'bill' => 'Bill',
    'account' => 'Paid from',
    'instrument' => 'Method',
    'ref_date' => 'Ref. date',
    'instrument_no' => 'Cheque / reference no',
    'instrument_date' => 'Cheque date',

    // Return fields
    'reason' => 'Reason',
    'state' => 'State',

    // Sales price — on the purchase paper, because the rate is what sets it
    'sales_price' => 'Sales price',
    'markup' => 'Markup %',
    'margin' => 'Margin %',
    'wholesale_price' => 'Wholesale price',
    'wholesale_markup' => 'Wholesale markup %',
    'wholesale_margin' => 'Wholesale margin %',
    'wholesale_short' => 'Wholesale',
    'trx_date' => 'Invoice date',
    'qty' => 'Qty',
    'free_qty' => 'Free',
    'line_total' => 'Line total',
    'sub_total' => 'Sub total',
    'net_payable' => 'Net payable',
    'paid_now' => 'Paid now',
    'paid_from' => 'Paid from',
    'balance_due' => 'Balance due',

    // The owner's totals card — three separate rows, not one
    //
    // The next two are not on the screen yet: the fields were pulled
    // because nothing carries them to the ledger (see the totals card
    // in direct/index.blade). The words stay so the work returns whole.
    'expense' => 'Expense',
    'rounding' => 'Rounding',
    'invoice_due' => 'Balance due',
    'previous_due' => 'Previous balance',
    'previous_advance' => 'Previous Credit',
    'total_due' => 'Total outstanding',
    'total_item' => 'Total items',
    'total_qty' => 'Total Qty',

    /*
     * The four counts at the foot of the totals card.
     *
     * 'total_qty' used to carry both bought and free in one number,
     * which answered neither question: what did we buy, and what came
     * free. The free quantity is what decides the real purchase rate,
     * so it gets a line of its own.
     */
    'total_bought_qty' => 'Total purchase qnty',
    'total_free_plus_bought' => 'Total free + purchase qty',
    'bill_total' => 'Bill total',

    /*
     * The import shipment — five boxes that simply hold what the bank
     * and customs will ask for later.
     *
     * They are free-text boxes, not lists: ports and vessels differ
     * from one buyer to the next, and a list that differs per customer
     * belongs in settings rows, never in code. Until those rows exist,
     * an empty box is more honest than a wrong dropdown.
     */
    'shipment' => 'Import shipment',
    'lc_no' => 'LC no.',
    'be_no' => 'Bill of entry no.',
    'be_date' => 'Bill of entry date',
    'vessel' => 'Vessel / flight',
    'port_of_entry' => 'Port of entry',

    /*
     * The counter screen the owner drew (4 September 2026).
     *
     * Two cards: goods on the left, the supplier and the receipt on the
     * right. These are the words on his pictures, kept as they were
     * written — the people at the counter will read them out loud.
     */
    'search_item' => 'Search item',
    /*
     * Two dates, and they are not the same day.
     *
     * 'billing_date' is what the supplier printed on their paper, and
     * the ledger goes by it — the liability is born on the bill's date.
     * 'received_on' is the day the lorry actually reached the gate, and
     * the stock goes by that one.
     *
     * A mill bills on the 2nd and the truck arrives on the 5th. One box
     * for both meant one of the two was always a lie, and which one
     * depended on who was filling it in.
     */
    'billing_date' => 'Billing date',
    'received_on' => 'Received on',

    /*
     * Our own number for this purchase, not theirs.
     *
     * The box opens already filled with the next number in the series,
     * and it can be edited. What is shown is a forecast, not a promise:
     * two people opening the counter at once see the same number, and
     * whoever saves first gets it.
     */
    'pur_inv_no' => 'Pur. INV no.',

    /*
     * 'credit_period' asks how long we have to pay — the buying side of
     * the words on his picture. 'credit_cash' is the empty option: no
     * term at all, which is what paying on the spot means.
     */
    /*
     * The third box on the paper's head — the owner's `Payment Terms`.
     *
     * Seven options, and every one of them ends at a date. Four are
     * behaviours (cash, COD, month end, a date of your own); the rest
     * are day counts, and those come from settings rows because one
     * buyer says five days and the next says forty-five.
     *
     * 'Date Range' is deliberately absent: one payable has one due
     * date. A range would leave the ageing report with nowhere to put
     * the bill.
     */
    'terms' => 'Terms',
    'term_cash' => 'Cash',
    'term_credit' => ':count days Cr',
    'term_month_end' => 'Cr. upto closing date',
    'term_fixed' => 'A fixed date',

    'credit_period' => 'Credit period',
    'credit_cash' => 'Cash',
    'credit_fixed_date' => 'A fixed date',

    /*
     * The company's own default, when no payment term carries that many
     * days yet. A term is a policy with a name; this is just the number
     * of days the company set, wearing the same clothes.
     */
    'credit_days' => ':count days',

    // The panel on the left of the header card — his own words
    'supplier_details' => 'Supplier details',
    'their_invoice' => 'Their invoice no.',
    'purchase_rate' => 'Purchase rate',
    'sales_rate' => 'Sales rate',
    'free_unit' => 'Free Unit',
    'line_qty_total' => 'Total qty.',
    'this_line' => 'This line',
    'unloading_bill' => 'Unloading bill',
    'unload_owed' => 'Unloading · owed to labour',
    'discount_reason' => 'Reason for the discount or a note — kept on the bill',
    'credit_limit' => 'Credit limit',
    'no_limit' => 'No limit',
    'can_bill_more' => 'Can still bill',
    'over_limit' => 'Over the limit by',
    'bill_discount_hint' => 'Amount or %',
    'total_amount' => 'Total amount',
    /*
     * Just "Discount" — the owner's word, 6 September 2026.
     *
     * The panel is titled THIS LINE, so "on this line" repeated the
     * heading in every row it sat in. It also outgrew the narrow panel
     * and squeezed the figures beside it.
     *
     * A label earns its length only when it says something the box
     * around it does not.
     */
    'discount_on_line' => 'Discount',
    'net_value' => 'Net value',
    'in_cart' => 'In cart',
    'running_total' => 'Running total',
    'items_count' => ':count items',

    // The supplier card
    'mobile' => 'Mobile',
    'address' => 'Address',
    'proprietor' => 'Proprietor',
    'received_by' => 'Received by',
    'remarks' => 'Remarks',

    /*
     * The receipt block.
     *
     * 'vat_recoverable' is a sentence, not a label, and that is the
     * point: the words say the VAT is inside the total, not something
     * added on top, and that it is recoverable (2120), not goods cost.
     * A bare 'VAT' left people adding it twice. Until 27 Sep 2026 it
     * was 'vat_part_of_cost', "part of the cost" - the opposite of what
     * the books do (owner).
     *
     * Three of these are not on the screen: 'this_receipt',
     * 'free_received' and 'to_pay_supplier'. They came from the first
     * two pictures, where the right card carried its own headings; the
     * screenshot of 5 September replaced that card with INV TOTAL, and
     * the free quantity moved down into the four counts.
     *
     * They stay written because the pictures are still the spec, and
     * the day one of those headings comes back nobody should have to
     * word it twice — in two languages, agreeing.
     */
    'this_receipt' => 'This receipt',
    'sub_total_goods' => 'Sub total (goods)',
    'bill_discount' => 'Bill discount',
    'bill_discount_amount' => 'Tk',
    'bill_discount_percent' => '%',
    'vat_recoverable' => 'VAT — within the total, recoverable (not cost)',
    'free_received' => 'Free received',
    'to_pay_supplier' => 'To pay this supplier',

    /*
     * How the VAT on a line is decided.
     *
     * The three modes are not new powers — they are the three paths
     * CalculatesLineTotals already walks, given a name. Until now the
     * screen had one empty box, and leaving it empty did something
     * quite different from typing 0, with nothing to say so.
     */
    'vat_mode' => 'VAT',
    'vat_mode_product' => 'Per product',
    'vat_mode_amount' => 'Enter amount',
    'vat_mode_none' => 'No VAT',

    /*
     * The costing panel — what the goods really cost, free counted in.
     *
     * Not on the screen: the owner said on 5 September that the Costing
     * button does not belong in the line box ("ekhane lagbe na"), so the
     * button and the panel came off together — an unreachable panel is
     * worse than none.
     *
     * The words stay because the figure itself is still worth having:
     * ten cartons with two free means the real rate is the line net over
     * twelve, not ten, and nobody can see that number anywhere today. If
     * it comes back it belongs beside the six buttons under the totals
     * card, where a bill-wide reading fits.
     */
    'cost_bought' => 'Bought',
    'cost_free' => 'Free',
    'cost_in_hand' => 'In hand',
    'cost_line_net' => 'Line net',
    'cost_per_unit' => 'Real cost per unit',
    'cost_against_rate' => 'Against the written rate',

    // The remarks box on the supplier card — a placeholder, not a label
    'optional' => 'optional',

    /*
     * The payment panel — one bill, several ways of paying it.
     *
     * 'paid_how' is the empty option on the method list. It reads as a
     * question because the list is not a filter: nothing can be added
     * until it is answered.
     */
    'paid_how' => 'How was it paid',
    'paid_total' => 'Amount paid',
    'reference' => 'Cheque / transaction no.',

    /*
     * Who brought the goods, and what the ride cost.
     *
     * The same four names as the sales side uses on a challan, on
     * purpose: one word should mean one thing in both directions.
     */
    'carrier' => 'Who brought it',
    'carrier_name' => 'Carrier name',
    'transport_cost' => 'Freight',
    'other_cost' => 'Other costs',
    'import_duty' => 'Import duty (CD, RD, SD)',
    'clearing_cost' => 'C&F / clearing charges',
    'import_cost_note' => 'Import duty and clearing are added to the cost of the goods; import VAT and advance income tax are recoverable, not here.',
    'vehicle_no' => 'Vehicle no.',
    'driver_name' => 'Driver',
    'requested_by' => 'Asked by',
    'department' => 'Department',
    'cost_center' => 'Cost centre (for the budget)',
    'needed_by' => 'Needed by',
    'purpose' => 'What for',
    'estimated_rate' => 'Estimated rate',
    'estimated_amount' => 'Estimated',
    'estimated_total' => 'Estimated total',
    'became_order' => 'Became order',
    'items' => 'Items',
    'respond_by' => 'Answer by',
    'answers' => 'Answered',
    'ask_these' => 'Ask these suppliers',
    'specification' => 'What exactly',
    'comparison' => 'Side by side',
    'goods_total' => 'Goods',
    'freight' => 'Freight',
    'other_charges' => 'Other charges',
    'delivery_days' => 'Days to deliver',
    'payment_terms' => 'Payment terms',
    'lowest' => 'lowest',
    'quote_expired' => 'expired',
    'no_answer_yet' => 'No answer yet',
    'supplier_quote_no' => 'Their reference',
    'quoted_on' => 'Quoted on',
    'valid_until' => 'Good until',
    'starts_on' => 'From',
    'ends_on' => 'Until',
    'days_left' => 'Days left',
    'contract_over' => 'over',
    'supplier_ref' => 'Their reference',
    'agreed_rate' => 'Agreed rate',
    'agreed_rates' => 'Agreed rates',
    'qty_limit' => 'Quantity limit',
    'value_limit' => 'Value limit',

    'ait_amount' => 'Income tax withheld at source (AIT)',
    'vds_amount' => 'VAT withheld at source (VDS)',
    'payable_net' => 'Owed to the supplier (after withholding)',
    'withheld_note' => 'Income Tax Act 2023 s.89 and VAT Act 2012 s.49 — when the bill is confirmed the withheld part is owed to the Government (2121); the supplier gets the net.',
    'free_this_line' => 'Free (this line)',
    'company_scheme' => 'Scheme',
    'yes_mark' => '✓ Yes',
    'no_word' => 'No',
    'last_purchase_rate' => 'Last purchase rate',
    'no_lot_here' => 'This product keeps no lot',
    'current_sale_price' => 'Current sale price',
    'cost_in_title' => 'Cost of bringing the goods in',
    'cost_in_sub' => 'added to the goods real cost (IAS 2)',
    'landed_title' => 'Real cost of the goods',
    'landed_note' => 'price :price + transport + unloading',
    'unloading_tile' => 'Unloading · labour',
    'transport_tile' => 'Transport fare',
    'transport_none' => 'none yet',
    'final_draft_title' => 'Keep it as a draft?',
    'sale_no' => 'Sale no.',
    'total_so_far' => 'Total so far',
    'items_word' => 'Items',
    'final_confirm_title' => 'Take the goods and post the bill?',

    // Many items sheet (owner OK, 30 Nov 2026)
    'many_title' => 'Many items — direct purchase',
    'many_items' => 'Items',
    'many_qty' => 'Quantity',
    'many_free' => 'Free',
    'many_amount' => 'Total',
    'many_search' => 'Search by product name, code or barcode…',
    'many_show' => 'Which products to show',
    'many_show_supplier' => 'This supplier\'s',
    'many_show_all' => 'All products',
    'many_show_typed' => 'Typed so far',
    'many_product' => 'Product',
    'many_stock' => 'In stock',
    'many_rate' => 'Purchase rate',
    'many_rate_from' => 'from the last purchase',
    'many_sale' => 'Sale price',
    'many_lot' => 'Lot number',
    'many_expiry' => 'Expiry',
    'many_optional' => 'optional',
    'many_discount' => 'Discount',
    'many_line_amount' => 'Amount',
    'many_last' => 'Last:',
];
