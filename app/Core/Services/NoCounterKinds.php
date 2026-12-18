<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\CounterKinds;

/** ⓘ Pos বন্ধ — কাউন্টারের কোনো ধরন চালু নয় ([[CounterKinds]]). */
final class NoCounterKinds implements CounterKinds
{
    public function isPharmacy(?int $branchId, ?int $tillId = null): bool
    {
        return false;
    }
}
