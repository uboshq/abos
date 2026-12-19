<?php

declare(strict_types=1);

namespace App\Modules\Beauty\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Beauty\Services\Digital\StaffCalendar;

/**
 * Beauty plan row 18 - a professional's calendar feed door ([[\App\Http\Middleware\TokenDoor]]): the key is her link's random
 * 40-letter token, only its sha256 is kept. A replaced or removed link, or an inactive professional, does not open.
 */
final class BeautyStaffCalendarDoor implements OpensByToken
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
        return 'Beauty staff calendar feed (iCalendar) - read-only: that one professional\'s booking times, service and branch; no customer data';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $professional = app(StaffCalendar::class)->forToken($token);

        return $professional === null ? null : new TokenDoorKey((int) $professional->company_id, null, $professional);
    }
}
