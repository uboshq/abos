<?php

declare(strict_types=1);

namespace App\Core\Engines\Queue\Contracts;

/**
 * ⭐ ওয়াক-ইন টোকেনের সেবা শেষ — [[\App\Core\Engines\Queue\QueueEngine::finish()]] জমা হওয়ার পরে ডাকে।
 *
 * ⓘ বিউটিতে: সেবার রেসিপির মাল মজুদ থেকে ([[\App\Core\Engines\Backbar\BackbarEngine::consumeTicket()]], abos-64)। ভুল হলে টোকেন থামে না।
 */
interface TicketDone
{
    public function done(int $ticketId): void;
}
