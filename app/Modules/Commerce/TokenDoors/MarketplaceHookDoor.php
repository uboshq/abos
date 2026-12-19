<?php

declare(strict_types=1);

namespace App\Modules\Commerce\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Commerce\Models\MarketplaceLink;

/**
 * A Shopify/WooCommerce shop's new order (POST /api/commerce/marketplace/{token}; 20 Dec 2026, excuses): the key is the link's
 * 40-character hook token. [[TokenDoor]] then asks the company open and Commerce on and licensed - 404 for all alike;
 * [[MarketplaceHookController]] still checks the body's HMAC signature (401).
 */
final class MarketplaceHookDoor implements OpensByToken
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
        return 'An outside shop (Shopify or WooCommerce) sends a new order - signed with the link\'s own secret; places that one order '
            .'once, nothing can be read back';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $link = MarketplaceLink::acrossAllCompanies()->where('hook_token', $token)->whereIn('kind', ['shopify', 'woocommerce'])->first();

        return $link === null ? null : new TokenDoorKey((int) $link->company_id, null, $link);
    }
}
