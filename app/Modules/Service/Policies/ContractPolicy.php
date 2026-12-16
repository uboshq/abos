<?php

declare(strict_types=1);

namespace App\Modules\Service\Policies;

use App\Models\User;
use App\Modules\Service\Models\Contract;

/** ⭐ S6 — সেবা চুক্তি: দেখা জব দেখার চাবিতে, বানানো/চালু/বাতিল `service.contract.manage` */
class ContractPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('service.job.view');
    }

    public function view(User $user, Contract $contract): bool
    {
        return $user->can('service.job.view');
    }

    public function create(User $user): bool
    {
        return $user->can('service.contract.manage');
    }

    public function update(User $user, Contract $contract): bool
    {
        return $user->can('service.contract.manage') && $contract->status === Contract::DRAFT;
    }

    public function manage(User $user, Contract $contract): bool
    {
        return $user->can('service.contract.manage');
    }

    public function delete(User $user, Contract $contract): bool
    {
        return false;
    }
}
