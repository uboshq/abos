<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Backbar;

use App\Core\Engines\Backbar\BackbarEngine;
use App\Core\Engines\Queue\Contracts\TicketDone;

/** ⭐ বিউটি — ওয়াক-ইন টোকেন শেষ → রেসিপির মাল মজুদ থেকে ([[BackbarEngine::consumeTicket()]]), একবারই */
final class BeautyTicketDone implements TicketDone
{
    public function __construct(private readonly BackbarEngine $backbar) {}

    public function done(int $ticketId): void
    {
        $this->backbar->consumeTicket($ticketId);
    }
}
