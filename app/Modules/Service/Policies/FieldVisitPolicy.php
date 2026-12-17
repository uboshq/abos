<?php

declare(strict_types=1);

namespace App\Modules\Service\Policies;

use App\Models\User;
use App\Modules\Service\Models\FieldVisit;

/**
 * ⭐ S6 ধাপ ৩ — মাঠের সেবা: সময় দেওয়া/বাতিল `service.field.manage`;
 * পথে/পৌঁছানো/শেষ — যে টেকনিশিয়ানের যাওয়া তিনি নিজে, অথবা ব্যবস্থাপক।
 */
class FieldVisitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('service.job.view');
    }

    public function view(User $user, FieldVisit $visit): bool
    {
        return $user->can('service.job.view');
    }

    public function create(User $user): bool
    {
        return $user->can('service.field.manage');
    }

    public function work(User $user, FieldVisit $visit): bool
    {
        return $visit->isOpen() && ($user->can('service.field.manage') || $visit->technician?->user_id === $user->id);
    }

    /** ⭐ ফাঁক ৭৭ — বাসাতেই টাকা: কেবল শেষ হওয়া ভিজিট; ভিজিটের টেকনিশিয়ান বা মাঠের ব্যবস্থাপক (বিলের চাবি আলাদা লাগে) */
    public function collect(User $user, FieldVisit $visit): bool
    {
        return $visit->state === FieldVisit::DONE && ($user->can('service.field.manage') || $visit->technician?->user_id === $user->id);
    }

    public function cancel(User $user, FieldVisit $visit): bool
    {
        return $visit->isOpen() && $user->can('service.field.manage');
    }

    public function update(User $user, FieldVisit $visit): bool
    {
        return false;
    }

    public function delete(User $user, FieldVisit $visit): bool
    {
        return false;
    }
}
