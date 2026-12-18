<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

/** ⓘ অনলাইনে টাকা নেওয়ার একটা চেষ্টার অবস্থা (D3, 19 Dec 2026) */
enum PaymentStatus: string
{
    case STARTED = 'started';
    case PAID = 'paid';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';
    case REFUNDED = 'refunded';

    public function isFinal(): bool
    {
        return $this !== self::STARTED;
    }
}
