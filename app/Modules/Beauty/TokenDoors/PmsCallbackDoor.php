<?php

declare(strict_types=1);

namespace App\Modules\Beauty\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Beauty\Models\PmsLink;

/**
 * ⭐ হোটেলের PMS-এর ফিরতি খবরের দরজা ([[\App\Http\Middleware\TokenDoor]]; পরিকল্পনার সারি 95) — চাবি শাখার সংযোগের এলোমেলো টোকেন
 *   (P + 31 অক্ষর), কেবল চালু সংযোগে খোলে; পেছনে বডির HMAC আবার দেখা হয় ([[\App\Modules\Beauty\Http\Controllers\Api\PmsCallbackController]])।
 */
final class PmsCallbackDoor implements OpensByToken
{
    public function module(): string
    {
        return 'beauty';
    }

    public function tokenParameter(): string
    {
        return 'pmsToken';
    }

    public function shape(): string
    {
        return '/^P[A-Z0-9]{31}$/';
    }

    public function reason(): string
    {
        return 'Beauty spa room charges - the hotel PMS tells us a charge was taken or refused, by the branch link\'s random token; only a live link opens, and the body must carry the link\'s HMAC signature';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $link = PmsLink::query()->withoutGlobalScopes()->where('callback_token', $token)->where('enabled', true)->first();

        return $link === null ? null : new TokenDoorKey((int) $link->company_id, (int) $link->branch_id, $link);
    }
}
