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
}
