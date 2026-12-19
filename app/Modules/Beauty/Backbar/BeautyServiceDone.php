<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Backbar;

use App\Core\Engines\Backbar\BackbarEngine;
use App\Core\Engines\Booking\Contracts\ServiceDone;

/** ⭐ বিউটি — সেবা শেষ → রেসিপির মাল মজুদ থেকে ([[BackbarEngine::consume()]]) */
final class BeautyServiceDone implements ServiceDone
{
    public function __construct(private readonly BackbarEngine $backbar) {}

    public function done(int $bookingId): void
    {
        $this->backbar->consume($bookingId);
    }
}
