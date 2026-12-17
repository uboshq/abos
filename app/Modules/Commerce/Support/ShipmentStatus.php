<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

/**
 * পার্সেলের ধাপ — D4 (20 Dec 2026)। কুরিয়ারের নিজের শব্দ এখানে এক ভাষায় আসে ([[Courier::track()]])।
 *
 * ⛔ শেষ ধাপ (পৌঁছেছে, আংশিক, ফেরত, বাতিল) থেকে আর ফেরা নেই — পুরনো বা উল্টোপাল্টা খবর শেষ ধাপ বদলায় না।
 */
enum ShipmentStatus: string
{
    case BOOKED = 'booked';
    case PICKED = 'picked';
    case IN_TRANSIT = 'in_transit';
    case HOLD = 'hold';
    case DELIVERED = 'delivered';
    case PARTIAL = 'partial';
    case RETURNED = 'returned';
    case CANCELLED = 'cancelled';

    public function isFinal(): bool
    {
        return in_array($this, [self::DELIVERED, self::PARTIAL, self::RETURNED, self::CANCELLED], true);
    }

    /** ⓘ ক্রেতার হাতে মাল গেছে (পুরো বা আংশিক) — COD-এর টাকা কুরিয়ারের কাছে */
    public function reachedBuyer(): bool
    {
        return $this === self::DELIVERED || $this === self::PARTIAL;
    }
}
