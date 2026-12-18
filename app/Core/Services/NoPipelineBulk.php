<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\PipelineBulk;
use App\Models\User;

/** ⓘ বিক্রয় বন্ধ — বদলানোর মতো লিড বা সুযোগ নেই ([[PipelineBulk]]) */
final class NoPipelineBulk implements PipelineBulk
{
    public function choices(): array
    {
        return ['statuses' => [], 'sources' => [], 'stages' => []];
    }

    public function findLeads(User $user, array $filter): array
    {
        return [];
    }

    public function findDeals(User $user, array $filter): array
    {
        return [];
    }

    public function changeLeads(User $user, array $ids, array $change): array
    {
        return ['done' => 0, 'skipped' => []];
    }

    public function changeDeals(User $user, array $ids, array $change): array
    {
        return ['done' => 0, 'skipped' => []];
    }
}
