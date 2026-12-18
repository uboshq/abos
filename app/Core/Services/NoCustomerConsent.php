<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\CustomerConsent;

/** ⓘ সম্মতির খাতা (CRM) নেই — "জানা নেই" ([[CustomerConsent]]) */
final class NoCustomerConsent implements CustomerConsent
{
    public function allows(int $customerId, string $channel): ?bool
    {
        return null;
    }
}
