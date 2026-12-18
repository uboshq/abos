<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\SalesHandover;
use App\Models\User;
use InvalidArgumentException;

/** বিক্রয় বন্ধ — হাতবদলের কিছু নেই ([[SalesHandover]]) */
final class NoSalesHandover implements SalesHandover
{
    public function openOf(User $actor, int $userId): ?array
    {
        return null;
    }

    public function handOver(User $actor, int $fromUserId, int $toUserId, bool $leads, bool $deals): array
    {
        throw new InvalidArgumentException('Sales is switched off — there is nothing to hand over.');
    }

    public function receivers(): array
    {
        return [];
    }
}
