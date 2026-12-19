<?php

declare(strict_types=1);

namespace App\Modules\Beauty\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Beauty\Services\Digital\PayLinks;

/**
 * Beauty D3 - the pay link's door ([[\App\Http\Middleware\TokenDoor]]): the key is the link's random 40-letter token, only
 * its sha256 is kept. A cancelled link, or an expired one that was never paid, does not open; a paid link opens to show it paid.
 */
final class BeautyPayLinkDoor implements OpensByToken
{
    public function module(): string
    {
        return 'beauty';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'Beauty pay link (a booking\'s deposit or balance, or a web order) - shows only that booking\'s lines or that order, and the amount (ours), starts a try at the company gateway';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $link = app(PayLinks::class)->forToken($token);

        if ($link === null || $link->cancelled_at !== null || ($link->paid_at === null && $link->expires_at !== null && $link->expires_at->isPast())) {
            return null;
        }

        return new TokenDoorKey((int) $link->company_id, (int) $link->branch_id, $link);
    }
}
