<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\PipelineFacts;
use App\Models\User;

/** ⓘ বিক্রয় বন্ধ — সুযোগ নেই, বদলও নেই ([[PipelineFacts]]) */
final class NoPipelineFacts implements PipelineFacts
{
    public function openDeals(User $user, ?int $ownerId = null): array
    {
        return [];
    }

    public function changes(User $user, string $from, string $to, ?int $ownerId = null): array
    {
        return [];
    }
}
