<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Waitlist;

use App\Core\Engines\Booking\Contracts\SlotFreed;
use App\Core\Engines\Waitlist\WaitlistEngine;

/** ⭐ বিউটি — বাতিল বা না-আসা বুকিংয়ের ঘর অপেক্ষার তালিকায় ([[WaitlistEngine::slotFreed()]]) */
final class BeautySlotFreed implements SlotFreed
{
    public function __construct(private readonly WaitlistEngine $waitlist) {}

    public function freed(int $bookingId): void
    {
        $this->waitlist->slotFreed($bookingId);
    }
}
