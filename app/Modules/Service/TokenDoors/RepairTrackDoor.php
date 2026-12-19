<?php

declare(strict_types=1);

namespace App\Modules\Service\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Service\Models\JobCard;

/**
 * The repair's status link (/repair/{code}; 20 Dec 2026, excuses): the key is the job card's public id, reached only from the
 * job number + phone search or the link sent to the customer. [[TokenDoor]] then asks the company open, the job's branch active
 * and Service on and licensed - 404 for all alike.
 */
final class RepairTrackDoor implements OpensByToken
{
    public function module(): string
    {
        return 'service';
    }

    public function tokenParameter(): string
    {
        return 'code';
    }

    public function shape(): string
    {
        return '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
    }

    public function reason(): string
    {
        return 'The repair\'s status link - only that job: its status and notes for the customer, its photos, the quote consent, '
            .'the rating after delivery and the pickup code; nothing else of the company';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $job = JobCard::query()->withoutGlobalScopes()->where('public_id', $token)->whereNull('deleted_at')->first();

        return $job === null ? null : new TokenDoorKey((int) $job->company_id, $job->branch_id === null ? null : (int) $job->branch_id, $job);
    }
}
