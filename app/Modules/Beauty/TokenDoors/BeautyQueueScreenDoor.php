<?php

declare(strict_types=1);

namespace App\Modules\Beauty\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Models\Setting;

/**
 * Beauty walk-in queue TV and the door QR ([[\App\Http\Middleware\TokenDoor]]): the key is the company's random 40-letter
 * queue key (setting beauty.queue_token, made by the desk). A new key shuts the old address; an empty key opens nothing.
 */
final class BeautyQueueScreenDoor implements OpensByToken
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
        return 'Beauty queue TV and the door QR: only token numbers, the chair called and minutes to wait, never a name or phone; the QR form takes a name and phone to issue one token (three a day per phone)';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $companyId = Setting::query()->withoutGlobalScopes()->where('key', 'beauty.queue_token')->where('value', $token)->value('company_id');

        return $companyId === null ? null : new TokenDoorKey((int) $companyId, null);
    }
}
