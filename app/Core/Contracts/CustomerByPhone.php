<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * One customer per company, found by phone (Beauty owner rule, 19 Dec): the phone is brought to one shape first, then the
 * whole company is searched — never one branch. A new customer is made through the Customer module's own path.
 * Implemented by Beauty ([[\App\Modules\Beauty\Customers\CustomerByPhoneLookup]]); CRM extends it (home branch, prepaid).
 */
interface CustomerByPhone
{
    /** @return int the customer id */
    public function forPhone(int $companyId, string $phone, ?string $name, int $branchId): int;
}
