<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\LeaseCash;

final class NoLeaseCash implements LeaseCash
{
    public function cashPaid(string $from, string $to, ?int $branchId): string
    {
        return '0';
    }

    public function carryingOn(string $on): array
    {
        return ['asset' => '0', 'liability' => '0'];
    }
}
