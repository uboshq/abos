<?php

declare(strict_types=1);

// Sales Intelligence settings — sample v2 screen 6 (owner "ok", 1 Dec 2026)
return [
    'primary_product_required' => 'Primary: product-wise entry required',
    'secondary_product_required' => 'Secondary (IMS): product-wise entry required',
    'outlet_required' => 'Secondary: outlet-wise entry required',
    'free_goods_separate' => 'Record free (scheme) goods separately',
    'entry_deadline' => 'Daily entry deadline',
    'title' => 'Sales Intelligence settings',
    'card_primary' => 'Primary (lifting)',
    'card_secondary' => 'Secondary (IMS)',
    'product_required' => 'Product-wise required',
    'product_required_on' => 'On: products must be entered; the "Total value only" tab is closed.',
    'product_required_off' => 'Off: by product or total value only, whichever is easier.',
    'free_on' => 'On: free goods are recorded separately and not counted as money.',
    'free_off' => 'Off: no free-goods column.',
    'outlet_on' => 'On: outlet-wise entry required; field KPIs come from every entry.',
    'outlet_off' => 'Off: the outlet field is optional.',
    'example_primary' => 'Example: Rahman Traders typed only the invoice total: ৳1,19,040 − discount ৳2,380.80 = net ৳1,16,659.20. With the switch on this is refused; the products must be entered.',
    'example_secondary' => 'Example: Rafiq gave only totals: out ৳47,760 − returned ৳1,260 = net ৳46,500. Product reports show it as "Without product (value only)", so totals match.',
    'deadline_hint' => 'If nothing is submitted by then, the Area Manager gets the "not reported" list. Work is never blocked.',
    'morning_mail' => 'Morning summary email (AM and above with a login — each sees their own team)',
    'morning_mail_at' => 'When the morning summary goes (HH:MM)',
];
