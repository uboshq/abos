<?php

declare(strict_types=1);

namespace App\Modules\Service\Policies;

use App\Models\User;
use App\Modules\Service\Models\Loaner;

/** ⭐ S6 — লোনারের তালিকা: দেখা জব দেখার চাবিতে, বদলানো `service.logistics.manage`; মোছা নয় — বাতিল করা যায় */
class LoanerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('service.job.view');
    }

    public function view(User $user, Loaner $loaner): bool
    {
        return $user->can('service.job.view');
    }

    public function create(User $user): bool
    {
        return $user->can('service.logistics.manage');
    }

    public function update(User $user, Loaner $loaner): bool
    {
        return $user->can('service.logistics.manage');
    }

    public function delete(User $user, Loaner $loaner): bool
    {
        return false;
    }
}
