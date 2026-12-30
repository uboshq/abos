<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\SellersOwed;
use Closure;

/**
 * বিক্রয় বন্ধ — কোনো বিক্রেতার টাকা রাখা নেই ([[SellersOwed]])।
 */
final class NoSellersOwed implements SellersOwed
{
    public function kept(int $companyId, string $asOf, Closure $branches): array
    {
        return [];
    }
}
