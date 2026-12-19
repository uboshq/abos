<?php

declare(strict_types=1);

namespace App\Modules\Commerce\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Commerce\Models\CourierAccount;

/**
 * A courier's status news (POST /api/commerce/courier/{courier}/{token}; 20 Dec 2026, excuses): the key is the courier account's
 * 40-character hook token. [[TokenDoor]] then asks the company open and Commerce on and licensed - 404 for all alike;
 * [[CourierHookController]] still matches the courier and its signature. An inactive account keeps hearing about parcels
 * already on the road, as before.
 */
final class CourierHookDoor implements OpensByToken
{
    public function module(): string
    {
        return 'commerce';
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
        return 'A courier tells where a parcel is - only moves that account\'s own parcels forward (the courier\'s signature checked); '
            .'nothing can be read back';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $account = CourierAccount::acrossAllCompanies()->where('hook_token', $token)->first();

        return $account === null ? null : new TokenDoorKey((int) $account->company_id, null, $account);
    }
}
