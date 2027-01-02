<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\SisterTrades;

final class NoSisterTrades implements SisterTrades
{
    public function links(array $companyIds): array
    {
        return [];
    }

    public function unrealisedProfit(array $companyIds, string $on): string
    {
        return '0';
    }
}
