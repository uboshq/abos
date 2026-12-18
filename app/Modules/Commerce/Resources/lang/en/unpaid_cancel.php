<?php

declare(strict_types=1);

// Gap 30 — a paid-ahead web order whose money never came is cancelled after the hours the shop set
return [
    'field' => 'Cancel unpaid orders after (hours)',
    'hint' => 'Paid-ahead orders only. Leave empty to keep it off. Up to :max hours. Counts only orders placed after you turn it on — older ones are left alone. Never cancels while a gateway payment is open (started within the hour), some money has come, or the order is on hold. Money arriving after a cancel is marked for refund.',
    'reason' => 'No payment within :hours hours — cancelled automatically',
    'sms' => 'Your order :no (:shop) was cancelled because the payment did not arrive in time. You are welcome to order again.',
];
