<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\TokenDoors;

use App\Core\Contracts\StaysOpenForAClosedCompany;
use App\Core\Support\TokenDoorKey;
use App\Modules\SalesIntel\Models\Connect\ApiKey;

/**
 * The depot owner's consent link (/sales-intel/consent/{token}; 20 Dec 2026, excuses): the key is the 48-character consent
 * token, kept only as sha256 ([[ApiKey::findByConsent()]]). [[TokenDoor]] then asks the company open and Sales Intel on and
 * licensed - 404 for all alike.
 */
final class DepotConsentDoor implements StaysOpenForAClosedCompany
{
    public function module(): string
    {
        return 'sales_intel';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{'.ApiKey::CONSENT_TOKEN_LENGTH.'}$/';
    }

    public function reason(): string
    {
        return 'A depot owner says yes or no to sharing their figures with the company - only that one key\'s consent: '
            .'the page shows what is asked, the answer changes only that key\'s consent';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $key = ApiKey::findByConsent($token);

        return $key === null ? null : new TokenDoorKey((int) $key->company_id, null, $key);
    }
}
