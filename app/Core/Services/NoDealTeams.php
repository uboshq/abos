<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\DealTeams;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** CRM বন্ধ — দল নেই; সুযোগ দেখেন কেবল নিজের বিক্রয়কর্মী আর ম্যানেজার ([[DealTeams]]) */
final class NoDealTeams implements DealTeams
{
    public function widen(Builder $query, User $user): void {}

    public function mayEdit(User $user, int $opportunityId, ?int $customerId): bool
    {
        return false;
    }
}
