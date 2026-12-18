<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking\Contracts;

/**
 * ⭐ বুকিংয়ের সেবা শেষ (completed বা partly_done) — [[\App\Core\Engines\Booking\BookingFlow]] জমা হওয়ার পরে ডাকে।
 *
 * ⓘ বিউটিতে: রেসিপি ধরে মাল মজুদ থেকে বেরোয় ([[\App\Core\Engines\Backbar\BackbarEngine]], abos-64)। ভুল হলে সেবা/বিল থামে না।
 */
interface ServiceDone
{
    public function done(int $bookingId): void;
}
