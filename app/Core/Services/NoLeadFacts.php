<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\LeadFacts;
use App\Models\User;

/** ⓘ বিক্রয় বন্ধ — লিড নেই ([[LeadFacts]]) */
final class NoLeadFacts implements LeadFacts
{
    public function newLeads(User $user, string $from, string $to, ?int $ownerId = null): array
    {
        return [];
    }

    public function quality(User $user, ?int $ownerId, int $perPage, string $pageName): array
    {
        return ['total' => 0, 'average' => null, 'fill' => array_fill_keys(self::QUALITY_FIELDS, null),
            'rows' => new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage)];
    }

    public function quietOpenLeads(User $user, string $before, ?int $ownerId = null): array
    {
        return [];
    }
}
