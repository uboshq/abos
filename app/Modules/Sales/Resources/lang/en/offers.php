<?php

declare(strict_types=1);

// Offers on a challan — 29 September 2026.
return [
    'title' => 'Offers',
    'hint' => 'The offers that fit each line are shown. Nothing changes until you press Apply; an applied discount goes to the bill.',
    'read_only' => 'The challan is no longer a draft — offers can be seen, not applied or taken off.',
    'counter_reads' => 'A counter challan — offers are applied at the counter, on the offer chip of the line. Shown here for reading only.',
    'discount' => 'discount',
    'apply' => 'Apply',
    'remove' => 'Take off',
    'not_here' => 'Not from here (goods, points or credit)',
    'short_by' => ':qty more opens it',
    'none' => 'No offer fits this line.',
    'applied' => 'Offer applied — the line discount goes to the bill.',
    'removed' => 'Offer taken off.',
    'only_draft' => ':no is no longer a draft — offers are applied or taken off only on a draft challan.',
    'paper_missing' => 'The paper of this offer was not found; nothing was changed.',
    'counter_later' => 'Offers on a counter challan are applied at the counter, not here.',
    'line_not_here' => 'That line is not on this challan.',
    'challan_line_has_its_own' => 'A challan line takes its offer on the challan — not again at the counter.',
    'not_on_this_line' => 'This offer no longer fits the :product line, or it is not a money discount — check the chip again.',
    'more_than_the_line' => 'The offers on the :product line come to more than the line itself — take one off.',
    'changed_while_billing' => 'The offer changed while billing (its cap ran out or its amount moved) — the cart is kept, press again.',
    'chip' => 'On offer',
    'chip_hint' => 'Press to put this offer on the line — the discount goes on the bill.',
    'chip_off' => 'Take the offer off',
    'coupon_not_here' => 'Coupon :code does not fit the :product line.',
    'coupon_unknown' => 'No active coupon has the code :code.',
    'points_over_bill' => 'The points come to more than the bill — spend fewer points.',
    'points_need_customer' => 'Spending points needs a named customer — a walk-in bill has no points.',
    'bundle_not_here' => 'This bundle no longer fits the bill (a part is missing or the offer ended) — check the cart.',
    'priced_elsewhere' => ':no was priced on another screen (e.g. Beauty) — no offer, coupon, points, bundle or line change at the counter; take the money as it stands.',
];
