<?php

declare(strict_types=1);

/** Core strings, English. Every key here must also exist in lang/bn/core.php — rule 9. */
return [
    // ⓘ মাস্টারের ধরন বন্ধ বা চালু — ছুটির ধরন, নোটিশের ধরন
    'type_state' => ['close' => 'Close', 'open' => 'Open again'],
    // ⓘ যন্ত্রের ছোট নাম ([[Device]], কোরে, ৮ ডিসেম্বর ২০২৬)
    'device' => ['system' => 'Night job (system)', 'app' => 'UBOS app', 'browser' => 'Browser'],
    'band' => [
        'process' => 'Where the papers stand',
    ],

    'inactive_with_balance' => 'inactive · has a balance',

    'status' => [
        'draft' => 'Draft',
        'confirmed' => 'Confirmed',
        'cancelled' => 'Cancelled',
        'closed' => 'Closed',
        /* খসড়া নয় — কেউ পাঠিয়েছেন, সইয়ের অপেক্ষা (১৯ সেপ্টেম্বর ২০২৬) */
        'awaiting_approval' => 'Awaiting approval',
        /* চেকে দেওয়া পরিশোধের চেক ফেরত এসেছে — পরিশোধ আর গোনায় নেই (১৩ অক্টোবর ২০২৬) */
        'bounced' => 'Cheque bounced',
    ],

    /*
     * What a figure means — shown beside the figure itself.
     *
     * A number whose definition is hidden gets two readings from two
     * people. Whether "today's sales" counts drafts, and whether the
     * date is the paper's or the typist's, is exactly where two screens
     * once gave two answers.
     */
    'metric' => [
        'definition' => 'Counts :statuses documents · dated by :date · :scale decimal places · rounded :rounding',
        'by_transaction_date' => 'transaction date',
        'by_entry_date' => 'entry date',
        'round_per_row' => 'per row',
        'round_at_total' => 'once at the total',
    ],

    'drill' => [
        'unavailable' => ':type — the source document is no longer available',
        'view_source' => 'View source',
    ],

    'list_sort' => ['usual' => 'Usual order', 'by_column' => 'Sort by :name', 'newest' => 'Newest first', 'oldest' => 'Oldest first', 'amount_high' => 'Largest amount first', 'amount_low' => 'Smallest amount first',
        'name_az' => 'Name A → Z', 'name_za' => 'Name Z → A', 'code' => 'By code', 'due_soon' => 'Due soonest first', 'waiting_long' => 'Waiting longest first'],
    'source' => [
        'voucher' => 'Voucher',
        'sales_invoice' => 'Sales Invoice',
        'purchase_invoice' => 'Purchase Invoice',
        'receipt_voucher' => 'Receipt Voucher',
        'payment_voucher' => 'Payment Voucher',
        'expense_voucher' => 'Expense Voucher',
        'journal_voucher' => 'Journal Voucher',
        'contra_voucher' => 'Contra Voucher',
        'money_transfer' => 'Money Transfer',
        'cash_count' => 'Cash Count',
        'stock_adjustment' => 'Stock adjustment',
        'opening_stock' => 'Opening stock',
        'opening' => 'Opening balance',
        'delivery_order' => 'Delivery order',
        'production' => 'Production',
        'purchase_return_held' => 'Purchase return (held)',
        'customer' => 'Customer',
        'loan' => 'Loan',
        'loan_movement' => 'Loan Movement',
        'loan_instalment' => 'Loan Instalment',
        'product' => 'Product',
        'supplier' => 'Supplier',

        /*
         * The other 34 source names — 13 Sep 2026.
         *
         * Counted: the modules declare 48 sources in `drill_sources`, and
         * only 15 had a name here. For the rest `__()` returned the raw key
         * and the screen printed `core.source.cheque`.
         *
         * This was never only a search problem: the ledger drill-down has
         * been reading these keys all along (`DrillResolver:140`). The gap
         * is old; nobody had landed on one of those 33 until now.
         *
         * The words are the repo's own, taken from each module's `lang/en`
         * rather than invented here — otherwise one thing would have two
         * names on two screens. See lang/bn/core.php for the same note.
         */
        'account' => 'Account',
        'approval' => 'Approval',
        'cash_till' => 'Cash Till',
        'cheque' => 'Cheque',
        'collection' => 'Collection',
        'commission_claim' => 'Commission Claim',
        'currency' => 'Currency',
        'delivery_challan' => 'Delivery Challan',
        'department' => 'Department',
        'designation' => 'Designation',
        'employee' => 'Employee',
        'employment_type' => 'Employment Type',
        'location' => 'Area',
        'party_type' => 'Party Type',
        'payment_term' => 'Payment Term',
        'payroll_run' => 'Payroll Run',
        'final_settlement' => 'Final settlement',
        'gratuity_provision' => 'Gratuity provision',
        'wppf_provision' => 'Workers\' profit fund',
        'setting_change' => 'Key setting change',
        'person' => 'Person',
        'price_list' => 'Price List',
        'purchase_bill' => 'Purchase Bill',
        'purchase_order' => 'Purchase Order',
        'purchase_payment' => 'Purchase Payment',
        'purchase_receipt' => 'Purchase Receipt',
        'purchase_return' => 'Purchase Return',
        'reason_code' => 'Reason Code',
        'sales_order' => 'Sales Order',
        'sales_return' => 'Sales Return',
        'trade_in' => 'Buy-back',
        'service_job' => 'Service job',
        'sales_lead' => 'Lead',
        'sales_opportunity' => 'Deal',
        'crm_ticket' => 'Complaint',
        'trade_voucher' => 'Stock-free voucher',
        'damage_pass' => 'Damage pass',
        'sales_voucher' => 'Sales voucher',
        'purchase_voucher' => 'Purchase voucher',
        'shipment' => 'Shipment',
        'stock_transfer' => 'Stock Transfer',
        'tax' => 'VAT',
        'transfer_mode' => 'Transfer Mode',
        'unit' => 'Unit',
        'vehicle' => 'Vehicle',
        'vehicle_type' => 'Vehicle Type',
        'warehouse' => 'Warehouse',
        /*
         * ⚠️ বাকি ৩৪টা উৎসের নাম — ec, Core লাইন-নিরীক্ষা, ১৫ অক্টোবর ২০২৬।
         * ⓘ ১৩ সেপ্টেম্বরের পরে আসা উৎসগুলোর (উদ্ধৃতি, স্থায়ী সম্পদ, অর্থের কাগজ, লট…) নাম ছিল না, তাই খোঁজার ফলে
         * কাঁচা ইংরেজি স্লাগ (`sales_quotation · SQ-0012`) আর "নতুন …" কাজগুলো চুপচাপ বাদ। শব্দ মডিউলের নিজের lang থেকে।
         */
        'sales_quotation' => 'Sales quotation',
        'fixed_asset' => 'Fixed asset',
        'asset_event' => 'Asset event',
        'asset_transfer' => 'Asset transfer',
        'asset_capitalise' => 'Asset capitalisation',
        'asset_disposal' => 'Asset disposal',
        'asset_verification_line' => 'Asset count line',
        'depreciation' => 'Depreciation',
        'depreciation_run' => 'Depreciation run',
        'note' => 'Debit or credit note',
        'money_category' => 'Money category',
        'cost_center' => 'Cost centre',
        'year_close' => 'Year close',
        'withdrawal' => 'Withdrawal',
        'deposit' => 'Deposit',
        'deposit_movement' => 'Deposit movement',
        'capital_entry' => 'Capital entry',
        'bank_facility' => 'Bank facility',
        'hand_loan' => 'Hand loan',
        'hand_loan_movement' => 'Hand loan movement',
        'insurance_premium' => 'Insurance premium',
        'insurance_prepayment' => 'Insurance prepayment',
        'insurance_claim' => 'Insurance claim',
        'rental_contract' => 'Rental contract',
        'rental_adjustment' => 'Rental adjustment',
        'tenancy' => 'Tenancy',
        'expense_claim' => 'Expense claim',
        'sales_channel' => 'Sales channel',
        'sales_invoice_cancellation' => 'Invoice cancellation',
        'credit_profile' => 'Credit profile',
        'batch' => 'Lot',
        'brand' => 'Brand',
        'product_category' => 'Product category',
        'payment_method' => 'Payment method',
    ],

    'posting' => [
        'reversal_of' => 'Reversal of :document',
        'unbalanced' => 'Debit and credit do not match',
        'refused' => 'Could not post to the books — :reason',
        'nothing_to_post' => 'There are no lines to post.',
        'party_in_other_branch' => 'This party belongs to the ":branch" branch — its transactions cannot be written in ":here".',
        'both_sides' => 'Line :line carries both a debit and a credit — split it into two lines.',
        'zero_line' => 'Line :line is zero on both sides.',
        'too_large' => 'The amount on line :line is too large for the books — check the quantity and the rate. Nothing was written.',
        'already_posted' => 'This paper is already in the books — reverse it before posting again.',
        'nothing_to_reverse' => 'Nothing to reverse — this paper never reached the books.',
        'unbalanced_amounts' => 'Debit :debit and credit :credit do not match (difference :difference) — nothing was written.',
        'unknown_account' => 'Line :line points at an account that is not in this company — nothing was written.',
        'wrong_party' => 'Line :line: account :code does not hold this party — a party sits only on the account that keeps its balance.',
        'group_account' => 'Line :line: :code is a group — a group takes no entries of its own; pick one beneath it.',
        'inactive_account' => 'Line :line: account :code is inactive — activate it or pick another.',
        'no_year' => 'No financial year covers :date — open that year first.',
        'year_closed' => 'Financial year :name is closed — reopening it is an approved action, not a side effect of posting.',
        'party_on_money' => 'Line :line: :code is a money account — cash, bank and mobile money hold no party dues; put the party on its receivable or payable.',
    ],

    /*
     * Keyboard hints — shown under a list in ABOS's own look.
     *
     * The words are deliberately short: the row has to fit on one line,
     * and its job is to remind, not to explain.
     */
    'keys' => [
        'search' => 'Search',
        'new' => 'New',
        'row' => 'Row',
        'open' => 'Open',
    ],

    'list' => [
        // Row count in the totals bar — "124 rows"
        'rows' => ':count rows',
        'whole_total' => 'Total of the whole list',
    ],

    'menu' => [
        'dashboard' => 'Dashboard',
        'master' => 'Master',
        'transactions' => 'Transactions',
        'approval' => 'Approval',
        'reports' => 'Reports',
        'settings' => 'Settings',

        /* দলের ভেতরের ভাঁজ — এক নামে কয়েকটা পর্দা (১৯ সেপ্টেম্বর ২০২৬) */
        'vouchers' => 'Vouchers',
        'quotations' => 'Quotations',
        'sales_orders' => 'Orders',
        'delivery_orders' => 'Delivery Order (DO)', // ⭐ the owner, 2 Oct 2026
        'billing_documents' => 'Billing Documents',
        'delivery_processing' => 'Delivery Processing',
        'pricing' => 'Pricing',
        'direct_sale' => 'Direct sale', // ⭐ fold — counter, depot check, drafts (owner, 4 Oct 2026)
        'notice' => 'Notices',
        'control' => 'Books control',

        /* Finance's own folds — the owner's words, 20 Sep 2026. The six
           groups above are fixed in core, so these live inside one. */
        'overview' => 'Watch',
        'ownership' => 'Ownership',
        'liability' => 'What we owe',
        'savings' => 'Savings',
        'contracts' => 'Contracts',

        /* A dimmed row reads the same whether it means "not for you" or
           "not built yet" — only the words tell them apart (3 Sep 2026) */
        'coming_soon' => 'Coming soon',
    ],

    /* Sidebar sections — the level ABOVE a module. Not to be confused with
       `menu.*`, which is the six groups INSIDE one module. `top` carries no
       heading, so it has no key here. See lang/bn/core.php. */
    'nav_section' => [
        'finance' => 'Finance',
        'business' => 'Business',
        'people' => 'People & Governance',
        'system' => 'System',
    ],

    /* ⓘ জোড়া ধরনের শেষের শব্দ — "sales_invoice:reversal" ([[\App\Core\Support\SourceName]]) */
    'source_suffix' => [
        'reversal' => 'reversal',
        'cancel' => 'cancelled',
        'free' => 'free goods',
        'opening' => 'opening balance',
    ],

    'settings_group' => [
        // ⓘ পয়েন্টের নিয়ম (মালিক, ১৫ ডিসেম্বর ২০২৬)
        'points' => 'Reward points',
        'loss' => 'Expected loss rates (ECL)',
        'entry' => 'Entry rules',
        'model' => 'Copilot model',
        'risk' => 'Risk points',
        'bell' => 'Bell',
        'delivery' => 'Delivery',
        'quiet' => 'Quiet hours',
        'retention' => 'Retention',
        'party_roads' => 'Message roads',
        'party_auto' => 'Automatic sends',
        'print' => 'Printing',
        'report' => 'Reports',
        'limits' => 'Limits',
        'counter_features' => 'Counter features (by shop kind)',
        'location' => 'Location',
        'general' => 'General',
        'screens' => 'Screens',
        'day_close' => 'Day closing',
        'backup' => 'Backup',
        'beauty' => 'Beauty & wellness',
        'restaurant' => 'Restaurant',
        'service' => 'Service & repair',

        /* ⓘ core puts these three on every module — the menu switches */
        'module' => 'Module on/off',
        'group' => 'Menu folds',
        'item' => 'Menu rows',
        // ⓘ the phone's module switch — core puts it on every module ([[PhoneModules]])
        'mobile' => 'Mobile app',
        'invoice_info' => 'Set Your Invoice Information',
        'print_paper' => 'Paper size',
        // ⓘ Finance: who the owner is in the capital register
        'capital' => 'Capital',
        // POS weighed barcodes and device ports, Sales Intelligence morning mail (12 Dec 2026 — showed the raw key)
        'scale' => 'Weighed barcodes',
        'devices' => 'Devices (drawer, scale)',
        'mail' => 'Mail',
    ],

    'action' => [
        'copied' => 'Copied',
        'see_all' => 'See all',
        'refresh' => 'Refresh',
        'close' => 'Close',
        'create' => 'Create',
        'apply' => 'Apply',
        'discard' => 'Discard',
        'save' => 'Save',
        'edit' => 'Edit',
        'view' => 'View',
        'approve' => 'Approve',
        'print' => 'Print',
        'print_view' => 'Print view',
        'export' => 'Export',
        'share' => 'Share',
        'duplicate' => 'Duplicate',
        'history' => 'History',
        'help' => 'Help',
        'cancel' => 'Cancel',
        'delete' => 'Delete',
        'search' => 'Search',
        'show' => 'Show',
        'search_anything' => 'Search anything…',
        'search_everything' => 'Search anything: pages, customers, products, paper numbers…',
        'switch_language' => 'Switch language',
        'logout' => 'Log out',
        'more' => 'More',
        'fullscreen' => 'Full screen',
        'exit_fullscreen' => 'Exit full screen (Esc)',
    ],

    'attachment' => [
        'title' => 'Papers',
        'none' => 'No papers have been added to this document.',
        'upload' => 'Add a paper',
        'remove' => 'Remove',
        'uploaded' => 'The paper was added.',
        'removed' => 'The paper was removed.',
        'limit' => 'Up to 10 MB. Images, PDF, Excel are fine; programs are not.',
        'unknown_source' => 'Papers cannot be kept against this kind of document.',
        'refused' => 'The file was not accepted — :reason',
        // Slips — [[AttachmentEngine::SLIP]], 28 September 2026
        'slip' => 'Bank or bKash slip',
        'slip_hint' => 'Only a photo (JPG, PNG, WEBP — up to :image) or a PDF (up to :pdf).',
        'slip_too_big' => 'The slip is larger than :max — make it smaller or a PDF and try again.',
        'slip_wrong_kind' => 'Only a photo (JPG, PNG, WEBP) or a PDF can be a slip, and the file name must match what is inside.',
        // Per-kind limits, KB in the control panel — 20 November 2026 ([[NotASlip::text()]])
        'slip_too_big_image' => 'The photo is :size — the limit for a slip photo is :max. Make it smaller and try again.',
        'slip_too_big_pdf' => 'The PDF is :size — the limit for a slip PDF is :max. Make it smaller, or take a photo, and try again.',
        // The same slip came before — a warning, never a block ([[SeenBefore]])
        'slip_seen_before' => 'Careful — the same slip twice? This slip came before: :paper (:date). The paper was kept; check the bank statement that the money is not counted twice.',
        'slip_seen_open' => 'Open the earlier paper',
        'paper_claim' => 'deposit report no. :no',
        'paper_other' => 'another paper',
    ],

    'custom_field' => [
        'filter' => 'Filter',
        'title' => 'Your own fields',
        'subtitle' => 'Fields you need that the system does not ship with — on customers, products, suppliers.',
        'add' => 'New field',
        'none' => 'No fields of your own yet.',
        'entity' => 'On what',
        'key' => 'Key',
        'key_hint' => 'Lowercase letters and underscores (route_no). It cannot be changed later — changing it would orphan every value already written.',
        'label_bn' => 'Name (Bangla)',
        'label_en' => 'Name (English)',
        'type' => 'Type',
        'sort' => 'Order',
        'required' => 'Must be filled',
        'active' => 'Active',
        'options' => 'Choices',
        'options_hint' => 'One per line. Not commas — "Dhaka, North" can be a single choice.',
        'select_needs_options' => 'A choice field needs at least one choice, or it would open with nothing to pick.',
        'created' => 'The field was added.',
        'updated' => 'The field was updated.',
        'deactivated' => 'The field is off — everything already written to it stays.',
        'required_field' => ':label cannot be left empty.',
        'not_a_number' => ':label takes a number.',
        'not_a_date' => ':label takes a date.',
        'unknown_choice' => ':label has no such choice.',
        'unknown_entity' => 'Fields of your own cannot be put on this kind of record.',
        'types' => [
            'text' => 'Text',
            'number' => 'Number',
            'date' => 'Date',
            'boolean' => 'Yes / no',
            'select' => 'Choice',
        ],
    ],

    'dashboard' => [
        'across_the_business' => 'Across the business',
        'today' => 'Today',
        'this_month' => 'This month',
        'this_year' => 'This year',
        'against_last' => 'against last :day',
        // ⓘ দণ্ডের মাথার ছোট মান ([[Series::short()]], ৪ অক্টোবর ২০২৬)
        'chart_total' => 'Total',
        'short_thousand' => 'thousand',
        'short_lakh' => 'lakh',
        'short_crore' => 'crore',
        'taka' => 'Tk',
        // ⓘ মাস্টার তালিকার স্বাস্থ্য ([[MasterHealth]], ৪ অক্টোবর ২০২৬)
        'health_hint' => 'incomplete :missing · same phone/name :same · inactive :off',
        'oldest_is' => 'oldest is :days days old',
        'needs_doing' => 'Needs doing',
        'just_happened' => 'Just happened',
        // The zero rows fold into one line — "looked, nothing there"
        'nothing_pending' => 'Nothing pending on one other thing|Nothing pending on :count other things',
        'nothing_to_show' => 'Nothing to show here — the figures come from the modules you have permission to open.',
        'no_module_at_all' => 'No role has been given to you yet, so no module opens — ask your administrator to set one.',
        'role_lives_elsewhere' => 'You have no role in this company — your role is in :companies. Switch company from the top corner.',
        'foundation_ready' => 'The foundation is in place',
        'foundation_note' => 'Core engines, tenant scoping, approvals, attachments and both languages are working. Modules sit on top of this.',
    ],

    'accounting' => [
        'receivable' => 'Receivable',
        'payable' => 'Payable',
    ],
    'licence' => [
        'title' => 'Software licence',
        'missing' => 'No UBOS licence is installed on this server. Enter the activation code and the licence downloads itself.',
        'unreadable' => 'The licence could not be read. The file may be damaged — fetch it again with your code.',
        'forged' => 'The licence signature does not match. It was not issued for this software, or it has been altered.',
        'expired' => 'The licence ran out on :date. Everything works again once it is renewed — nothing has been lost.',
        'valid' => 'The licence is valid.',
        'buyer' => 'Issued to',
        'expires_on' => 'Valid until',
        'never_expires' => 'No expiry',
        'days_left' => ':days days left',
        'companies' => 'Companies allowed',
        'unlimited' => 'No limit',
        'edition' => 'Edition',
        'editions' => ['full' => 'Full UBOS', 'sales_intel' => 'Sales Intelligence only'],
        'edition_modules' => 'Chosen modules: :list',
        'still_open' => 'Your own books stay open even after expiry — backup and export always work. Unpaid means no new work, never your data held hostage.',
        'how_to_renew' => 'Contact your supplier to renew, then enter the new code below.',
    ],

    'screen_locked' => 'The screen is locked. Open it at the counter with your own PIN.',
    'counter' => [
        'mode' => 'Counter mode',
        'billing_by' => 'Billing: :name',
        'close' => 'Close',
        'saved' => ':no saved',
        'new_bill' => 'a new bill is open',
        'print' => 'Print',
        'view' => 'View',
        'open' => 'Open in counter mode',
    ],
    'brand' => [
        'developed_by' => 'Developed by Al-Amin Shuvo',
        // ⓘ আদির লাইভে লগইনের ট্যাবের নাম (মালিক, ১১ ডিসেম্বর ২০২৬)
        'adi_name' => 'Adi Corporation',
        'full_name' => 'A Business Operating System',
        'powered_by' => 'Powered by',
        // ⭐ সংস্করণ পুরো শব্দে — "v" নয় (মালিক, ২৬ নভেম্বর ২০২৬: "ভার্সন পুরাপুরি ডিটেলসে লিখবা")
        'version_word' => 'Version',
        'released' => 'Released',
        'updated' => 'Updated',
        /* Not translated: a company's name is its name. */
        'powered_by_name' => 'UNIVER BANGLADESH',

        /*
         * The rights line — footer, far left. Owner's instruction, 13 Sep 2026.
         *
         * The year is not in this string: it would go stale every January and
         * nobody would remember to change it. It comes from `now()->year`;
         * this key carries only the part that is actually translatable.
         */
        'rights' => 'All Rights Reserved.',
        /*
         * পণ্যের নাম — শুধু ABOS।
         *
         * ── কেন বদলাল (২ সেপ্টেম্বর ২০২৬) ───────────────────────────
         * এতদিন লেখা ছিল `ADI | ABOS`, আর সেটা পর্দায় তিন জায়গায়
         * দেখাত। মালিকের সিদ্ধান্ত: ADI কোথাও থাকবে না, শুধু ABOS —
         * পণ্যটা নিজের নামেই বিক্রি হবে।
         *
         * `house` ঘরটা রাখা হয়েছে, মুছে দেওয়া হয়নি: অনুপস্থিত চাবি
         * খুঁজতে গিয়ে পাতা ভাঙার চেয়ে একটা সঠিক মান রাখা ভালো।
         */
        'house' => 'UBOS Pro',
        'name' => 'UBOS Pro',
        /* Nor is a company's own slogan, for the same reason. */
        'powered_by_slogan' => 'Empowering Tomorrow',
    ],

    'appearance' => [
        // ⭐ My own colour (owner, 20 Dec 2026)
        'custom_box' => 'Colour brightness and depth',
        'custom_hue' => 'Colour strip',
        'custom_save' => 'Keep this colour',
        'custom_bad' => 'Give the colour as #rrggbb, e.g. #10b981.',
        'custom_low_contrast' => 'Button text is hard to read on this colour — buttons get a slightly deeper shade of it.',
        'look_row' => 'Look',
        'more_looks' => 'More looks…',
        'density' => 'List rows',
        'density_normal' => 'Normal',
        'density_compact' => 'Compact — more rows on a screen',
        'title' => 'Appearance',
        'subtitle' => 'Your own colour, theme and language — not a company setting',
        'ui' => 'How the ERP looks',
        'ui_note' => 'Whatever you pick here, the whole of UBOS becomes — every screen, every list. Not a colour change: five are exact copies of real ERPs, two are UBOS own designs.',
        'match_accent' => 'Use the colour this look was designed with',
        'accent' => 'Colour',
        'accent_note' => 'A fixed set rather than a free picker: each one has had its contrast checked, so no choice leaves a button unreadable.',
        'theme' => 'Theme',
        'theme_note' => 'Light or dark background.',
        'light' => 'Light',
        'dark' => 'Dark',
        'system' => 'Like the device',
        'colour' => 'Colour',
        'language' => 'Language',
        'saved' => 'Saved.',

        'band_shape' => 'Different arrangements',
        'band_shape_note' => 'These change where the menu, the bars and the lists sit — not just the colour.',
        'band_colour' => 'Same arrangement, different colour',
        'band_colour_note' => 'These lay the screen out the same way — the rail, the same row height. Only the colours differ.',
    ],

    'backup' => [
        'title' => 'Backups',
        'subtitle' => 'What is taken every night — when the last one was, where it sits, and how to bring it back',
        'newest' => 'Newest backup',
        'none_yet' => 'No backup yet',

        /* ⚠️ Called in three places and written in neither language, so
           live showed the raw key `core.backup.days_ago` where the number
           belongs — on the Home card and the backup tile (3 Sep 2026,
           caught by the HP's live check). */
        'days_ago' => ':days days ago',
        'take_now' => 'Take one now',
        'taken' => 'Backup taken — :name (:size).',
        'failed' => 'The backup could not be taken: :reason',
        'mirror' => 'Second destination',
        'no_mirror' => 'Not set',
        'no_mirror_how' => 'The books and the backups sit on one disk. Lose it and you lose both. Set ABOS_BACKUP_MIRROR in .env to another disk or drive.',
        'never_mirrored' => 'Set, but nothing has been copied',
        'how_it_runs' => 'How it runs',
        'every_night_at' => 'Every night at',
        'kept_for' => 'Kept for',
        'days' => '{1} :count day|[2,*] :count days',
        'folder' => 'Where they sit',
        'restore' => 'Bringing one back',
        'restore_note' => "Restoring wipes today's work, so there is no button for it. Run the command below on the server — and it is better done with someone beside you who knows what is happening.",
        'all_of_them' => 'All of them',
    ],

    'accent' => [
        /* ABOS own colour, taken from the logo. First in the list. */
        'univer' => 'Univer teal',
        'abos' => 'UBOS teal',
        'blue' => 'Blue',
        'teal' => 'Teal',
        'indigo' => 'Indigo',
        'violet' => 'Violet',
        'emerald' => 'Emerald',
        'emerald_glow' => 'Emerald',
        'royal_emerald' => 'Royal Emerald',
        'jade' => 'Jade',
        'royal_green' => 'Deep Royal Green',
        'mint' => 'Mint Fresh',
        'custom' => 'My own colour',
        'slate' => 'Slate',
        'pink' => 'Pink',
        'magenta' => 'Magenta',
        'amber' => 'Amber',
        'aubergine' => 'Aubergine',
        'brick' => 'Brick',
        'salesforce' => 'Lightning blue',
        'linear' => 'Linear indigo',
        'crimson' => 'Crimson',
        'material' => 'Material purple',
        'apple' => 'Apple blue',
        'fiori' => 'Fiori blue',
        'netsuite' => 'Suite blue',
        'fluent' => 'Fluent blue',
        /* The three frame colours (owner, 23 Nov 2026) */
        'white' => 'White',
        'redwood' => 'Redwood',
        'navy' => 'Navy',
    ],

    /* The names stay in English in both languages — they are identities,
       not labels. A colleague says "go to Apps" on the phone, and both
       ends need to hear the same word. */
    'ui' => [
        'area_switch' => 'Change area',
        'launcher' => 'Pick an app',
        'launcher_search' => 'Search apps…',
        'all_modules' => 'All modules',
        'all_modules_search' => 'Find a module — Bangla or English…',
        'all_modules_none' => 'No module by that name',
        'waiting_signature' => ':count waiting for approval',
        'classic' => 'Classic',
        'classic_blurb' => 'Menu across the top, striped rows, amber. The densest of the eight.',
        'tiles' => 'Tiles',
        'tiles_blurb' => 'A page of tiles, round buttons, cool blue.',
        'suite' => 'Suite',
        'suite_blurb' => 'Dense rows, narrow type — a lot on one screen.',
        'apps' => 'Apps',
        'apps_blurb' => 'Aubergine header, open lists, soft edges.',
        'dynamic' => 'Dynamic',
        'dynamic_blurb' => 'Command bar on top, dense grids, an office feel.',
        'redwood' => 'Redwood',
        'redwood_blurb' => 'Brick header, rounded cards, plenty of air.',
        'salesforce' => 'Salesforce',
        'salesforce_blurb' => 'Dark navy header, a white tab row beneath it, sharp 4px corners.',
        'linear' => 'Linear',
        'linear_blurb' => 'A near-black screen, one indigo, almost no chrome at all.',
        // Shown as "ABOS Smart" (owner, 20 Nov 2026) — the key `rose`, data-ui, CSS and saved choices are unchanged
        'rose' => 'UBOS Smart',
        'rose_blurb' => 'An UBOS original — a flat menu in the frame blue, the module list at its foot, a rounded work panel.',
        'navy' => 'UBOS',
        'navy_blurb' => 'An UBOS original — navy bar, white icon rail, module menu, breadcrumb.',
        'material' => 'Material',
        'material_blurb' => 'Like Google — a navigation rail on the left, clean calm screens, blue for the main action.',
        'material_more' => 'More',
        'material_current' => 'Current module',
        'material_pick' => 'Choose a module',
        'glass' => 'Liquid Glass',
        'glass_blurb' => 'Like Apple — clear glass over a wallpaper, blur to taste.',
        'blue' => 'Univer',
        'blue_blurb' => 'An UBOS original — a bright teal frame, white floating panels, clearly round corners.',
        'like' => 'Like :erp',
    ],

    'components' => [
        'title' => 'Components',
        'subtitle' => 'Every screen is built from these — one toolbar, one form, one table',
        'buttons' => 'Buttons',
        'badges' => 'Badges and status',
    ],

    'report' => [
        'filter_not_allowed' => ':filter — that choice is not on the list, or is outside what you may see. Pick from the list.',
        // Names of a report's own choice fields — in the right-hand panel ([[ReportChoices]])
        'choice' => [
            'hour' => 'Hour',
            'weekday' => 'Weekday',
            'trade_kind' => 'Kind',
            'kind' => 'Money channel',
            'reason' => 'Why it is not counted',
            'direction' => 'Direction',
            'status' => 'Status',
            'state' => 'State',
        ],
        'filters' => [
            'any' => 'All',
            'clear' => 'Clear filters',
            'warehouse_id' => 'Warehouse',
            'product_id' => 'Product',
            'brand_id' => 'Brand',
            'category_id' => 'Category',
            'location_id' => 'Area',
            'supplier_id' => 'Supplier',
            'customer_id' => 'Shop',
            'salesman_id' => 'Salesman',
            'biller_id' => 'Billed by',
            'person_id' => 'Person',
            'department_id' => 'Department',
            'employee_id' => 'Employee',
            'facility_id' => 'Bank loan',
            'rental_contract_id' => 'Rental contract',
            'batch_id' => 'Lot',
        ],
        'no_branch' => 'Head office / no branch',
        'branch_total' => 'Branch total',
        'section_total' => 'Subtotal',
        'more_in_branch' => 'This branch has :count more rows — choose the branch to see them all, page by page.',
        'grand_total' => 'Grand total',
        // The first and last columns of a report turned on its side ([[ReportExport::transposed()]])
        'figure' => 'Figure',
        'all' => 'All',
        // The rest after the largest few in a share chart ([[ReportChart]])
        'others' => 'Others',
        'contribution' => 'Share %',
        'change' => 'Change %',
        'compare_previous' => 'Same length before',
        'compare_last_year' => 'Same period last year',
        'compare' => 'Compare',
        'compare_none' => 'No comparison',
        'top' => 'Show top',
        'top_all' => 'All rows',
        'top_n' => 'Top :count',
        'showing_top' => 'Top :count of :total — the rest are not in this list',
        'new_in_period' => 'New',
        // ⭐ Drill-down: the screen reader's general words ([[ReportColumn::drillLabel()]]; 24 Oct 2026)
        'drill_open' => 'Open the details: :amount',
        // ⭐ শুরুর তারিখ ছাড়া গোটা ইতিহাস ([[ReportEngine::ALL_TIME]], মালিক, ৩ অক্টোবর ২০২৬)
        'all_time' => 'From the start to today',
    ],

    'trend' => [
        'daily' => 'By day',
        'weekly' => 'By week',
        'monthly' => 'By month',
        'quarterly' => 'By quarter',
        'yearly' => 'By year',
        'quarter' => 'Q:q :year',
    ],

    'export' => [
        'someone_gone' => 'A removed user',
        'mine' => 'My downloaded files',
        'lead' => 'Files of large lists are built here. You are notified when one is ready; a file is kept for :days days.',
        'ordered' => 'This list is large, so its file is being built in the background. You will be notified when it is ready — you can leave this page and carry on.',
        'none' => 'No files yet. A large list you download as CSV or Excel will appear here.',
        'get' => 'Download',
        'list_moved' => 'The list kept changing while this file was being built — a row may appear twice or be missing. Download it again at a quieter time.',
        'ready_title' => 'File ready: :list',
        'ready_body' => ':rows rows. Download it within :days days.',
        'failed_title' => 'File not built: :list',
        'col' => ['asked' => 'Asked at', 'list' => 'List', 'format' => 'Type', 'rows' => 'Rows', 'state' => 'Status', 'download' => 'File'],
        'state' => ['waiting' => 'Waiting', 'running' => 'Being built — :percent%', 'ready' => 'Ready — kept until :day'],
        'reason' => [
            'closed' => 'Not built — you may no longer see or download this list, or the page did not open.',
            'empty' => 'Not built — the list has no rows.',
            'broken' => 'Not built — it stopped partway. Please download it again.',
        ],
        'no_list_here' => 'This screen has no list to download right now — there is no table here, or the list is empty. Nothing was downloaded.',
    ],

    /*
     * ⚠️ Seven core keys were being asked for and written in neither
     * language (3 Sep 2026). The worst three are refusals — a switched-off
     * screen, and being denied a company or a branch. Exactly when someone
     * needs a reason, they were shown a raw key instead.
     *
     * Caught by the guard that also reads plain dotted keys; the earlier
     * one only counted namespaced ones, so these slipped through.
     */
    'message' => [
        'screen_switched_off' => 'This screen is switched off for your company.',
        'saved' => 'Saved.',
        'deleted' => 'Deleted.',
    ],

    'peek' => [
        'open_full' => 'Open the full page',
        'new_tab' => 'Open in a new tab',
        'close' => 'Close',
        'loading' => 'Loading…',
        'failed' => 'This could not be shown here — use the link above to open the full page.',
        'refused' => 'This paper cannot be opened here — you have no permission, it belongs to another company or branch, or it is gone.',
    ],

    // the list's bulk-action bar ([[bulk-bar.js]]; owner, 19 Nov 2026)
    'bulk' => [
        'count' => ':n selected',
        'all' => 'Select all on this page',
        // phase 2 — server-side bulk actions ([[BulkRun]], [[x-ui.bulk-form]])
        'pick' => 'Pick',
        'reason' => 'Reason for cancelling',
        'action' => [
            'submit' => 'Send for approval',
            'cancel' => 'Cancel drafts',
            'approve' => 'Approve',
            'print' => 'Print',
            'export' => 'Excel',
        ],
        'confirm' => [
            'submit' => 'Send the picked drafts for approval?',
            'cancel' => 'Cancel the picked drafts?',
            'approve' => 'Approve the picked papers?',
        ],
        'done' => [
            'submit' => 'sent',
            'cancel' => 'cancelled',
            'approve' => 'approved',
            'activate' => 'switched on',
            'deactivate' => 'switched off',
        ],
        'result' => ':done :action · :skipped skipped',
        'skipped_why' => 'Skipped:',
        'why' => [
            'not_found' => 'not found — another branch or company, or gone',
            'not_allowed' => 'you have no permission for this',
            'not_draft' => 'not a draft',
            'not_waiting' => 'not waiting for approval',
            'already_waiting' => 'already waiting for approval',
            'own_paper' => 'your own paper — another person approves it',
            'all_branches' => 'all-branches view is read-only — pick one branch',
            'refused' => 'could not be done — open it and try one by one',
            'no_reason' => 'a reason is needed to cancel',
            'unchanged' => 'already in that state',
            'money' => 'money moves — approve it on its own',
            'multi_step' => 'more than one approval step — approve it on its own',
            'no_limit' => 'no approval limit is set for you',
            'over_limit' => 'over your approval limit',
        ],
    ],
    // the chart board ([[dashboard/viz-board]]; owner, 20 Nov 2026)
    'viz' => [
        'empty' => 'Nothing in this period.',
        'details' => 'Details',
        // the own looks' board: figures four to a card, charts past the twelfth below (owner, 7 Dec 2026)
        'glance' => 'At a glance',
        'more_charts' => 'More charts',
        'today' => 'Today',
        'weekdays' => ['Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri'],
    ],
    'table' => [
        'range' => ':from - :to of :total',
        'page_total' => 'This page',
        // ⭐ Grand total and View — on every list (owner, 1 Oct 2026; [[x-ui.table]])
        'grand_total' => 'Grand total',
        'view' => 'View',
        'title_field' => 'Title',
        'code' => 'Code',
        'name' => 'Name',
        'type' => 'Type',
        'size' => 'Size',
        'description' => 'Description',
        'status' => 'Status',
        'actions' => 'Actions',
        'action_menu' => 'Actions',
        'more_fields' => '{1} :count more detail|[2,*] :count more details',
        'fewer_fields' => 'Show less',
        'remarks' => 'Remarks',
        'serial' => 'SL#',
        'date' => 'Date',
        'from_date' => 'From date',
        'to_date' => 'To date',
        'document' => 'Document',
        'party' => 'Party',
        'debit' => 'Debit',
        'credit' => 'Credit',
        'balance' => 'Balance',
        'narration' => 'Narration',
    ],

    'print' => [
        'history_title' => 'Who took this paper out, and when',
        'history_of' => 'Document :no — printed, downloaded and sent',
        'history_when' => 'When',
        'history_how' => 'How',
        'history_who' => 'Who',
        'history_paper' => 'Paper',
        'history_from' => 'From',
        'history_customer' => 'The customer',
        'history_empty' => 'This paper has never been taken out.',
        'way_printed' => 'Printed',
        'way_downloaded' => 'Downloaded as a file',
        'way_shared' => 'Sent to the customer',
        'way_opened' => 'Opened by the customer',
        'live_links' => 'Secret links still live',
        'live_links_hint' => 'These links still open the paper. If one went to the wrong person, stop it now.',
        'days_left' => ':n days left',
        'revoke_link' => 'Revoke the link',
        'link_revoked' => 'The link is revoked — it opens nothing now',
        'as_file' => 'Download PDF',
        'open_print' => 'Print the receipt',
        'preparing' => 'Preparing the print…',
        // ⭐ Paper language (checklist ভা-১৬)
        'paper_language' => 'Paper language',
        'paper_language_company' => 'Company language',
        'lang_party' => "Party's language",
        'lang_bn' => 'বাংলা',
        'lang_en' => 'English',
        'lang_both' => 'Both languages',
        'scale' => 'Scale %',
        'scale_auto' => 'Auto',
        'send_to_customer' => 'Send to customer',
        'printed_times' => 'printed :n×',
        'downloaded_times' => 'downloaded :n×',
        'sent_times' => 'sent :n×',
        'opened_times' => 'opened :n×',
        'link_ready' => 'Link ready — good for 30 days',
        'copy_link' => 'Copy link',
        'whatsapp' => 'Send on WhatsApp',
        'wa_phone' => "Party's WhatsApp number",
        'wa_phone_missing' => 'The party has no mobile number on file — type it here',
        'wa_template' => 'Message',
        'wa_language' => 'Language',
        'wa_bn' => 'বাংলা',
        'wa_en' => 'English',
        'wa_preview' => 'What will go',
        'wa_no_template' => 'No active message for this paper — add one in the control panel under "Party messages — texts"',
        'wa_template_gone' => 'That message is no longer active — pick another',
        'wa_phone_bad' => 'That is not a recognisable mobile number — type 01XXXXXXXXX or include the country code',
        'sms_phone_bad' => 'SMS goes only to Bangladesh mobiles (01XXXXXXXXX) — the office SIM does not send abroad',
        'sub_total' => 'Sub total',
        'free_qty' => 'Free',
        'column' => [
            'sl' => '#',
            'code' => 'Code',
            'name' => 'Item',
            'unit' => 'UOM',
            'qty' => 'Qty',
            'free' => 'Free',
            'rate' => 'Rate',
            'amount' => 'Amount',
        ],

        'sample' => [
            'title' => [
                'invoice' => 'Sales Invoice (sample)',
                'pos' => 'Counter Receipt (sample)',
                'challan' => 'Delivery Challan (sample)',
                'order' => 'Sales Order (sample)',
                'receipt' => 'Money Receipt (sample)',
                'voucher' => 'Voucher (sample)',
            ],
            'meta' => [
                'no' => 'No.',
                'date' => 'Date',
                'party' => 'Customer',
                'branch' => 'Branch',
            ],
            'party' => 'Sample Traders',
            'branch' => 'Sample Branch',
            'item' => 'Sample item',
            'unit' => 'pcs',
            'note' => 'A line note shows up here',
            'narration' => 'This paper is a sample - not a real document',
            'words' => 'Eleven thousand taka only',
            'total' => [
                'sub' => 'Sub total',
                'discount' => 'Discount',
                'net' => 'Net payable',
            ],
            'sign' => [
                'receiver' => 'Received by',
                'issuer' => 'For the company',
            ],
            'method' => [
                'cash' => 'Cash',
                'bank' => 'Bank',
            ],
            'account' => [
                'cash' => 'Cash in hand',
                'sales' => 'Sales',
            ],
        ],

        'format' => [
            'standard' => 'Standard',
            'distributor' => 'Distributor - bands and payments',
            'distributor_lite' => 'Distributor - without payments',
            'boxed' => 'Boxed grid',
            'clean' => 'No rules',
            'compact' => 'Compact',
            'compact_coded' => 'Compact with codes',
            'letterhead' => 'Pre-printed letterhead',
            'letterhead_boxed' => 'Letterhead, boxed grid',
            'letterhead_coded' => 'Letterhead with codes',
            'striped' => 'Striped rows',
            'wholesale' => 'Wholesale - everything',
            'roomy' => 'Roomy - larger type',
            'no_price' => 'Without prices',
        ],

        'part' => [
            'logo' => 'Logo',
            'company_name' => 'Company name',
            'address' => 'Address',
            'phone' => 'Phone',
            'bin' => 'BIN',
            'title' => 'Document title',
            'meta' => 'Header fields',
            'band' => 'Band sub-totals',
            // The owner's one switch, 23 September 2026 — four things together.
            'prices' => 'Prices (rate, amount, totals, in words)',
            'totals' => 'Money rows',
            'words' => 'Amount in words',
            'paid_table' => 'Payments received',
            'narration' => 'Narration',
            'signatures' => 'Signature boxes',
            'printed_at' => 'Printed when, by whom',
            'vendor_line' => 'Footer hotline',
        ],

        'paper' => [
            'a4' => 'A4',
            'a5' => 'A5',
            '80_mm' => '80 mm (thermal)',
            '58_mm' => '58 mm (thermal)',
            'roll' => ':mm mm roll (thermal)',
            'label_size' => ':w × :h mm sticker',
        ],
        'document_no' => 'No.',
        'date' => 'Date',
        'party' => 'Party',
        'account' => 'Account',
        'total' => 'Total',

        /* ⓘ কারণসহ lang/bn/core.php-তে — আদায়ের ছকের মাথায় কাঁচা চাবি ছাপা হত। */
        'serial' => '#',
        'narration' => 'Narration',
        'in_words' => 'In words',
        'phone' => 'Phone',
        'bin' => 'BIN',
        'printed_at' => 'Printed',

        /*
         * ⚠️ Change it here AND in bn/core.php.
         *
         * ⛔ The old note here said each language keeps "its own digits".
         * The owner settled it the other way on 22 September 2026: the
         * number is written in English digits in both, because nothing in
         * the product renders a figure in Bengali digits — money, dates,
         * quantities and document numbers all print in English — so a
         * Bengali hotline was the only exception on the whole page, and a
         * number you have to dial is the worst place for one.
         */
        'vendor_line' => 'Powered by UNIVER BANGLADESH',
        'hotline' => 'Hotline 01911048185',
        'prepared_by' => 'Prepared by',
        'approved_by' => 'Approved by',
        'received_by' => 'Received by',
        'item' => 'Item',
        'unit' => 'UOM',
        'qty' => 'Qty',
        'rate' => 'Rate',
        'amount' => 'Amount',
        'minus' => 'Minus',
        'subtotal' => 'Subtotal',
        'discount' => 'Discount',
        'tax' => 'VAT',
        'delivered_by' => 'Delivered by',
        'driver' => 'Driver\'s signature',
        'gate_officer' => 'Security officer',
        'storekeeper' => 'Storekeeper',
        'customer_copy' => 'Customer copy',
        'office_copy' => 'Office copy',
        'draft_notice' => 'DRAFT — this is not a final bill',
        'no_price_notice' => 'Prices are not shown on this document',

        // Second and later prints of the same paper
        'duplicate_notice' => 'DUPLICATE — Print No. :n',

        // A cancelled paper looks exactly like a valid one; the line is the only difference
        'cancelled_notice' => 'CANCELLED — this document has been cancelled and is not valid',

        /*
         * জলছাপের লেখাটা আলাদা, আর ছোট -- ইচ্ছাকৃত।
         *
         * উপরের বাক্সে পুরো বাক্যটা যায় ("এই কাগজটি বাতিল করা হয়েছে,
         * এর কোনো মূল্য নেই")। জলছাপ কোনাকুনি গোটা পাতা জুড়ে বসে, তাই
         * সেখানে লম্বা বাক্য দিলে অক্ষরগুলো এত ছোট হত যে কিছুই পড়া
         * যেত না -- আর পড়া না গেলে জলছাপের কোনো মানে নেই।
         */
        'cancelled_watermark' => 'CANCELLED',
        // ⛔ খসড়া টাকার রসিদ — টাকা এখনো খাতায় ওঠেনি (অডিট, ৬ অক্টোবর ২০২৬; [[SalesPrintController::pdf()]])
        'draft_receipt_notice' => 'DRAFT — this is not a final receipt; the money is not in the books yet',
        'draft_paper_notice' => 'DRAFT — this is not a final paper; do not release goods or money on it',
        'paper_not_a_size' => 'Give one paper size — for example a4, a5 or 80mm.',
        'tax_included' => 'VAT (included in the price, not added again)',
        'draft_watermark' => 'DRAFT',
        'print' => 'Print',
        'choose_paper' => 'Choose paper',
        'show_vendor_credit' => 'Show "Powered by UNIVER BANGLADESH" and the hotline on printouts',
    ],

    /*
     * How a role's name is written on screen — and this is the only map.
     *
     * The key was not renamed when `owner` became `super_admin`, and the
     * result was visible at once: the topbar printed the key itself,
     * `core.role.super_admin`, because `__()` returns the key when there
     * is no translation. Fixing it, a *second* map was briefly created
     * in the SystemAdmin module before it was noticed this one already
     * existed; two sources mean one of them goes stale. Every reader now
     * comes here, through App\Core\Support\RoleLabel.
     */
    'search' => [
        // ⓘ উপরের খোঁজায় মডিউলের নাম — সরাসরি তার প্রথম পাতায় (২৪ অক্টোবর ২০২৬)
        'module' => 'Module',
        'type_to_find' => 'Type what you are looking for — a name, a number or a code.',
        'nothing_found' => 'Nothing found.',
        'recent' => 'Recent papers',
        'actions' => 'Suggested actions',
        'new_paper' => 'New :paper',
    ],

    'role' => [
        'super_admin' => 'Super Admin',
        'business_admin' => 'Admin',
        'accountant' => 'Accountant',
        'salesman' => 'Salesman',
        'Copilot user' => 'Copilot user',

        /* ⓘ মডিউলের রোল-ছাঁচ — ইংরেজিতে নামটাই, বাংলা ফাইলের জোড়া (BothLanguagesSayTheSameThingTest) */
        'Accountant' => 'Accountant',
        'Manager' => 'Manager',
        'Counter' => 'Counter',
        'Field Sales' => 'Field Sales',
        'Warehouse' => 'Warehouse',
        'HR' => 'HR',
        'Auditor' => 'Auditor',
        'Security Watch' => 'Security Watch',
        'Backup Watcher' => 'Backup Watcher',
        'Backup Operator' => 'Backup Operator',
        'Kitchen' => 'Kitchen',
        'Production Operator' => 'Production Operator',
        'User Admin' => 'User Admin',
        'Settings Keeper' => 'Settings Keeper',
        'Notification Watcher' => 'Notification Watcher',
        'Notification Manager' => 'Notification Manager',
        'Notification Analyst' => 'Notification Analyst',
        'Notification Writer' => 'Notification Writer',
        'SR' => 'SR (Sales Representative)',
        'ASM' => 'ASM (Area Sales Manager)',
        'RSM' => 'RSM (Regional Sales Manager)',
        'DSM' => 'DSM (Divisional Sales Manager)',
        'Commerce Manager' => 'Commerce Manager',
        'Commerce Staff' => 'Commerce Staff',
        'Service Desk' => 'Service Desk',
        'Technician' => 'Technician',
        // the business kinds' own roles (config/business_kinds.php 'made_roles')
        'Waiter' => 'Waiter',
        'Beauty Manager' => 'Beauty Manager',
        'Beauty Reception' => 'Beauty Reception',
        'Stylist / Therapist' => 'Stylist / Therapist',
        'Franchise Admin' => 'Franchise Admin',
        'Beauty Auditor' => 'Beauty Auditor',
        'Delivery' => 'Delivery',
    ],

    /*
     * সক্রিয় / নিষ্ক্রিয় — এক জায়গায়, প্রতিটা মডিউলে আলাদা নয়।
     *
     * গ্রাহক, সরবরাহকারী, পণ্য, গুদাম — সবার জন্য একই দুইটা শব্দ। আগে
     * প্রতিটা মডিউল নিজের লেখা রাখত, আর একদিন একটায় "বন্ধ" আর অন্যটায়
     * "নিষ্ক্রিয়" লেখা থাকত, অথচ জিনিসটা এক।
     */
    'state' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
    ],

    'create' => [
        // ⭐ "+"-এর নিচের অংশ — বাকি সব তৈরির পাতা ([[EveryCreate]], ৩১ ডিসেম্বর ২০২৬)
        'everything' => 'Everything you can create',
        'find' => 'Type what to create',
        'none_found' => 'Nothing by that name',
        'not_loaded' => 'The list could not be loaded — press again.',
        'nothing_yet' => 'Nothing to create yet — the modules that make records are not installed.',

        /*
         * The ＋ menu rows — singular, not the name of a list.
         *
         * Menu labels are plural ("Invoices") because they lead to a list.
         * One thing gets *made* from here, so the name is one thing.
         */
        'direct_sale' => 'Direct sale',
        'group' => ['sales' => 'Sales', 'purchase' => 'Purchase', 'inventory' => 'Inventory', 'accounts' => 'Accounts'],
        'sales_order' => 'Sales order',
        'invoice' => 'Sales invoice',
        'collection' => 'Collection',
        'purchase_order' => 'Purchase order',
        'purchase_bill' => 'Purchase bill',
        'payment' => 'Payment',
        'voucher' => 'Voucher',
        'customer' => 'Customer',
        'supplier' => 'Supplier',
        'product' => 'Product',
        'challan' => 'Delivery challan',
        'goods_receipt' => 'Goods receipt',
        'sales_return' => 'Sales return',
        'purchase_return' => 'Purchase return',
        'stock_adjust' => 'Stock adjustment',
        'stock_transfer' => 'Stock transfer',
        'repair_job' => 'Repair job',

        /*
         * কোডের ঘরে যা লেখা থাকে, আর তার নিচের ছোট লাইনটা।
         *
         * ঘরটা ফাঁকা রাখা যায় বলেই এই দুইটা দরকার: placeholder না থাকলে
         * ব্যবহারকারী ভাবতেন কিছু একটা লিখতেই হবে, আর hint না থাকলে
         * ফাঁকা রেখে সেভ করার পর কোডটা কোথা থেকে এল তা রহস্যই থাকত।
         */
        'code_auto' => 'Assigned automatically',
        'code_auto_hint' => 'Leave it empty and one will be given. Type one only to keep a code from your old books.',
    ],
    'notice' => [
        // ⭐ সতর্কবাণীর ফিতা ([[shell.notice-banner]], ওয়েবের মান ধাপ ২)
        'details' => 'Details',
        'close' => 'Close',
        'more_in_bell' => ':count more notices in the bell',
        // ⭐ নিচের চলন্ত ঘোষণা ([[shell.statusbar]], মালিক, ২১ অক্টোবর ২০২৬)
        'ticker_label' => 'Announcements',
        'ticker_pause' => 'Pause announcements',
        'ticker_play' => 'Play announcements',
        'ticker_quiet' => 'No urgent notice today, all is well',
        'awaiting_mine' => 'Waiting for your approval',
        'approvals_waiting' => 'Approvals, :count waiting',
        'signed_unposted' => 'Approved, not posted',
        'approvals_later' => 'Approvals — the screen arrives with the module that raises them.',
        'title' => 'Needs attention',
        'none' => 'Nothing needs attention.',
        'backup_no_mirror' => 'Backups and the books sit on one disk — lose it and you lose both. Set a second destination.',
        'backup_offsite_stale' => 'The outside copy has stopped — the last one is :hours hours old, the limit is :limit. Check that the office computer is on.',
        'backup_mirror_stale' => 'Nothing has reached the second destination for two days — the copy has stopped.',
        'expiring_batches' => '{1} One lot expires within :days days|[2,*] :count lots expire within :days days',
        'backup_stale' => 'No backup for over two days — nothing could be recovered if the disk fails.',
        'awaiting_decision' => '{1} 1 waiting for an approval|[2,*] :count waiting for approvals',

        // The screen is switched off in Control Panel, so knowing the address does not open it
        'screen_switched_off' => 'This screen is switched off for this company. To turn it on: System Management → Control Panel.',
        /*
         * ⓘ The notice's own life — 23 September 2026.
         *
         * ⚠️ The keys are the enum values verbatim; if the two ever drift,
         * `__()` quietly prints the key itself.
         */
        'status' => [
            'draft' => 'Draft',
            'submitted' => 'Submitted',
            'under_review' => 'Under review',
            'approved' => 'Approved',
            'scheduled' => 'Scheduled',
            'published' => 'Published',
            'expired' => 'Expired',
            'archived' => 'Archived',
            'rejected' => 'Sent back',
            'cancelled' => 'Cancelled',
            'suspended' => 'Suspended',
            'recalled' => 'Recalled',
        ],
        'priority' => [
            'low' => 'Low',
            'normal' => 'Normal',
            'important' => 'Important',
            'high' => 'High',
            'critical' => 'Critical',
            'emergency' => 'Emergency',
        ],
        'doc_type' => 'Notice',
        'published_does_not_delete' => ':no has been published — people have read it, so it cannot be deleted. Recall it, expire it, or archive it.',
        'pushed_aside' => 'The notice has been taken off your bar — it is still on the notice board.',
        'cannot_push_aside' => 'This notice cannot be dismissed — it is critical.',
        'dismiss' => 'Dismiss',
        'creator_cannot_approve' => 'You wrote :no, so you cannot approve it — a critical notice needs a second pair of eyes.',
        'no_signature_wanted' => 'This notice does not ask for an acknowledgement.',
        'not_yours_to_sign' => 'This notice is not aimed at you.',
        'not_live_to_sign' => 'This notice is not published right now — only a published notice can be acknowledged.',
        'signed' => 'Acknowledged — who acknowledged and when is on the record.',
        'analytics_title' => 'Notice figures',
        'waiting_on_signatures' => 'Still waiting on acknowledgements',
        'everyone_signed' => 'Every notice that asked for an acknowledgement has one.',
        'priority_label' => 'Priority',
        'read_count' => 'Read',
        'signed_count' => 'Acknowledged',
        'sign_rate' => 'Rate',
        'summary_label' => 'Summary (this is what the bar and the list show)',
        'your_standing' => 'Where you stand',
        'sign_it' => 'I have read and I agree',
        'standing' => [
            'unread' => 'Unread',
            'read' => 'Read',
            'acknowledged' => 'Acknowledged',
            'overdue' => 'Overdue',
            'escalated' => 'Escalated',
        ],
        'templates_title' => 'Notice templates',
        'template_new' => 'New template',
        'template_saved' => 'The template has been saved.',
        'template_removed' => 'The template has been removed.',
        'no_templates' => 'No templates have been made yet.',
        'body_label' => 'Notice text',
        'started_from_template' => 'Started from the template — now set the dates and who it is for.',
        'use_template' => 'Write from this',
        'recalled_done' => 'The notice has been recalled — it stays on the record and leaves the bar.',
        'archived_done' => 'The notice has been archived.',
        'restored_done' => 'The notice is back as a draft — it needs approving and publishing again.',
        'recall_action' => 'Recall',
        'archive_action' => 'Archive',
        'restore_action' => 'Bring back',
        'why_label' => 'Why',
        'unread_widget' => 'Unread notices',
        'to_sign_widget' => 'Waiting on your acknowledgement',
        'report_register' => 'Notice register',
        'report_signatures' => 'Acknowledgement report',
        'author_label' => 'Written by',
        'published_at_label' => 'Published',
        'expires_at_label' => 'Expires',
        'deadline_label' => 'Acknowledge by',
        'categories_title' => 'Notice kinds',
        'category_new' => 'New kind',
        'category_saved' => 'The kind has been saved.',
        'no_categories' => 'No kinds have been made yet.',
        'needs_approval' => 'Needs an approval',
        'only_archived_restores' => ':no is not archived, so there is nothing to bring back.',
        'category_label' => 'Kind',
        'cannot_go_there' => ':no is ":from" — it cannot go from there to ":to".',
        'reject_needs_reason' => 'Say why it is going back — in six months this line is the only answer there will be.',
        'recall_needs_reason' => 'Say why it is being recalled — people have already read it.',
        'schedule_in_the_past' => 'A notice cannot be scheduled for a time that has passed.',

    ],

    'import' => [
        'error_file' => 'Download the rows with problems (with the reason) to fix and send again',
        'title' => 'Bring in from the old books',
        'note' => 'Download the template, fill it in and send it back. You will see which rows are usable before anything is saved.',
        'what' => 'What to bring in',
        'file' => 'CSV or Excel (.xlsx) file',
        'template' => 'Template',
        'check' => 'Check first',
        'commit' => 'Bring them in',
        'line' => 'Row',
        'problem' => 'Problem',
        'ok_rows' => '{0} No usable rows|{1} 1 usable row|[2,*] :count usable rows',
        'bad_rows' => '{0} No rows with problems|{1} 1 row has a problem|[2,*] :count rows have problems',
        'imported' => '{0} Nothing was brought in|{1} 1 row brought in|[2,*] :count rows brought in',
        'truncated' => 'The file has more than :max rows — the rest were not read. Split it and send again.',
        'empty_file' => 'The file is empty.',
        'missing_column' => ':column is empty.',
        'not_a_number' => ':column is not a number.',
        'not_a_date' => ':column is not a date — use day/month/year.',
        'unknown_value' => 'Could not match ":value" in :column.',
        'nothing_to_import' => 'No usable rows, so nothing was saved.',
        'too_many_rows' => 'The file has more than :max rows - nothing was saved. Split it into parts and send them again.',
        'partial_warning' => 'Some rows did not load. Fix them and upload again — otherwise the import is incomplete.',
        'note_row' => 'This row is not read; you may delete it. Keep the IMEI column as Text — otherwise Excel turns the number into 3.57E+14 and loses the last digits. Several pieces: separate with commas; two IMEIs: IMEI1/IMEI2.',
        'xlsx_unreadable' => 'The Excel file could not be read. Save it again as .xlsx, or upload a CSV.',
        'xlsx_macro' => 'The file has macros — not accepted. Save it as a plain .xlsx without macros.',
        'xlsx_formula' => 'The file has formula cells — not accepted. Paste the formulas as values and upload again.',
        'from_excel' => 'Import from Excel',
        'prefill_filters' => 'Which rows in the sample',
        'prefill_all' => 'All',
        'prefill_download' => 'Download the sample with today\'s rows',
        'preview' => 'Before → after',
        'unchanged_rows' => '{1} 1 row has no change|[2,*] :count rows have no change',
        'hidden_rows' => ':count more changed rows are not shown here — they will be imported too.',
        'nothing_changed' => 'No row has a change.',
        'twice_in_file' => ':column ":value" is also on an earlier row of this file.',
        'refused_parties' => 'If any row is wrong nobody is added and no balance reaches the books — fix the wrong rows and upload the whole file again.',
    ],

    'yes' => 'Yes',
    'no' => 'No',

    'toolbar' => [
        'filter_names' => [
            'cancelled' => 'With cancelled',
            'inactive' => 'With inactive',
            'from' => 'From',
            'to' => 'To',
            'user' => 'User',
            'only' => 'Only',
        ],

        'add_filter' => '+ Filter',

        'remove_filter' => 'Remove this filter',
        'columns' => 'Columns',
        'columns_keep' => 'Keep these columns for everyone',
        'columns_note' => 'Untick them all and the table shows every column — an empty table helps nobody.',
        'download' => 'Download',
        'export' => 'Export',
        'export_csv' => 'CSV (opens in Excel)',
        'export_csv_note' => 'Every row of this filter, across all pages',
        'export_xlsx' => 'Excel (.xlsx)',
        'export_xlsx_note' => 'Every row of this filter, across all pages',
        'export_json' => 'JSON',
        'export_json_note' => 'For another system to read',
        'export_pdf' => 'PDF file',
        'export_pdf_note' => 'Every page, on the company pad — downloads as a file',
        'print_view_note' => 'Every page in a new tab — view, print or save',
        'share' => 'Share',
        'share_email' => 'Email',
        'share_copy' => 'Copy link',
        'share_copied' => 'Link copied',
        // ব্যবহারকারীর দেওয়া নমুনায় লেখা ছিল "Filter By", "Filter" নয়
        'filter' => 'Filter By',
        'sort_by' => 'Sort by',
        'view' => 'View',
        'view_list' => 'As a list',
        'view_grid' => 'As cards',
        'density' => 'Density',
        'refresh' => 'Refresh',
        // ⭐ টুলবারের "…" — কম-ব্যবহৃত বোতাম এক জায়গায় (নকশার পর্যালোচনা, ১ অক্টোবর ২০২৬)
        'more' => 'More',
        'group' => 'Group',
        'freeze' => 'Freeze',
    ],

    /* Saved views — a person's own filters, kept under a name. */
    'view' => [
        'views' => 'Views',
        'all_rows' => 'All rows',
        'save_current' => 'Save this view',
        'name_placeholder' => 'Name it — e.g. "Overdue, Mymensingh"',
        'set_as_default' => 'Open this screen with it',
        'is_default' => 'This one opens by default',
        'make_default' => 'Open this screen with it',
        'remove' => 'Delete this view',
        'confirm_remove' => 'Delete ":name". Its filters will no longer be saved.',
        'saved' => 'Saved ":name".',
        'default_set' => 'This screen will now open with ":name".',
        'removed' => 'Deleted ":name".',
        'unknown_screen' => 'There is no screen by that name.',
        'screen_needs_a_record' => 'This screen opens for one particular record, so it has no view to save.',
    ],

    'empty' => [
        'nothing_here' => 'Nothing here yet',
        'no_results' => 'Nothing matched that search',
        'filtered_hint' => 'Nothing here matches the search or filters. Clear them to see the whole list.',
        'clear_filters' => 'Clear filters and show all',
        'create' => 'Create new',
    ],

    'file' => [
        'choose' => 'Choose a file',
        'choose_many' => 'Choose files',
        'none' => 'No file chosen',
        'many' => ':count files chosen',
        // Drop box (tick-list #37, 25 Oct 2026)
        'drop' => 'or drop it here',
        'remove' => 'Remove',
        'wrong_type' => '“:name” is not a file type this box takes — choose another file.',
        'one_only' => 'This box takes one file — drop just one.',
    ],

    'status_bar' => [
        'operational' => 'Operational',
        'maintenance' => 'Maintenance',
        'incident' => 'Incident',
    ],

    // The trail's last part: "New" on a create page, the record's own number on an edit page, else "Edit" (tick-list #6, 25 Oct 2026)
    'crumb' => [
        'new' => 'New',
        'edit' => 'Edit',
    ],

    'a11y' => [
        'skip_to_content' => 'Skip to content',
        'module_navigation' => 'Switch module',
        'collapse_sidebar' => 'Collapse sidebar',
        'expand_sidebar' => 'Expand sidebar',
        'filter_menu' => 'Filter menu…',
        'filter_this_menu' => ':module · search…',
        'main_navigation' => 'Main navigation',
        // The path row — "Home / Module / Screen"
        'breadcrumb' => 'Where you are',
        'menu' => 'Menu',
        'home' => 'Home',
        'list_totals' => 'List totals',
    ],

    'company' => [
        'switch' => 'Switch company',
        'company' => 'Company',
        'branch' => 'Branch',
        'branch_order' => 'Order in lists',
        'branch_order_hint' => '1 comes first; leave empty for alphabetical order',
        'all_branches' => 'All branches',
        'branch_of' => 'Branch — :company',
        'stamped_with_branch' => 'Everything you enter is stamped with the branch you are in.',
        'branch_colour' => 'Colour of :branch',
        'colour_n' => 'Colour :n',

        /* ⚠️ Refusals. Without a reason people think the system is broken
           and call support — and a customer running this on their own
           server has nobody to call. */
        'no_access' => 'You do not have access to this company.',
        'branch_elsewhere' => 'That branch does not belong to your company.',
        'branch_not_yours' => 'You are not allowed to work in this branch. Ask an administrator to add it to your list.',
        'financial_year' => 'Financial year',
    ],

    /* Explains the mask on a hidden field, on hover. */
    'field' => [
        'hidden' => 'You do not have permission to see this field.',
    ],

    'form' => [
        'required' => 'required',
        'choose' => '— choose —',
        'optional' => 'optional',
        'cancel_needs_reason' => 'Nothing is cancelled without a reason — write why; six months on, this line is the only answer.',
        // Dates read day-month-year everywhere, never the browser's locale
        'date_hint' => 'dd-mm-yyyy',
        'pick_date' => 'Open calendar',

        /*
         * The answer to a double submit — 13 Sep 2026.
         *
         * The owner clicked Save twice on the capital form and 2,500,000
         * went in twice. Both sentences are deliberately calm and NOT in an
         * error tone: pressing a button twice is not a mistake, and on a
         * slow connection it is the normal thing to do. A red error would
         * make people think something broke and press a third time — which
         * is the illness being cured.
         */
        'already_saved' => 'This was already saved — that is what you are looking at.',

        /*
         * Must not say "nothing happened". The first request is still
         * running, so the place to look does not exist yet; the sentence
         * therefore confirms the save and leaves no room for doubt.
         */
        'still_saving' => 'Saved — give it a moment and check the list.',
    ],

    /*
     * A form lands in the branch it was opened in — RCV-0143, owner: "never in another branch" (ec, 19 Oct 2026;
     * [[KeepsAFormInItsOwnBranch]]). Every message names the branches, never ids.
     */
    'branch_pin' => [
        'moved' => 'The form was opened in :opened, the header now shows :current — stopped before it went to the wrong branch.',
        'submit_in' => 'Submit in :opened',
        'or_here' => 'To submit in :current instead, check the form below and save it again.',
        'files_again' => 'Attached files are not sent again — add them from the document page after it is saved.',
        'elsewhere' => 'The form was opened in another branch or company, the header now shows :current — stopped before it went to the wrong place. Check the form below and save it again.',
        'unstamped' => 'This form was opened before the update and was saved in :current. Check that this is the right branch; next time open the page afresh.',
        'unstamped_refused' => 'This form is from an older page — the branch it was opened in is unknown, so it was stopped. Check the form below and save it again.',
        'confirm_refused' => 'This button no longer works (already used, expired, or for another form) — nothing was saved. Check the form below and save it again.',
        'no_reach' => 'The :opened branch is no longer within your reach — nothing was saved there.',
        'confirm_failed' => 'Nothing was saved in :opened — the reason is below. To work in :opened, pick :opened in the header and submit again.',
        'saved_elsewhere' => 'Saved in :opened. To see it, pick :opened or All branches in the header.',
        'no_branch' => 'no branch',
    ],

    // All branches = view only; with one branch picked, forms say where they write (owner, 20 Nov 2026; [[AllBranchesView]])
    /* ⓘ খসড়া — [[form-draft.js]] */
    'draft' => [
        'found' => 'Unsaved writing from :time is kept on this computer.',
        'sent' => 'Save was pressed at :time but it did not go through — your writing is kept.',
        'unsure' => 'Save was pressed at :time — check the list first whether it was saved, then bring it back.',
        'restore' => 'Bring it back',
        'discard' => 'Delete',
        'missing' => ':n field(s) could not be filled back — add those lines again.',
        'close' => 'Close',
    ],

    'all_branches' => [
        'start_on' => 'on',
        'start_off' => 'off',
        'start_here' => 'Start in all branches at login',
        'banner' => 'All branches — view only. Pick one branch to write',
        'hint' => 'Pick one branch at the top to write',
        'bar' => 'You are viewing all branches together — nothing can be written here. Pick a branch to work in:',
        'refused' => 'Nothing can be written while all branches are shown — nothing was saved. Pick one branch at the top, then submit again.',
        'writing_in' => 'You are writing in :branch branch',
    ],

    // A paper waiting for approval is edited by no one — approve, send back for correction, or reject (owner, 20 Nov 2026; [[WaitingPaper]])
    'approval_hold' => [
        'hint' => 'Waiting for approval — send it back for correction to change it',
        'refused' => 'This paper is waiting for approval — no one can change it, nothing was saved. The approver approves, sends it back for correction, or rejects it.',
    ],

    // The owner wrote and approved a paper himself — a permanent mark (owner, 20 Nov 2026; [[OwnerSelfApproval]])
    'owner_self' => [
        'mark' => 'Written and approved by the same person (owner)',
        'mark_hint' => 'The person who wrote this paper also approved or posted it — the owner. Staff cannot do this; the mark cannot be removed.',
        'how_approved' => 'Approved',
        'how_posted' => 'Posted',
    ],

    'profile' => [
        'title' => 'My profile',
        'menu' => ':name — profile and settings',
        'language' => 'Language',
        'subtitle' => 'Your details, your photo and your password',
        'identity' => 'Identity',
        'name' => 'Name',
        'name_bn' => 'Name in Bengali',
        'name_bn_placeholder' => 'e.g. আল-আমিন শুভ',
        'name_bn_hint' => 'Shown everywhere when the language is Bengali; left empty, the name above.',
        'email' => 'Email',

        /*
         * Shown, never edited — both of them.
         *
         * The user ID is the one the support desk asks for, so it needs to
         * be readable and copyable; it is not a field anybody types into.
         * The designation comes from HR when the person has an employee
         * record (read-only); otherwise they set a temporary one here, and
         * with none set the role shows (owner, 13 Dec 2026).
         */
        'user_id' => 'User ID',
        'designation' => 'Designation',
        'designation_none' => 'Not set',
        'designation_en' => 'Designation — English',
        'designation_bn' => 'Designation — Bengali',
        'designation_from_hr' => 'Comes from your HR employee record — change it in HR.',
        'designation_from_group' => 'Comes from the group setting — one title in every company.',
        'designation_own_note' => 'You have no HR employee record, so you can set a temporary designation here. Left empty, your role shows under your name (now: :shown).',

        'login_id' => 'Login ID',
        'login_id_note' => 'Lowercase letters, digits, dot, underscore or hyphen — starting with a letter. You can log in with this instead of your email.',
        'email_no_mailer' => 'Email sending is switched off on this server, so no link can be sent. Ask your administrator to set it up.',
        'email_change_note' => 'The address changes only after you open the link we send to the new one. Until then your old address keeps working.',
        'email_change' => 'Change email',
        'email_new' => 'New email address',
        'email_same' => 'That is already your email address.',
        'email_sent' => 'A confirmation link was sent to :email. The address changes only after you open that link — until then your old one keeps working.',
        'email_pending' => 'Waiting for confirmation at :email.',
        'email_changed' => 'Your email address is now :email.',
        'email_link_dead' => 'That link is no longer valid. It may have expired — ask for a new one.',
        'email_taken_now' => 'That address now belongs to another account.',
        'email_mail_subject' => 'Confirm your new email address',
        'email_mail_greeting' => 'Hello :name,',
        'email_mail_line' => 'This address was given as the new email for an UBOS account. Open the link below to confirm it.',
        'email_mail_action' => 'Confirm this address',
        'email_mail_expiry' => 'The link works for :minutes minutes.',
        'email_mail_ignore' => 'If you did not ask for this, do nothing — nothing will change.',
        'email_warn_subject' => 'Someone asked to change your email address',
        'email_warn_line' => 'A request was made to move your UBOS account to :email.',
        'email_warn_ok' => 'If that was you, open the link sent to the new address. Nothing has changed yet.',
        'email_warn_not_you' => 'If that was not you, change your password now — someone may be using your account.',
        'contact' => 'Contact',
        'mobile' => 'Mobile',
        'mobile_alt' => 'Second mobile',
        'mobile_alt_note' => 'Optional — a number to try when the first one does not answer.',
        'address' => 'Address',

        'password' => 'Password',
        'password_note' => 'At least 8 characters (12 for a super admin), with letters and numbers.',
        'current_password' => 'Current password',
        'new_password' => 'New password',
        'confirm_password' => 'Type the new password again',
        'password_wrong' => 'That is not your current password.',
        'password_same' => 'The new password is the same as the old one.',
        'password_saved' => 'Password changed.',
        'counter_pin' => 'Counter PIN',
        'counter_pin_note' => 'Opening a shift, taking over a drawer and approving large amounts use this PIN. 4–6 digits; easy ones like 1111 or 1234 are refused.',
        'counter_pin_new' => 'New PIN',
        'counter_pin_confirm' => 'Repeat the PIN',
        'counter_pin_password' => 'Your password, to confirm',
        'counter_pin_saved' => 'Counter PIN set.',
        'counter_pin_is_set' => 'A PIN is set — a new one replaces it.',
        'counter_pin_not_set' => 'No PIN set yet.',

        'photo' => 'Photo',
        'photo_note' => 'JPG, PNG or WebP — up to :mb MB. The photo will be cropped square.',
        'upload_photo' => 'Upload photo',
        'change_photo' => 'Change photo',
        'remove_photo' => 'Remove photo',
        'upload_now' => 'Upload',
        'remove_confirm' => 'The photo will be removed. Continue?',
        'saved' => 'Saved.',
    ],

    'avatar' => [
        'not_an_image' => 'That file could not be opened as an image. Use JPG, PNG or WebP.',
        'too_large' => 'That photo is too large. Please use a smaller one.',
        // the phone's profile menu takes JPG and PNG only (a6, 20 Oct 2026)
        'phone_jpg_png_only' => 'Use a JPG or PNG photo.',
    ],

    // profile cover photo ([[CoverService]], 20 Nov 2026)
    'cover' => [
        'too_large' => 'That cover photo is too large. Please use one under 8 MB.',
        'not_an_image' => 'That file could not be opened as an image. Use JPG, PNG or WebP.',
        'jpg_png_only' => 'Use a JPG or PNG photo.',
        'saved' => 'Cover photo saved.',
        'removed' => 'Cover photo removed.',
        'change' => 'Change cover',
        'remove' => 'Remove cover',
    ],

    // "My phones" on the app's profile menu ([[MeDevicesController]])
    'devices' => [
        'android' => 'Android phone',
        'ios' => 'iPhone',
        'phone' => 'Phone',
    ],

    // ছবির ইঞ্জিন যা ছুঁড়তে পারে। ⚠️ `avatar.*` থেকে আলাদা রাখা হয়েছে,
    // কারণ এখন একই ইঞ্জিন প্রোফাইল ছবি ও সংযুক্তি — দুইটাই সামলায়।
    'image' => [
        'not_an_image' => 'That file could not be opened as an image. Use JPG, PNG or WebP.',
        'too_large_to_process' => 'That photo has too many pixels for the server to process. Please take it at a smaller camera size.',
        'logo_not_processed' => 'The logo could not be processed, and a file that size cannot be kept as it is. Please use an image under 2 MB.',
        'logo_unreadable' => 'The picture could not be read — the file is damaged, or is not really an image despite its name. The previous logo is unchanged; please use another PNG, JPG or WebP.',
    ],

    // ছবি তোলার পর্দা ([[components/shell/scanner]])
    'scan' => [
        'title_paper' => 'Straighten the page',
        'title_face' => 'Choose the part to keep',
        'found' => 'The four corners were found. Drag them if any is off.',
        'not_found' => 'Drag the four dots onto the corners of the page.',
        'corner' => 'Corner',
        'hint' => 'Put the four blue dots on the corners of the page.',
        'size' => 'Size',
        'apply' => 'Use this',
        'working' => 'Working…',
        'skip' => 'Skip',
        'look' => 'Page look',
        'looks' => ['clean' => 'Clean', 'colour' => 'Original colour', 'grey' => 'Grey', 'bw' => 'Black & white'],
    ],
    'count' => [
        'records' => ':count record|:count records',
    ],

    // মাস বন্ধ ও পেছনের তারিখের জানালা
    'period' => [
        'month_closed' => ':month has been closed (:reason). To enter anything dated in it, the month has to be reopened first.',
        'day_closed' => 'The books of :date were counted and closed by :who. A new or changed entry dated that day needs someone allowed to enter back-dated papers.',
        'no_reason' => 'no reason given',
        'too_far_back' => 'An entry cannot be dated more than :days days back. The earliest date allowed is :date.',
    ],

    // নকল ঠেকানো — একই পক্ষ দুইবার ঢোকা
    'duplicate' => [
        'phone_taken' => 'That phone number already belongs to :name (:code). Two rows for one party split their dues in half.',
        'name_matches' => 'A party with this name already exists — check before you go on.',
        'confirm_hint' => 'If this really is a different business, tick the box and save again.',
        'allow' => 'This is a different business',
    ],

    /*
     * A document held up by approval — what the user reads on screen.
     *
     * These are UI, not logs: the two lines have to say why nothing
     * happened and what to do next. The reason for a refusal travels with
     * the message, or the next step is a phone call.
     */
    'approval' => [
        'signed_paper_stuck_title' => ':no is approved but was not posted',
        'signed_paper_stuck_body' => 'Reason: :reason. Fix it, open the paper and press "Post".',
        'changed_while_posting' => 'The paper changed elsewhere while it was being confirmed — nothing was posted. Open it again, check it and confirm.',
        'changed_after_signing' => ':no changed after the approval was asked for — the approval is for the earlier paper, not this one. Nothing was posted; ask for a new approval.',
        'delegate_not_self' => 'You cannot delegate to yourself — that would open a path to approving your own request.',
        'delegate_bad_dates' => 'The end date cannot fall before the start date.',
        'second_hand' => 'Second approval',
        'no_second_signer' => 'Nobody can give the second approval — give someone these three keys: :keys',
        'awaiting' => 'This has gone for approval. It moves on once the approver decides.',
        'awaiting_because' => 'This has gone for approval — :reason. It moves on once the approver decides.',
        'rejected' => 'Approval was refused — :reason. Put that right, edit the document, and it can go again.',
    ],

    // বিজ্ঞপ্তি — একজনের জন্য একটা খবর
    'notify' => [
        'signed_unposted' => 'Approved, not yet posted',
        'title' => 'For you',
        'none' => 'Nothing new.',
        'mark_all' => 'Mark all read',
        'channel_test_title' => 'Test notification from UBOS',
        'channel_test_body' => 'Sent to check that this channel delivers. Nothing to do.',
        'push_title' => 'Push in this browser',
        'push_note' => 'Critical and high-priority notifications reach this browser even when UBOS is closed. The browser asks for permission.',
        'push_on' => 'Turn on',
        'push_off' => 'Turn off',
        'push_failed' => 'That did not work — check the browser permission, then try again.',
        'push_unsupported' => 'This browser does not support push.',
        'push_not_connected' => 'Web Push is not connected for this company.',
        'push_unknown_service' => 'This browser\'s push service is not one we know, so push could not be turned on.',
        // ⭐ Phase 3 — template variables, personal preferences, digests
        'var' => [
            'title' => 'Title', 'body' => 'Message', 'recipient' => 'Recipient\'s name', 'actor' => 'Who did it',
            'company' => 'Company', 'branch' => 'Branch', 'date' => 'Date', 'paper_no' => 'Paper number',
            'party' => 'Party (customer or supplier)', 'amount' => 'Amount', 'due_date' => 'Due date',
            'days_left' => 'Days left', 'status' => 'Status', 'level' => 'Approval level', 'stock_level' => 'Stock',
            'product' => 'Product', 'priority' => 'Priority', 'branch_id' => 'Branch (number)',
        ],
        'var_sample' => [
            'title' => 'Approval sent back', 'body' => 'Please check the paper and send it again.', 'recipient' => 'Rahim', 'actor' => 'Karim',
            'company' => 'Sample Company', 'branch' => 'Head branch', 'date' => '10/10/2026', 'paper_no' => 'PV-0042',
            'party' => 'Rahman Traders', 'amount' => '1,25,000.00', 'due_date' => '15/10/2026', 'days_left' => '5',
            'status' => 'Waiting', 'level' => '2', 'stock_level' => '12', 'product' => 'Tea leaves 500 g',
        ],
        'var_unknown' => 'These variables are not on the approved list: :names',
        'number_needed' => 'Write a number in this field.',
        'own_version' => 'You wrote this version — a second person publishes it.',
        'not_retryable' => 'This delivery cannot be retried.',
        'channel_name' => ['email' => 'E-mail', 'web_push' => 'Browser push', 'mobile_push' => 'Mobile push', 'sms' => 'SMS'],
        'frequency' => ['instant' => 'Right away', 'daily' => 'Once a day, together', 'weekly' => 'Once a week, together'],
        'digest_subject' => [
            'daily' => 'Today\'s digest — :count notifications',
            'weekly' => 'This week\'s digest — :count notifications',
        ],
        'days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
        'pref_title' => 'How and when you get them',
        'pref_note' => 'The bell gets every notification as before. These settings are only for outside channels — e-mail and push.',
        'pref_channels' => 'Which channels you want',
        'pref_muted' => 'I do not want these categories on outside channels',
        'pref_frequency' => 'E-mails for normal notifications',
        'pref_digest_hour' => 'Digest time',
        'pref_digest_day' => 'Day, if weekly',
        'pref_quiet_on' => 'My quiet hours are on',
        'pref_quiet_start' => 'Quiet hours start',
        'pref_quiet_end' => 'Quiet hours end',
        'pref_timezone' => 'Time zone',
        'pref_timezone_company' => 'The company\'s time zone',
        'pref_critical' => 'Critical notifications come even during quiet hours, are never muted and are never held for a digest.',
        'pref_delegate' => 'While I am on leave, my notifications also go to',
        'pref_delegate_none' => 'Nobody',
        'pref_delegate_from' => 'Leave starts',
        'pref_delegate_until' => 'Leave ends',
        'on_behalf' => 'On behalf of :name (leave cover)',
        'mine' => 'My notifications',
        'mine_note' => 'Everything sent to you — unread, read and archived. Opening a notification marks it read.',
        'load_failed' => 'Could not load the list — try again, or',
        'see_all' => 'All notifications',
        'search' => 'Search title or message',
        'empty' => 'Nothing here.',
        'any' => 'All',
        'source_system' => 'System',
        'priority_label' => 'Priority',
        'category_label' => 'Kind',
        'module_label' => 'From',
        'critical_mark' => 'Critical',
        'unread_count' => ':count unread',
        'bulk_done' => ':count notifications changed.',
        'selected' => 'Selected',
        'no_access_title' => 'This paper is no longer within your reach',
        'no_access_body' => 'The paper this notification is about still exists, but you have no access to its branch. The notification is marked read. Tell an administrator if you need it.',
        'gone_title' => 'The paper is gone',
        'gone_body' => 'The paper this notification is about was deleted, so there is nothing left to open. The notification is marked read.',
        'tab' => ['all' => 'All', 'unread' => 'Unread', 'read' => 'Read', 'archived' => 'Archived'],
        'drawer' => ['all' => 'All', 'unread' => 'Unread', 'approval' => 'Approvals', 'task' => 'Tasks', 'system' => 'System'],
        'priority' => ['critical' => 'Critical', 'high' => 'High', 'normal' => 'Normal', 'low' => 'Low'],
        'category' => ['approval' => 'Approval', 'task' => 'Task', 'system' => 'System', 'update' => 'Status update'],
        'col' => ['title' => 'Notification', 'source' => 'From', 'priority' => 'Priority', 'when' => 'When', 'state' => 'State'],
        'state' => ['unread' => 'Unread', 'read' => 'Read', 'archived' => 'Archived'],
        'sort' => ['newest' => 'Newest first', 'oldest' => 'Oldest first', 'priority' => 'Most urgent first'],
        'action' => ['open' => 'Open', 'read' => 'Mark read', 'unread' => 'Mark unread', 'archive' => 'Archive', 'restore' => 'Restore'],
        'approval_approved' => 'Approved: :document',
        'approval_returned' => 'Sent back for correction: :document',
        'approval_edited_by_signer' => ':name changed your paper: :document',
        'approval_rejected' => 'Turned down: :document',
        'approval_reminder' => 'Approval is running out of time: :document',
        'approval_escalated' => 'Past its time, now with you: :document',
        'approval_waiting' => 'Your approval is needed: :document',
        'settings_title' => 'Notification settings',
        'settings_note' => 'Choose which news reaches you. Unticked kinds stop appearing in the bell.',
        'settings_saved' => 'Your notification choices are saved.',
        'settings_warning' => 'Switching one off only stops the news — the work still waits for you on its own screen.',
        'settings_link' => 'Which news I get',
        'by_email' => 'By email',
        'mail_silent' => '⚠️ This server has no mail set up, so ticking "By email" will not send anything yet. Your choice is kept, and letters start going out the day mail is configured.',
        'mail_greeting' => ':name, here is something from UBOS for you —',
        'mail_button' => 'Open it in UBOS',
        'mail_fallback' => 'If the button does not open, paste this address into your browser:',
        'mail_optout' => 'To stop letters like this one, open UBOS, go to "Which news I get" and untick "By email".',
        'kind' => [
            'documents_new' => 'New document',
            'documents_new_note' => 'When someone uploads a document that you own',
            'documents_shared' => 'Document shared',
            'documents_shared_note' => 'When someone shares a document with you',
            'documents_approval_required' => 'Document approval required',
            'documents_approval_required_note' => 'When a document waits for your approval',
            'documents_approved' => 'Document approved',
            'documents_approved_note' => 'When your document is approved',
            'documents_rejected' => 'Document returned or rejected',
            'documents_rejected_note' => 'When your document is rejected or sent back for changes',
            'documents_signature_required' => 'Document signature required',
            'documents_signature_required_note' => 'When your signature is requested on a document',
            'documents_signature_completed' => 'Document signatures completed',
            'documents_signature_completed_note' => 'When every signature you asked for is in',
            'documents_expiry_warning' => 'Document expiry coming',
            'documents_expiry_warning_note' => '90 and 60 days before a document expires',
            'documents_expired' => 'Document expired',
            'documents_expired_note' => 'When a document has expired',
            'documents_renewal_required' => 'Document renewal required',
            'documents_renewal_required_note' => '30, 15, 7 and 1 days before a document expires',
            'documents_updated' => 'Document updated',
            'documents_updated_note' => 'When a new version of your document is uploaded',
            'team_added' => 'When you are added to a deal or customer team',
            'handover' => 'When someone\'s open leads and opportunities are handed to you',
            'partner_deal' => 'When a partner you look after registers a deal',
            'ticket_anger' => 'When a ticket is raised because a customer is getting angry',
            'doc_viewed' => 'When a customer opens a quote or document you sent',
            'email_opened' => 'When a customer opens an email you sent from a record',
            'deal_stale' => 'When a deal sits too long in a stage or has no next step',
            'documents_permission_changed' => 'Document access changed',
            'documents_permission_changed_note' => 'When your access to a document is given or removed',
            'notification_scheduled' => 'Scheduled notices',
            'notification_scheduled_note' => 'Notices an administrator scheduled for a set time.',
            'notification_template_test' => 'Template tests',
            'notification_template_test_note' => 'Test notices you send yourself while writing a template.',
            'approval_approved' => 'When my paper is approved',
            'approval_approved_note' => 'A paper you sent for approval has been approved.',
            'approval_rejected' => 'When my paper comes back',
            'approval_returned' => 'When my paper is sent back for correction',
            'approval_returned_note' => 'With the approver\'s note on what to fix. ⚠️ Off means a returned paper sits there unnoticed.',
            'approval_edited_by_signer' => 'When an approver changes my paper',
            'approval_edited_by_signer_note' => 'Who changed which fields — the approval will cover the changed paper.',
            'approval_rejected_note' => 'With the reason it was sent back. ⚠️ Off means a returned paper sits there unnoticed.',
            'approval_reminder' => 'When an approval of mine is running late',
            'approval_reminder_note' => 'Once, before the time on a request of yours runs out.',
            'approval_escalated' => 'When a late request reaches me',
            'approval_waiting' => 'When my approval is asked for',
            'approval_waiting_note' => 'The moment the counter or anyone asks — tap on the phone to sign. Turning this off leaves the customer at the counter waiting.',
            'approval_escalated_note' => 'Someone else ran past their time and the paper came to you. Turning this off means a stuck request reaches nobody.',
            'report_ready' => 'When a scheduled report is ready',
            'export_ready' => 'When a large list I asked for is ready',
            'export_ready_note' => 'Large lists are built in the background. ⛔ If this is off, you have to look in "My downloaded files" yourself.',
            'visit_hot' => 'A field visit found a hot shop',
            'report_ready_note' => 'Reports that build themselves and wait to be downloaded.',
            'books_broken' => 'When the nightly check finds the books wrong',
            'books_broken_note' => 'Every night the books are checked. Once a week for the same problem, the same day for a new one. ⛔ Off means nobody hears that the books do not match.',
            'job_failed' => 'When one of the server\'s own jobs fails',
            'job_failed_note' => 'The nightly backup, sending news, posting entries: any job that did not finish at its set time. Once a day for the same job. ⛔ Off means nobody hears that the job has stopped.',
            'bad_review' => 'When a beauty guest gives a low rating',
            'bad_review_note' => 'Two stars or fewer after a visit, for the branches you see.',
            'beauty_arrived' => 'When a beauty guest checks in on the tablet',
            'beauty_arrived_note' => 'Your booking\'s guest has arrived, or a new walk-in token from the tablet.',
            'deposit_maturing' => 'When a deposit is about to mature',
            'deposit_maturing_note' => 'From thirty days out, once a week. ⚠️ Off means the bank rolls the money over on its own.',
            'hand_loan_due' => 'When a hand loan falls due',
            'hand_loan_due_note' => 'Overdue, or due within thirty days. ⓘ Loans with no date never send one.',
            'backup_failed' => 'When a backup fails',
            'storage_near_full' => 'When storage is 80% full',
            'sms_overdue' => 'When the SMS phone is off (SMS stuck over 2 hours)',
            'assistant_brief' => 'Copilot morning watch',
            'signed_challan_stuck' => 'When an approved challan could not be confirmed',
            'signed_sale_stuck' => 'When an approved counter sale could not be finished',
            'signed_paper_stuck' => 'When an approved voucher or bill could not be posted',
            'delivery_stage' => 'When a sale moves to its next delivery step',
            'order_credit_held' => 'When a sales order is held at the credit limit',
            'order_awaits_you' => 'When a sales order waits for my approval',
            'adjusting_reversal_stuck' => 'When an adjusting journal could not reverse on its date',
            'staff_cash_held' => 'When company cash is still in my hands in the afternoon',
            'cheque_bounce_block' => 'When a bounced cheque blocks a customer\'s credit',
            'limit_request_waiting' => 'When a credit-limit raise waits for my approval',
            'bank_change_waiting' => 'When a supplier bank details change waits for my approval',
            'setting_change_waiting' => 'When a key setting change waits for my approval',
            'payment_change_waiting' => 'When a change to the salary account of an employee is pending my approval',
            'payment_change_told' => 'When someone asks to change my salary account, and when it is applied or refused',
            'temporary_limit_ending' => 'When a temporary credit limit ends within three days',
            'role_ending' => 'When a time-bound role ends tomorrow',
            'idle_login' => 'When a login nobody uses is about to be closed, and when it is',
            'deposit_maturing_soon' => 'When a deposit matures within seven days or is past maturity',
            'dps_instalment_due' => 'When a DPS instalment is overdue',
            'bank_instalment_due' => 'When a bank loan instalment falls due',
            'bank_renewal_due' => 'When a bank loan comes up for renewal or expiry',
            'insurance_renewal_due' => 'When an insurance policy comes up for renewal',
            'insurance_premium_due' => 'When an insurance premium is due',
            'rental_ending_60' => 'When a rental contract ends within 60 days',
            'rental_ending_30' => 'When a rental contract ends within 30 days or has ended',
            'rent_overdue' => 'When rent is overdue',
            'rental_anniversary' => 'When a rental contract reaches its yearly rent review',
            'deposit_maturing_soon_note' => 'In the last seven days, and once a week after maturity until the deposit is closed or renewed.',
            'dps_instalment_due_note' => 'The instalment date has passed and no money is in the books, once a week per deposit.',
            'bank_instalment_due_note' => 'Overdue or due within seven days, once a week per loan.',
            'bank_renewal_due_note' => 'Within thirty days of renewal or expiry, or past it.',
            'insurance_renewal_due_note' => 'Within thirty days of the policy end, or past it, once a week.',
            'insurance_premium_due_note' => 'Overdue or due within seven days, once a week per premium.',
            'rental_ending_60_note' => 'Sixty days before the contract ends, once.',
            'rental_ending_30_note' => 'From thirty days before the end, once a week until the contract is closed.',
            'rent_overdue_note' => 'A month of rent not yet in the books, once a week until it is paid.',
            'rental_anniversary_note' => 'Thirty days before the anniversary, once a year, when the contract names a yearly increase. The rent does not change by itself.',
            'backup_failed_note' => 'The nightly backup could not be taken or could not reach a destination, with the reason. ⛔ Off means you learn about it on the day you need the backup.',
            'storage_near_full_note' => 'Once, when 80% of the plan\'s space is used. ⛔ Off means you learn about it the day uploads stop.',
        ],
    ],
    'look' => [
        'too_faint' => ':ink on :on is only :ratio:1 — it needs at least :need:1 or the text cannot be read.',
        'wrong_kind' => ':name wants a :wants and got :value.',
        'kind_colour' => 'colour',
        'kind_length' => 'measurement',
        'kind_number' => 'number',
        'unknown_token' => ':name — no token by that name. Check the spelling; a wrong name does nothing, quietly.',
        'empty_token' => ':name has no value.',
        'not_a_length' => ':name wants a measurement (44px, say), and got :value.',
        'not_a_colour' => ':name wants a colour and got a measurement — :value.',
        'title' => 'Company look',
        'subtitle' => "The ERP's colours and shape — standing on a ready-made look, changing only what you want changed",
        'none' => 'No look of your own yet.',
        'new' => 'New look',
        'name' => 'Name',
        'parent' => 'Stands on',
        'tokens' => 'What you are changing',
        'token_name' => 'Token',
        'token_value' => 'Value',
        'add_token' => 'Add another',
        'export' => 'Save this look to a file',
        'import' => 'Add a look from a file',
        'imported_ok' => '":name" is in, as a draft. Look it over, then publish.',
        'file_not_a_look' => 'That is not an UBOS look file.',
        'file_not_json' => 'The file could not be read — it does not contain valid JSON.',
        'file_wrong_format' => 'The file is format :found and this UBOS knows up to :known. It probably comes from a newer version.',
        'file_unknown_parent' => 'The file stands on ":name", and there is no look by that name here.',
        'mine_note' => 'Looks your own company built. Each stands on one of the ten above, with only a few colours changed.',
        'stands_on' => 'Stands on :name',
        'dark_note' => 'Leave the dark box empty and the light value is used at night too — so if you darken a ground, change its ink in the dark box as well, or the text disappears and publishing is refused.',
        'draft' => 'Draft',
        'unpublished' => 'Has unpublished changes',
        'published' => 'Published',
        'publish' => 'Publish',
        'published_ok' => 'Published — this is what everyone sees now.',
        'saved' => "Draft saved. Nobody's screen changed until you publish.",
        'note' => 'Why you changed it',
        'note_hint' => 'Six months from now this line is what says why the blue changed.',
        'versions' => 'Versions',
        'version_n' => 'Version :n',
        'revert' => 'Go back to this',
        'reverted_ok' => 'Back on version :n.',
        'reverted_note' => 'Back to version :version',
        'reverted_from' => 'reverted from :n',
        'version_not_this_skin' => 'That version belongs to another look.',
        'parent_is_draft' => '":name" has not been published — you cannot stand on something unpublished.',
        'preview' => 'Try it on',
        'preview_on' => 'You are trying on ":name" — on your screen only, and it stops by itself in :minutes minutes.',
        'preview_stop' => 'Stop preview',
        'preview_started' => 'Preview on — walk through any screen in the ERP.',
        'preview_stopped' => 'Preview stopped.',
    ],

    /* Error page wording — see lang/bn/core.php. */
    'error' => [
        'number_too_big' => 'One of the numbers is too large to be stored. Check the quantity, rate and amount boxes and try again.',
        'title_403' => 'This screen is not yours to open',
        'body_403' => 'Your account does not have permission for this page. Ask whoever grants permissions if you need it.',
        'title_404' => 'Nothing lives at this address',
        'body_404' => 'The page moved, was renamed, or never existed.',
        'title_419' => 'The page sat open too long',
        'body_419' => 'For safety the form expired. Open the page again and retry — you will have to retype what you had.',
        'title_429' => 'A little slower',
        'body_429' => 'Too many attempts in a short time. Wait a minute and try again.',
        'title_500' => 'Something broke on our side',
        'body_500' => 'The error has been written down and we are looking. Try again; tell us if it keeps happening.',
        'title_503' => 'Maintenance in progress',
        'body_503' => 'An update is being installed — back in a few minutes. This page will reopen by itself.',
        'go_home' => 'Go to the start',
        'code' => 'Code',
    ],

    // Offers switched off — [[NoSalesOffers]], 29 September 2026
    'offers_off' => 'Offers (the promotion module) are not switched on for this company.',

    // A paper dated outside every financial year — [[NumberSeriesEngine]], 14 October 2026
    'date_outside_every_financial_year' => 'The paper’s date falls in no financial year. Correct the date, or ask an administrator to open that year.',

    // One backup, check or restore at a time — [[BackupLock]], 30 September 2026
    'backup_busy' => 'Another backup, check or restore is running right now. Try again when it has finished.',
    // The restore trail — [[RestoreRecord]]
    // Not a member of any company — [[ResolveCompanyContext::WITHOUT_A_COMPANY]], 30 September 2026
    'no_company' => 'You have not been added to any company yet. Please contact the owner or an administrator.',
    'restore_reason' => 'Restored from backup: :file · State before the restore: :safety · Run by: :by',

    // ⭐ রেকর্ডের সাথে জোড়া কাগজ — ডকুমেন্ট পরিকল্পনা §১৫ ([[x-ui.linked-documents]])
    'linked_documents' => [
        'title' => 'Linked documents',
    ],

    // Version and "what's new" (24 Oct 2026)
    'release' => [
        'whats_new' => 'What\'s new',
        'running' => 'Running now: :label',
        'no_notes' => 'No notes written yet.',
    ],
    'rail' => ['more' => 'More modules', 'search' => 'Find a module', 'none' => 'No module by that name',
        'arrange' => 'Arrange', 'reset' => 'Reset to default', 'arrange_title' => 'Arrange the left bar',
        'arrange_hint' => 'Pinned modules always stay on the bar. Drag or press ↑ ↓ to reorder; saved for all your devices.',
        'pin' => 'Pin', 'up' => 'Move up:', 'down' => 'Move down:', 'cancel' => 'Back', 'save' => 'Save'],

    /* ⭐ "ABOS" look module list — at the foot of the menu, opens upward (owner, 19 Nov 2026; [[chrome/rose.blade.php]]) */
    'picker' => [
        'change' => 'Change module',
        'title' => 'All modules',
        'find' => 'Find a module — Bangla or English…',
        'none' => 'No module by that name',
        'arrange' => '⇅ Arrange',
        'done' => 'Done',
        'reset' => 'Default order',
        'note' => 'Your own order',
        'note_arranging' => 'Press ▲ ▼ to reorder',
        'up' => 'Move up:',
        'down' => 'Move down:',
        'notice' => 'Notice',
    ],

    /* ⭐ "শেষ বদল" আর বদলের ইতিহাস — কন্ট্রোল প্যানেলের পরিকল্পনা, দফা ১৩ ([[x-audit.last-change]]) */
    'audit' => ['last_change' => 'Last change', 'history' => 'Change history'],
    /* ⭐ The list "Actions ▾" menu — owner, 8 Nov 2026 ([[x-ui.row-actions]]) */
    'row_menu' => [
        'group_look' => 'View',
        'group_paper' => 'Print and send',
        'group_work' => 'Work',
        'view' => 'Open',
        'preview' => 'Preview — opens alongside',
        'related' => 'Related papers',
        'history' => 'History — who changed what, when',
        'files' => 'Attached files',
        'print' => 'Print',
        'pdf' => 'Download PDF',
        'send' => 'Send to customer — WhatsApp · SMS link',
        // ⭐ step 3 (sample HUXqpfhxng8823eEFrvH54 tab ক) — the three send rows under "Print and send"
        'copy_link' => 'Copy link',
        'send_whatsapp' => 'Send on WhatsApp',
        'send_sms' => 'Send SMS',
        'edit' => 'Edit',
        'confirm' => 'Confirm',
        'confirm_hint' => 'after the summary',
        'delete_draft' => 'Cancel the draft — with a reason',
        'delete' => 'Delete',
        'reverse' => 'Cancel (reverse) — with a reason',
        'collect' => 'Take payment (collect due)',
        'pay' => 'Pay (settle)',
        'return' => 'Return / credit note',
        'transport' => 'Vehicle and fare',
        'due' => 'due :amount',
        'why_posted' => 'A confirmed paper cannot be changed — cancel it and make a new one',
        'why_cancelled' => 'Nothing more can be done on a cancelled paper',
        'why_month_closed' => 'This month is closed — possible once accounts reopen it',
        'why_no_due' => 'Nothing due',
        'why_not_posted_collect' => 'Payment can be taken once confirmed',
        'why_not_posted_return' => 'Only a confirmed bill can take a return',
        'why_reversed' => 'Already cancelled',
        'why_no_key' => 'You do not have this permission',
        'why_need_confirmed' => 'Possible once confirmed',
        'cancel_paper' => 'Cancel — with a reason',
        'make_challan' => 'Make challan (send goods)',
        'make_bill' => 'Make bill',
        'close_order' => 'Close the order',
        'print_do' => 'Print delivery order',
        'print_challan_prices' => 'Print challan — with prices',
        'print_challan_plain' => 'Print challan — without prices',
        'print_gatepass' => 'Print gate pass',
        'print_receipt' => 'Print money receipt',
        'make_grn' => 'Receive goods (GRN)',
        'return_out' => 'Return to supplier',
        'payslips' => 'Payslips',
        'bank_file' => 'Bank file',
        'transfer_state' => ['draft' => 'Draft', 'confirmed' => 'On the way', 'closed' => 'Arrived', 'cancelled' => 'Cancelled'],
    ],
    /* ⭐ রঙিন মেনুর দলের নাম ([[MenuLook]]; মালিক, ৮ নভেম্বর ২০২৬) */
    'menu_kind' => [
        'dealer' => 'Dealers',
        'b2c' => 'Individual customers (B2C)',
        'b2b' => 'Business customers (B2B)',
        'start' => 'Start',
        'master' => 'Master',
        'papers' => 'Papers',
        'orders' => 'Orders',
        'deliver' => 'Deliver',
        'bill' => 'Bill',
        'price' => 'Price',
        'counter' => 'Counter',
        'books' => 'Books',
        'reports' => 'Reports',
        'ledger' => 'Ledger',
        'fin' => 'Fin',
        'control' => 'Control',
        'close' => 'Close',
        'target' => 'Target',
        'source' => 'Source',
        'settle' => 'Settle',
        'crm' => 'Crm',
        'quote' => 'Quote',
        'direct' => 'Direct',
        'returns' => 'Returns',
        'inbox' => 'Inbox',
        'setup' => 'Setup',
        'audit' => 'Audit',
        'risk' => 'Risk',
        'backup' => 'Backup',
        'restore' => 'Restore',
        'docs' => 'Docs',
        'keep' => 'Keep',
        'approve' => 'Approve',
        'plan' => 'Plan',
        'owners' => 'Owners',
        'banking' => 'Banking',
        'contracts' => 'Contracts',
        'assets' => 'Assets',
        'staff' => 'Staff',
        'payroll' => 'Payroll',
        'people' => 'People',
        'stock' => 'Stock',
        'inspect' => 'Inspect',
        'stockrep' => 'Stockrep',
        'general' => 'General',
        'money' => 'Money',
        'items' => 'Items',
        'parties' => 'Parties',
        'accounting' => 'Accounting',
        'org' => 'Org',
        'other' => 'Other',
        'channels' => 'Channels',
        'deepreports' => 'Deepreports',
        'offers' => 'Offers',
        'kitchen' => 'Kitchen',
        'service' => 'Service',
        'company' => 'Company',
        'access' => 'Access',
        'notice' => 'Notice',
        'forms' => 'Forms',
        // ⭐ parts of a merged module (owner, 20 Nov 2026) — Accounts & Finance, Sales, Purchase
        'daily' => 'Daily vouchers',
        'receivable' => 'Receivables',
        'payable' => 'Payables',
        'bank_cash' => 'Bank & cash',
        'loans_invest' => 'Loans & investments',
        'fixed_assets' => 'Fixed assets',
        'budget' => 'Budget',
        'reports_close' => 'Reports & month close',
        'customers' => 'Customers',
        'credit' => 'Credit control',
        'promo' => 'Offers & incentives',
        'suppliers' => 'Suppliers',
        // ⭐ the three parts of Notifications (owner, 23 Nov 2026)
        'chat' => 'Messages & calls',
        'my_notices' => 'My notices',
        'party_msg' => 'Messages to customers',
        'setup_watch' => 'Setup & monitoring',
        'si_entry' => 'Field daily entry',
        'si_dist' => 'Distributors',
        'beauty_lists' => 'Beauty & salon',
        'food_lists' => 'Restaurant',
        'factory_lists' => 'Factory',
        'repair_lists' => 'Service & repair',
        'online_lists' => 'Online shop',
        'field_lists' => 'Field sales',
        'texts' => 'Templates, rules & recipients',
    ],

    // ⭐ ছাঁকনি প্যানেল — সব তালিকায় এক ([[filter-layout]], [[FilterSet]]; ১৪ নভেম্বর ২০২৬)
    'listing' => [
        'untitled' => 'List',
        'range' => ':from to :to',
        'since_start' => 'From the start to :to',
        'showing' => 'Showing',
        'everything' => 'Everything — no filter',
        'info' => 'Details',
        'period' => 'Period',
        'branch' => 'Branch',
        'all_branches' => 'All branches',
        'rows' => 'Rows',
        'printed_by' => 'Printed by',
        'printed_at' => 'Printed at',
        'page' => 'Page',
        'phone' => 'Phone',
        'computer_made' => 'Computer-generated — valid without a signature.',
        'sign_prepared' => 'Prepared by',
        'sign_approved' => 'Approved by',
        'truncated' => 'The first :n rows are printed — narrow the list with a filter for the rest.',
        'cut_by_rule' => 'Only the first :n rows — this list leaves in at most that many per file; narrow it with a filter for the rest. No grand total is given.',
    ],
    'list_filter' => [
        'amount' => 'Amount',
        'title' => 'Filters',
        'clear' => 'Clear all',
        'close' => 'Close',
        'show' => 'Show results',
        'find' => 'Find :name',
        'min' => 'At least',
        'max' => 'At most',
        'from' => 'from',
        'to' => 'to',
        'show_n' => 'Show :n :noun',
        'picked' => ':n picked',
        'pick_all' => 'Pick all',
        'pick_none' => 'Clear this',
        'more' => '+ :n more',
        'clear_chips' => 'Clear all filters',
        'any' => 'All',
        'entered_by' => 'Entered by',
        'active' => 'On or off',
        'on' => 'On',
        'off' => 'Off',
        'status' => 'Status',
        'kind' => 'Type',
        'created_on' => 'Added on',
        'of' => ['customer' => 'Customer', 'supplier' => 'Supplier', 'warehouse' => 'Warehouse', 'product' => 'Product', 'employee' => 'Employee', 'technician' => 'Technician', 'storefront' => 'Online shop', 'role' => 'Role', 'link' => 'Marketplace', 'flow' => 'Flow', 'rider' => 'Rider', 'rule' => 'Rule'],
        'date' => 'Date',
        'custom' => 'Pick dates…',
        'preset' => [
            'today' => 'Today',
            'yesterday' => 'Yesterday',
            'last7' => 'Last 7 days',
            'this_month' => 'This month',
            'last_month' => 'Last month',
            'last90' => 'Last 90 days',
            'any' => 'Any date',
        ],
    ],

    /* ⭐ The SAP look's launchpad — spaces, pages, tiles ([[FioriLaunchpad]]; owner, 20 Nov 2026) */
    'fiori' => [
        'my_apps' => 'My apps',
        'apps_count' => ':count apps',
        'back' => 'Back',
    ],

    // ⭐ শাখার ধরন (মালিক, ২৪ নভেম্বর ২০২৬; [[Branch::TYPES]])
    'branch_type' => [
        'shop' => 'Shop',
        'depot' => 'Depot',
        'warehouse' => 'Warehouse',
        'office' => 'Office',
        'none' => 'No type',
        'label' => 'Type',
    ],
    // ⭐ রেলে আইকনের নিচের ছোট নাম (মালিক, ১৬ ডিসেম্বর ২০২৬) — না থাকলে মডিউলের পুরো নাম
    'rail_short' => [
        'accounts' => 'Accounts',
        'approval' => 'Approvals',
        'assistant' => 'Copilot',
        'backup' => 'Backup',
        'credit_control' => 'Credit',
        'customer' => 'Customers',
        'documents' => 'Docs',
        'executive' => 'Executive',
        'finance' => 'Finance',
        'fixed_assets' => 'Assets',
        'governance' => 'Governance',
        'hr' => 'HR',
        'inventory' => 'Inventory',
        'mail' => 'Mail',
        'master_data' => 'Master',
        'messaging' => 'Messages',
        'notification' => 'Notices',
        'platform' => 'Platform',
        'pos' => 'Retail',
        'promotion' => 'Offers',
        'purchase' => 'Purchase',
        'restaurant' => 'Restaurant',
        'sales' => 'Sales',
        'sales_intel' => 'Sales Intel',
        'supplier' => 'Suppliers',
        'system_admin' => 'System',
        'crm' => 'CRM',
        'commerce' => 'Commerce',
        'service' => 'Service',
    ],
    // ⭐ আগাম-ইঞ্জিনের "না" ([[PrepaidRefused]])
    'prepaid' => [
        'not_active' => 'This prepaid item is not active.',
        'expired' => 'This prepaid item has expired.',
        'not_yours' => 'This customer may not use this prepaid item.',
        'not_covered' => 'This service is not covered, or none of its sessions are left.',
        'wrong_branch' => 'This prepaid item cannot be used at this branch.',
        'nothing_left' => 'No sessions are left.',
        'too_much' => 'The amount is more than the balance.',
        'already_reversed' => 'This use was already reversed.',
        'not_a_use' => 'Only a use can be reversed.',
        'bad_amount' => 'Enter an amount above zero.',
        'wrong_kind' => 'This kind of prepaid item cannot be used this way.',
        'reason_needed' => 'Write why it is being reversed.',
        'no_plan' => 'Pick a plan that is still on sale.',
        'price_changed' => 'The price changed meanwhile. Open the sale again.',
    ],

    /* ⭐ One company + one branch ([[App\Core\Support\Tenancy]]; owner, 20 Dec 2026) */
    'single_branch' => [
        'closed' => 'This company has one branch, so this page is not shown. For more branches, upgrade the package under System → My package.',
        'note' => 'This company has one branch, so branch lists, transfers and branch reports are hidden. They come back on their own when a second branch opens.',
        'open' => 'Open a new branch',
        'raise' => 'Upgrade the package',
    ],
    'one_branch_page' => [
        'title' => 'This page is for one branch',
        'body' => 'The top bar shows "All branches" right now. Pick one branch there, then open this page again.',
    ],
    // asked before a one-press remove or stop
    'sure' => [
        'remove' => 'Remove this?',
        'stop' => 'Turn this off?',
        'others' => 'Log out everywhere else? Other browsers and phones will have to log in again.',
    ],
    'job_failed' => [
        'title' => 'A server job did not finish: :job',
        'body' => 'The scheduled job :job did not finish properly (:time). The reason is in the server log; tell whoever looks after the server.',
    ],
    'books_broken' => [
        'chain' => 'Ledger seal',
        'title' => 'The books of :company do not match',
        'body' => 'The nightly check found :count problem(s): :checks. The books check page has the details.',
    ],
];
