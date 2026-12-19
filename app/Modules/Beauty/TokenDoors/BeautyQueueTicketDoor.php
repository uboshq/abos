<?php

declare(strict_types=1);

namespace App\Modules\Beauty\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Beauty\Models\QueueTicket;

/**
 * Beauty walk-in's own token page ([[\App\Http\Middleware\TokenDoor]]): the key is the ticket's public id (a random uuid the
 * guest got on joining), never its row number.
 */
final class BeautyQueueTicketDoor implements OpensByToken
{
    public function module(): string
    {
        return 'beauty';
    }

    public function tokenParameter(): string
    {
        return 'ticket';
    }

    public function shape(): string
    {
        return '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';
    }

    public function reason(): string
    {
        return 'Beauty walk-in\'s own token: the token number, how many are ahead and the minutes to wait; no name, phone or anyone else\'s ticket';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $ticket = QueueTicket::query()->withoutGlobalScopes()->where('public_id', $token)->first(['id', 'company_id', 'branch_id']);

        return $ticket === null ? null : new TokenDoorKey((int) $ticket->company_id, (int) $ticket->branch_id, (int) $ticket->id);
    }
}
