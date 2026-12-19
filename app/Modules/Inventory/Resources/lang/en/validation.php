<?php

declare(strict_types=1);

return [
    'count_not_draft' => 'This count has already been accepted or cancelled - only a draft can be accepted.',
    'reason_not_for_this' => '“:reason” is not a reason for this - pick one from the list.',
    'count_already_waiting' => 'Count :document for :product is already waiting to be accepted - accept or cancel it, then write a new count.',
    'count_while_on_the_way' => ':product is on the way in transfer :transfer: on the truck but still on the shelf in the books. Count it after it arrives.',
    'count_while_arriving' => ':product is coming to this warehouse in transfer :transfer and is not in the books until it is received. Receive the transfer first, then count.',
    'count_settled_by_another' => 'The difference for :product was already settled by count :document - accepting this one would book it twice. Cancel this one.',
    'count_cancel_needs_reason' => 'Write why it is cancelled - at least 3 characters.',
    'code_taken' => 'Another product already uses this code.',
    'barcode_taken' => 'Another product already uses barcode :barcode — a scanner could not tell them apart.',
    'not_negative' => ':field cannot be negative.',
    'nothing_moves' => 'No quantity was given — a zero row only lengthens the ledger.',

    /*
     * The message names the number, not just "too many" — the person is
     * standing at the goods with the paper in hand, and "how much is
     * left" is their very next question.
     */
    'more_than_unplaced' => 'That much is not waiting to be placed — :waiting remains. Placing more would put goods on the books that are not in the warehouse.',

    // Packs — box, strip, piece
    'unknown_unit' => 'That unit is not in this company list.',
    'product_has_no_unit' => ':product has no unit set, so there is nothing to convert into.',
    'units_do_not_meet' => ':entered and :stocking do not share a base unit, so there is no honest way to turn one into the other.',
    'qty_not_whole' => ':unit does not split — enter a whole number for :product (entered :qty).',
    'product_inactive_on_paper' => ':product is switched off — it cannot go on a new paper. Switch it on again, or pick another product.',
    'product_not_sold_in_branch' => ':product is not sold in this branch — see the list of branches on the product.',
    'barcode_twice_in_file' => 'Barcode :barcode already appears earlier in this file — one barcode belongs to one product.',
    'name_twice_in_file' => '":name" already appears earlier in this file — the same product would go in twice.',
    'name_taken' => 'A product named ":name" already exists.',
    'unit_does_not_split' => 'One :entered does not divide into whole :stocking — set the unit to allow fractions, or enter the quantity in :stocking.',

    // Batch allocation
    'qty_positive' => 'Say how much — a quantity of zero picks no lot at all.',

    /* ⓘ Not the shortfall message — reasons in bn/validation.php. */
    'chosen_lot_short' => 'Lot :lot has only :available — pick another lot, or lower the quantity.',
    'free_batch_short' => 'Not enough free :product across its lots — :short short. Expired lots were not counted.',
    'batch_no_required' => ':product is tracked by lot, so the lot number has to be written down as the goods come in — there is no way to learn it later.',
    'batch_short' => 'Not enough :product across its lots — :short short. Unexpired lots only; check whether some has expired.',
    'batch_untracked_stock' => ':qty of :product is on the shelf, but it arrived before lot tracking began — there is no way to know which lot it belongs to, so it cannot be sold. Give it a lot on the Stock > Assign a lot screen — the goods do not have to be moved.',
    'reprice_needs_a_reason' => 'Say why — in six months this line will be the only answer to that question.',
    'not_a_price' => 'A price must be a number, and not negative.',

    // The printed price is a ceiling, and it is per lot
    'above_printed_price' => 'Lot :batch is printed at :mrp — :asked is above it, and selling above the printed price is not allowed.',

    // The 2D barcode on the pack
    'barcode_truncated' => 'The (:ai) part of the barcode is cut short — a damaged scan would look up the wrong product.',
    'barcode_unknown_part' => "Unrecognised part ':part' in the barcode — is this a GS1 code, or is the scanner set up wrongly?",
    'barcode_bad_date' => "Cannot read ':date' as a date — GS1 expects YYMMDD.",
    'hold_needs_quantity' => 'Say how much to hold.',
    'wrong_reason_context' => 'That reason is not for holding stock.',
    'not_enough_available' => 'Not that much is available — there is :available.',
    'not_that_much_held' => 'Not that much is held — there is :held.',
    'lot_floor_short' => 'Lot :lot of :product holds only :have — no more can leave this lot.',
    'hold_short' => 'Only :have of :product is held in :warehouse — no more can be released. It may already have been released or written off.',
    'not_enough_on_floor' => 'There is not that much :product in :warehouse — there is :have.',
    'warehouse_branch_has_history' => ':warehouse already has stock movements — its branch no longer changes. Open a new warehouse in the other branch and transfer the goods.',
    'transfer_receiver_not_at_destination' => 'The destination warehouse of this transfer is outside your reach. The receipt is written by someone at the destination who saw the goods arrive.',
    'main_warehouse_stays_in_branch' => ':warehouse is the main warehouse of this branch and cannot move to another branch. Make another warehouse here the main one first.',
    'warehouse_still_holds_stock' => ':warehouse still has goods, or goods reserved or held for someone — move or release them first, then deactivate.',
    'choose_main_warehouse' => 'This branch has several warehouses and none is the main one — mark one as main in the warehouse list, or pick a warehouse at the counter.',
    'no_active_warehouse' => 'This branch has no active warehouse — open one first.',
    'warehouse_code_taken' => 'Another warehouse already uses this code.',
    'not_enough_free' => 'Only :have free stock of :product is in :warehouse — no more can be given.',

    // Transfer
    'no_lines' => 'A transfer needs at least one line — otherwise it moves nothing.',
    'unknown_product' => 'That product is not in this company list.',
    'unknown_warehouse' => 'That warehouse is not in this company list.',
    'same_warehouse' => 'A warehouse cannot transfer to itself — pick a different destination.',
    'not_enough_to_transfer' => 'Only :available of :product is in :warehouse — no more can be sent.',
    'only_draft_dispatches' => ':no is not a draft, so it cannot be dispatched again.',
    'transfer_changed_while_sending' => ':no changed while it was being sent; someone edited its lines. Check the paper again and send it.',
    'transfer_same_person' => 'You sent :no yourself; in this company sending and receiving are done by two different people. Someone else must receive it.',
    'only_dispatched_receives' => ':no has not been dispatched yet — there is nothing to receive.',
    'received_cannot_cancel' => ':no has arrived — transfer it back instead of cancelling.',
    'only_draft_edits' => ':no is not a draft — it cannot be changed once dispatched.',
    'already_cancelled' => ':no was already cancelled.',
    'no_financial_year' => ':date does not fall in any open financial year.',
    'no_cost_layer' => ':qty of :product has no purchase cost on record — the shelf has it, but nothing says which consignment it came in on. Bring it in with a stock adjustment that carries a rate, then try again.',
    'return_exceeds_issue' => 'More of :product cannot come back than went out.',
    'layer_already_used' => 'Goods from :document have already left, so it can no longer be cancelled — the sales they went into are already costed at that price. Use a purchase return instead.',
    'surplus_needs_rate' => 'Surplus found in a count needs a rate — only you know which consignment it came from, and without a rate it can never leave the shelf again.',
    'issue_needs_qty' => 'The quantity issued must be more than zero.',
    'issue_more_than_stock' => 'Only :have can go out; the rest is reserved for orders or held. No more than that can be given.',
    'issue_already_waiting' => 'A give-out paper :document for :product is already waiting for its approval - let it finish or cancel it, then try again.',
    'issue_paper_is_not_a_count' => ':document is a give-out paper, not a count - it finishes on its own approval and cannot be accepted like a count.',

    // ── Opening stock, from a file ──────────────────────────────────
    'opening_must_be_positive' => ':column must be more than zero — an opening of nothing, or at no cost, says nothing.',
    'opening_already_set' => ':product already has opening stock in :warehouse. Twice in the file would double the stock, and both rows would look right.',

    /* Recipes — every mistake here lands straight in the store figures. */
    'recipe_needs_lines' => 'Add at least one ingredient. Without them the sale takes nothing off the shelf.',
    'recipe_self_reference' => 'A dish cannot be its own ingredient.',
    'recipe_duplicate_line' => 'The same ingredient twice is not allowed — raise the amount instead.',
    'recipe_waste_too_high' => 'Waste must be under 100%, or nothing survives.',

    /* Batch cooking. */
    'production_not_draft' => 'This paper is already confirmed — doing it again would take the ingredients twice.',
    'production_needs_warehouse' => 'Say which store the ingredients come from.',
    'production_recipe_empty' => 'The recipe for :product has no ingredients — cooking it would make food out of nothing.',
    'production_recipe_no_yield' => 'The recipe yields nothing — without knowing how many one cooking makes there is no arithmetic.',
    'production_not_enough' => 'Not enough :ingredient to cook :product — :available left.',
    'production_too_small' => 'This cooking of :product is too small: its :ingredient comes to less than 0.0001. Cook a larger quantity.',

    /* Physical stock count — the book against the shelf. */
    'count_warehouse_required' => 'Say which store is being counted — a count with no store cannot be matched against any book.',
    'count_needs_lines' => 'Add at least one product with a counted quantity — an empty count says nothing.',
    'count_product_missing' => 'One of the counted products no longer exists.',
    'count_qty_negative' => 'A counted quantity cannot be less than zero — count what is there, or zero if the shelf is empty.',
    'count_duplicate_product' => 'The same product appears twice — count it once and enter the total found.',

    // Checked by reading the file, not its name: a client can call
    // anything image/png, so the message says the file is not an image
    // rather than that the type is wrong.
    'image_only' => 'That file is not an image. Use JPEG, PNG or WebP — the right name is not enough if the contents are not an image.',
    'location_not_in_warehouse' => 'That place is not in this warehouse.',
    /* Product packs — ProductPackService, 19 September 2026 */
    'unit_locked' => 'This product’s stock and papers are counted in :unit — changing the unit now would give every old number a new meaning (12 pieces suddenly 12 cartons). Open a new product instead.',
    'unit_change_needs_packs' => 'The packs were written against the old unit — write the pack table again for the new unit and save.',
    'pack_is_base' => ':unit is this product’s own unit — it is always 1 and needs no pack row.',
    'pack_twice' => ':unit is written twice — one product has one size per unit.',
    'pack_qty_positive' => 'How much is in 1 :unit must be a number above zero.',
    'pack_of_itself' => '1 :unit cannot be measured in :unit — pick another unit.',
    'pack_circle' => 'The packs measure each other in a circle (carton in boxes, box in cartons) — measure one of them in the product’s own unit.',
    'pack_per_unknown' => 'The unit it is measured in is not in this product’s table — add that row first.',
    'pack_splits_base' => '1 :unit comes to part of a :base — but :base does not split. Check the size.',
    'pack_default_unknown' => 'The pack chosen as a default is not in this product’s table.',
    'already_that_unit' => ":product's stock is already counted in :unit — there is nothing to bring down.",
    'barcode_is_not_alone' => 'Barcode :barcode belongs to more than one product, so there is no way to say which one this stock is for. Fix the barcodes first, or use the product code.',

    'lot_of_another_product' => 'Lot :lot does not belong to :product. Putting a lot from a different product on these goods would send the recall call to the wrong buyers.',
    'lot_needs_qty' => 'Say how much gets the lot — zero does nothing.',
    'lot_over_untracked' => 'Only :have of :product is lot-less in this warehouse, so no more than that can be given a lot. Past that, goods whose lot is already known would move into the new lot, and the same carton would sit in two lots.',
    'lot_over_untracked_free' => 'Only :have free :product is lot-less — no more than that.',
    'qc_product_required' => 'Pick the product that was inspected.',
    'qc_needs_quantity' => 'How much was inspected?',
    'qc_already_decided' => 'This inspection already has a decision.',
    'qc_hold_needs_warehouse' => ':document has no warehouse, so there is nowhere to hold the rejected or quarantined goods. Set the warehouse on the paper, then decide.',
    'qc_unknown_result' => 'That is not a decision this system knows.',
    'qc_parts_must_add_up' => 'Accepted plus rejected must come to :total.',
    'qc_reason_missing' => 'The hold reason :code is missing from the master list, so the goods cannot be held.',
    'serial_not_tracked' => ':product does not keep a number for every piece. Tick it on the product first.',
    'serial_needs_numbers' => 'No numbers were given.',
    'serial_twice' => 'The number :no was given twice.',
    'serial_taken' => 'These numbers are already on the books: :no',
    'serial_unknown' => 'No piece carries the number :no.',
    'serial_already_out' => 'The piece :no has already gone out.',
    'serial_waiting_decision' => 'The piece :no came back and awaits a decision — check it and take it back into stock first.',
    'serial_not_returned' => 'The piece :no is not in the returned state — there is nothing to take back.',
    'serial_waiting_qc' => 'The piece :no is used stock or in repair — it cannot be sold before it passes QC.',
    'serial_not_in_qc' => 'The piece :no is not waiting for QC or repair — there is nothing to pass.',
    'imei_invalid' => ':no is not a valid IMEI — it needs 15 digits and the last digit did not match. Check the box or dial *#06#.',
    'grade_needed' => 'Choose an active grade for the used device.',
    'used_price_needed' => 'Give the used device its own selling price (above zero).',
    'used_warranty_days' => 'Shop warranty in days — 0 (none) to 3650.',
    'rma_problem_needed' => 'Write the problem — what is wrong with the phone.',
    'rma_future_date' => 'The date cannot be after today.',
    'rma_already_open' => ':no — this piece already has an open claim.',
    'rma_not_sold' => ':no — a claim opens only on a sold piece; this one is in the shop or already came back.',
    'rma_before_sale' => 'The claim date cannot be before the sale date.',
    'rma_sent_to_kind' => 'Choose where it went — supplier or service centre.',
    'rma_sent_to_name' => 'Write who it was sent to.',
    'rma_other_product' => ':no — a piece of another product; a replacement must be the same product.',
    'rma_replacement_not_in_stock' => ':no — not sellable in stock (sold, returned, in QC or in a claim).',
    'rma_wrong_step' => ':no — the claim is ":now"; it cannot go to ":to" from here.',
    'rma_date_before_step' => 'The date cannot be before the previous step.',
    'rma_piece_moved' => ':no — the piece is no longer in the claim; it was moved another way.',
    'rma_warehouse_needed' => 'Choose the warehouse that keeps the claim.',
    'serial_other_product' => 'The number :no belongs to another product — scan it on the right line.',
    'serial_other_warehouse' => 'The piece :no is not in this bill\'s warehouse — transfer it first.',
    'qc_dispose_needs_verdict' => 'Goods cannot be disposed of before the inspection has a verdict.',
    'qc_dispose_needs_qty' => 'How much to dispose of has to be a positive number.',
    'qc_dispose_needs_place' => 'This paper names no product or warehouse, so nothing can be taken off the shelf.',
    'qc_dispose_over' => 'This paper holds :held - no more than that can be disposed of.',
    // A counted lot's shortage — [[StockAdjustmentService::settle()]], 29 September 2026
    'lot_short_for_count' => 'Lot :lot now holds :held — the counted shortage of :short cannot be booked; goods left this lot after the count, count it again.',
    // An unshelved lot — [[Batch::floorBalance()]], 29 September 2026
    'chosen_lot_not_shelved' => ':waiting of lot :lot are not on the shelf yet — only :available are. Put the goods on the shelf first, then sell.',
    // ⭐ Audit G1, G2, G11, G14 — 4 October 2026
    'not_enough_available_to_sell' => 'Only :available of :product in :warehouse is available to sell — the rest is reserved for other orders, held, or on the way.',
    'chosen_lot_held' => ':held of lot :lot are held (inspection or another reason) — only :available can be sold. Pick another lot, or lower the quantity.',
    'release_needs_quantity' => 'How much to release has to be a positive number.',
    'release_not_from_here' => 'Goods held for ":reason" cannot be released from this screen — goods on the way are released when the transfer arrives or is cancelled, and rejected or damaged goods leave through a disposal or return paper.',
    'release_lot_not_this_product' => 'Lot :lot does not belong to this product.',
    'place_needs_lot' => ':product is kept by lot — say which lot is being placed.',
    'place_source_unknown' => 'Goods from this paper do not wait to be placed.',
    'free_short_beyond_spare' => 'The free goods of :product cannot go down by more than this - :spare is left beside what orders hold. Release the order first.',
    'too_many_labels' => 'At most :max labels in one print - choose fewer products or copies and print in parts.',
    'phone_unknown_reference' => 'This could not be found any more - fetch the list again. It may belong to another branch, or it has changed meanwhile.',
    'count_needs_another_approver' => 'You cannot approve your own count - someone else approves it.',
    'qc_needs_another_decider' => 'You cannot decide on your own inspection - someone else decides.',
];
