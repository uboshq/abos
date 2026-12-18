<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\CustomerSalesPapers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** বিক্রয় বন্ধ — বিল, আদায়, ফেরত কিছুই নেই, ক্রেতাও নেই ([[CustomerSalesPapers]]) */
final class NoCustomerSalesPapers implements CustomerSalesPapers
{
    public function buyersSince(int $companyId, string $since): ?Builder
    {
        return null;
    }

    public function buyerBranchesSince(int $companyId, string $since): array
    {
        return [];
    }

    public function billFigures(string $since, string $until, ?int $customerId = null): array
    {
        return [];
    }

    public function timeline(int $customerId, array $statuses, ?CarbonImmutable $from, ?CarbonImmutable $to, int $limit): array
    {
        return [];
    }

    public function isConfirmedBillOf(int $invoiceId, int $companyId, int $customerId, int $branchId): bool
    {
        return false;
    }

    public function confirmedBills(int $companyId, int $customerId, int $branchId, int $limit = 50): array
    {
        return [];
    }

    public function billNo(int $invoiceId): ?string
    {
        return null;
    }

    public function isLiveReturnOf(int $returnId, int $companyId, int $customerId): bool
    {
        return false;
    }

    public function returns(array $ids): array
    {
        return [];
    }

    public function returnsSince(int $companyId, int $customerId, CarbonImmutable $since, Builder $taken, int $limit = 20): array
    {
        return [];
    }
}
