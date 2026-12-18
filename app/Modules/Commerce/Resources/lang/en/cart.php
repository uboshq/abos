<?php

declare(strict_types=1);

// ⭐ D5জ — left-cart reminders ([[CartReminders]])
return [
    // Gap 76: shop switch
    'shop_field' => 'Remind buyers about a left cart (only when the buyer ticked it)',
    'remind' => 'If I don\'t finish the order, remind me about these items (SMS/email; stop any time)',
    'sms' => ':shop — your picked items are waiting. Finish the order or stop reminders: :link',
    // ⭐ E6 — the last step's signed coupon
    'sms_coupon' => ':shop — your picked items are waiting. Coupon :code (:offer) applies on the bill. Finish the order or stop reminders: :link',
    'mail_coupon' => 'Coupon :code (:offer) applies on the bill.',
    'mail_subject' => ':shop — your picked items are waiting',
    'mail_line' => 'You picked some items at :shop but did not finish the order.',
    'mail_action' => 'Finish the order',
    'mail_stop' => 'To stop reminders, press "Don\'t remind me again" on the linked page.',
    'back' => 'Your earlier picks are filled in.',
    'stop' => 'Don\'t remind me again',
    'stopped' => 'Done — no more reminders for this cart.',
];
