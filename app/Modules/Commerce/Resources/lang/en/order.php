<?php

declare(strict_types=1);

// Online orders (D2, 18 Dec 2026)
return [
    'new' => 'New order',
    'new_aisle' => 'Endless aisle — order from another warehouse',
    'count' => '{0} No orders|{1} :count order|[2,*] :count orders',
    'search' => 'Search order no, phone or customer',
    'none' => 'No online orders yet.',
    'no_shop' => 'No online shop is live. Put a shop live first.',
    'placed' => 'Order placed — sales order :no.',
    'now_ready' => 'Order ready for pickup or dispatch.',
    'now_handed_over' => 'Order handed over.',
    'now_cancelled' => 'Order cancelled and held stock released.',
    'narration' => 'Online shop :shop',
    'show_button' => 'Show',
    'add_hint' => 'Fill as many rows as you need; blank rows are skipped. Prices come from the shop price list.',
    'open_sales_order' => 'Open sales order',
    'sales_order_hint' => 'Challan, invoice and payment come from the sales order — with Accounts on, the books post as before.',
    'risky' => 'High risk — call to confirm',
    'cancel_reason' => 'Reason for cancelling',
    'pay_link' => 'Payment link',
    'make_pay_link' => 'Make payment link',
    'pay_link_made' => 'Payment link made — send it to the buyer.',

    'payment_state' => [
        'unpaid' => 'Unpaid',
        'paid' => 'Paid',
        'refunded' => 'Refunded',
    ],

    'section' => [
        'shop' => 'Shop and fulfilment',
        'customer' => 'Customer and address',
        'lines' => 'Products',
        'steps' => 'Steps',
    ],

    'field' => [
        'slot' => 'Time chosen',
        'coupon' => 'Cart coupon',
        'shown_currency' => 'Buyer saw prices in',
        'buyer_ref' => 'Buyer PO',
        'buyer_bin' => 'Buyer BIN',
        'pay_mode' => 'How it is paid',
        'no' => 'Order',
        'date' => 'Date',
        'shop' => 'Shop',
        'customer' => 'Customer',
        'fulfilment' => 'Fulfilment',
        'status' => 'Status',
        'total' => 'Total',
        'risk' => 'Risk',
        'warehouse' => 'Warehouse',
        'ship_name' => 'Recipient name',
        'ship_phone' => 'Recipient phone',
        'ship_address' => 'Address',
        'ship_area' => 'Area',
        'pickup_branch' => 'Hand over at branch',
        'note' => 'Note',
        'product' => 'Product',
        'qty' => 'Quantity',
        'rate' => 'Rate',
        'amount' => 'Amount',
        'channel' => 'Channel',
    ],

    'fulfilment' => [
        'delivery' => 'Home delivery',
        'pickup' => 'Click and collect',
        'aisle' => 'Endless aisle',
    ],

    'channel' => [
        'web' => 'Web',
        'manual' => 'Taken by staff',
        'marketplace' => 'Marketplace',
    ],

    'status' => [
        'placed' => 'Placed',
        'ready' => 'Ready',
        'handed_over' => 'Handed over',
        'cancelled' => 'Cancelled',
    ],

    'action' => [
        'place' => 'Place order',
        'ready' => 'Ready',
        'hand_over' => 'Handed over',
        'cancel' => 'Cancel',
    ],

    'risk_reason' => [
        'first_order' => 'First order',
        'many_today' => 'Many orders today on this phone',
        'big_amount' => 'Large amount',
        'no_area' => 'No area given',
    ],

    'refuse' => [
        'not_paid_yet' => 'Not paid yet — a paid-ahead order cannot be readied or handed over before the money arrives',
        'no_lines' => 'Give at least one product and quantity.',
        'no_address' => 'Home delivery needs an address and phone.',
        'no_pickup_branch' => 'Choose the branch that hands it over.',
        'not_on_sale' => ':product is not on sale in this shop now.',
        'short' => 'Only :qty of :product is available.',
        'no_single_warehouse' => 'No single shop warehouse has all the goods. Split the order.',
        'not_open' => 'This order is no longer open.',
        'wrong_step' => 'The order is not at this step — reopen the page.',
    ],
    'pay_mode' => [
        'account' => 'On account (business buyer)',
        'prepaid' => 'Paid ahead (online)',
        'cod' => 'Cash on delivery',
    ],

    // ⭐ E6
    'coupon_at_bill' => 'apply it when billing (Promotion coupon, checked there)',
    'challan_pending' => 'Challan pending — the goods have not left the books yet. The challan and the bill are made on the Sales screens, from this order.',
    'make_challan' => 'Make the challan',
    'handed_over_no_challan' => 'Handed over, but there is no challan yet — make this order\'s challan on the Sales screens so the goods leave the books.',
];
