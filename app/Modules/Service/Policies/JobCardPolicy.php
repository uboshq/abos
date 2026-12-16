<?php

declare(strict_types=1);

namespace App\Modules\Service\Policies;

use App\Models\User;
use App\Modules\Service\Models\JobCard;

class JobCardPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('service.job.view');
    }

    public function view(User $user, JobCard $job): bool
    {
        return $user->can('service.job.view');
    }

    public function create(User $user): bool
    {
        return $user->can('service.job.create');
    }

    public function update(User $user, JobCard $job): bool
    {
        return $user->can('service.job.update') && $job->isOpen();
    }

    /** ⓘ জব কার্ড মোছা যায় না — ভুল হলে বাতিল (S3, কাজের বোর্ডের সাথে) */
    public function delete(User $user, JobCard $job): bool
    {
        return false;
    }

    /** ⛔ পাসকোড দেখা — আলাদা চাবি, ডিফল্টে কেবল টেকনিশিয়ান আর ম্যানেজার; প্রতিবার দেখা অডিটে লেখা হয় */
    public function passcode(User $user, JobCard $job): bool
    {
        return $user->can('service.job.passcode') && $job->isOpen();
    }
}
