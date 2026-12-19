<?php

declare(strict_types=1);

namespace App\Modules\Beauty\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Engines\Consent\ConsentEngine;
use App\Core\Support\TokenDoorKey;
use App\Modules\Beauty\Models\Consent;

/**
 * Beauty consent form on the guest's phone ([[\App\Http\Middleware\TokenDoor]]): the key is the link's random 48-letter token,
 * only its sha256 is kept. An unsigned link past its date, or one a newer link replaced, does not open; a signed one opens to
 * say "signed" only.
 */
final class BeautyConsentLinkDoor implements OpensByToken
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
        return '/^[A-Za-z0-9]{48}$/';
    }

    public function reason(): string
    {
        return 'Beauty consent form on the guest\'s phone: that one form\'s questions, the answers and the signature are written, never read back; a signed form shows only "signed"';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $consent = Consent::query()->withoutGlobalScopes()->where('token_hash', ConsentEngine::hash($token))->first(['id', 'company_id', 'branch_id', 'signed_at', 'expires_at']);
        if ($consent === null || ($consent->signed_at === null && ($consent->expires_at === null || $consent->expires_at->isPast()))) {
            return null;
        }

        return new TokenDoorKey((int) $consent->company_id, $consent->branch_id !== null ? (int) $consent->branch_id : null, (int) $consent->id);
    }
}
