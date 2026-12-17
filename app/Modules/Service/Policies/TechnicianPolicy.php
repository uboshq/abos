<?php

declare(strict_types=1);

namespace App\Modules\Service\Policies;

use App\Models\User;
use App\Modules\Service\Models\Technician;

class TechnicianPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('service.job.view');
    }

    public function view(User $user, Technician $technician): bool
    {
        return $user->can('service.job.view');
    }

    public function create(User $user): bool
    {
        return $user->can('service.technician.manage');
    }

    public function update(User $user, Technician $technician): bool
    {
        return $user->can('service.technician.manage');
    }

    /** ⓘ মোছা নয় — বন্ধ করা (পুরনো কাজের ইতিহাসে নাম থাকে) */
    public function delete(User $user, Technician $technician): bool
    {
        return false;
    }
}
