<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\DealLines;
use App\Models\User;

/** বিক্রয় বন্ধ — সুযোগ নেই ([[DealLines]]) */
final class NoDealLines implements DealLines
{
    public function deal(User $user, int $id): ?array
    {
        return null;
    }

    public function deals(User $user, array $ids): array
    {
        return [];
    }

    public function idOf(User $user, string $documentNo): ?int
    {
        return null;
    }
}
