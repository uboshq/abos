<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\CustomerServiceContracts;

/**
 * সেবা মডিউল নেই — কারো চুক্তি নেই ([[CustomerServiceContracts]])।
 */
final class NoCustomerServiceContracts implements CustomerServiceContracts
{
    public function activeOn(int $customerId, string $date): ?array
    {
        return null;
    }

    public function one(int $contractId): ?array
    {
        return null;
    }

    public function ofCustomer(int $customerId): array
    {
        return [];
    }

    public function endingBetween(int $companyId, string $from, string $to): array
    {
        return [];
    }
}
