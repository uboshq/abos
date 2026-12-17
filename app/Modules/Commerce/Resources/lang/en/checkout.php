<?php

declare(strict_types=1);

// ⓘ Public shop — one-page checkout and payment link (D2-2, 18 Dec 2026)
return [
    // ⭐ D5গ — B2B
    'trade_badge' => 'Trade prices for your business account.',
    'trade_min' => 'Minimum order :min',
    'buyer_ref' => 'Your PO number',
    'buyer_ref_hint' => 'Printed on our papers so your office can match it.',
    'quick' => 'Quick order',
    'quick_hint' => 'One line each: product code or barcode, then quantity. Example: TEA250 24',
    'products' => 'Products',
    'empty' => 'Nothing is on sale right now.',
    'sold_out' => 'Sold out',
    'low' => 'Few left',
    'viewed' => 'Recently viewed',
    'options' => 'Other options',
    'together' => 'Often bought together',
    'vat_inside' => 'Prices include VAT.',
    'vat_tag' => 'incl. VAT',
    'vat_of_which' => 'of which VAT',
    'vat_added' => 'Prices are without VAT; VAT is added on the bill at each product\'s rate.',
    'qty' => 'Qty',
    'your_details' => 'Your details',
    'name' => 'Name',
    'phone' => 'Mobile number',
    'how' => 'How you get it',
    'fulfilment' => [
        'delivery' => 'Deliver to me',
        'pickup' => 'I will pick it up',
    ],
    'address' => 'Address',
    'area' => 'Area / thana',
    'note' => 'Anything to add',
    'place' => 'Place order',
    'price_note' => 'Prices and VAT are checked again when the order is placed.',
    'placed' => 'Thank you! Your order has been placed.',
    'order' => 'Order',
    'status' => 'Status',
    'payment' => 'Payment',
    'subtotal' => 'Price',
    'vat' => 'VAT',
    'total' => 'Total',
    'pay_how' => 'How to pay',
    'cod' => 'Pay when you receive it (cash on delivery).',
    'pay_at_shop' => 'Pay when you pick it up.',
    'keep_link' => 'Keep this page link — the order status shows here.',
    'refuse' => [
        'slot' => 'That time is no longer open. Please choose another.',
        'account_not_allowed' => 'Ordering on account is only for logged-in business buyers.',
        'account_over_limit' => 'This order is above your account limit. Pay online or on delivery, or call the shop.',
        'below_trade_min' => 'The order must be at least :min for trade prices.',
        'quick_unknown' => 'These lines were not understood or are not in this shop: :rows',
        'cod_not_allowed' => 'Cash on delivery is not available for this order — please pay online now, or contact the shop.',
        'phone' => 'Enter a valid mobile number.',
        'inactive' => 'Orders cannot be taken on this number — please contact the shop.',
    ],
    'pay_how' => 'How will you pay',
    'pay_mode' => [
        'account' => 'On account (pay by the agreed terms)',
        'prepaid' => 'Pay online now',
        'cod' => 'Pay on delivery (cash on delivery)',
    ],
    // ⭐ D4 — জোনের চার্জ
    'delivery_charge' => 'Delivery charge',
    'zone_hint' => 'Delivery charge by area — :list',
    // ⭐ D6 মাল্টি-কারেন্সি
    'currency_label' => 'Show prices in',
    'currency_note' => 'Prices in :cur are approximate; you order and pay in :base.',
    // ⭐ D6 কনসেন্ট
    'ads_question' => 'We measure how well our Facebook/TikTok ads work. Your phone goes only as a scrambled code, never your name or address. Allow it?',
    'ads_yes' => 'Yes, allow',
    'ads_no' => 'No',
    'offers_sms' => 'Send me offers by SMS',
    'offers_email' => 'Send me offers by email',
    // ⭐ E1 — পণ্যের নিজের পাতার বোতাম
    // ⭐ E4 — time windows
    'slot' => 'When',
    'slot_hint' => 'Pickup time or delivery window.',
    'slot_none' => 'No time is open in the next days. Please check back later.',
    'page_buy' => 'Buy from the shop page',
];
