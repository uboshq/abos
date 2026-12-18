<?php

declare(strict_types=1);

// Gap 30 — a paid-ahead web order whose money never came is cancelled after the hours the shop set
return [
    'field' => 'Cancel unpaid orders after (hours)',
    'hint' => 'Halfway through, the buyer is reminded once (by SMS with consent); no order is cancelled until half the time has passed since its reminder, so an order whose time ran out at night is reminded in the morning first. Paid-ahead orders only. Leave empty to keep it off. Up to :max hours. Counts only orders placed after you turn it on — older ones are left alone. Never cancels while a gateway payment is open (started within the hour), some money has come, or the order is on hold. Money arriving after a cancel is marked for refund.',
    'reminder_sms' => 'Payment for your order :no has not come yet. It will be cancelled if not paid within :hours hours. Pay here: :link',
    'reason' => 'No payment within :hours hours — cancelled automatically',
    'sms' => 'Your order :no (:shop) was cancelled because the payment did not arrive in time. You are welcome to order again.',
];
