<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\CustomerMailHistory;
use Carbon\CarbonImmutable;

/** মেইল মডিউল নেই — গ্রাহকের পাতায় রাখা মেইলও নেই ([[CustomerMailHistory]]) */
final class NoCustomerMailHistory implements CustomerMailHistory
{
    public function forCustomer(int $customerId, ?CarbonImmutable $from, ?CarbonImmutable $to, int $limit): array
    {
        return [];
    }
}
