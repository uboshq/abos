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

    /** ⓘ টেকনিশিয়ান দেওয়া বা বদলানো — সাধারণত ম্যানেজার/সার্ভিস ডেস্ক */
    public function assign(User $user, JobCard $job): bool
    {
        return $user->can('service.job.assign') && $job->isOpen();
    }

    /** ⓘ রোগনির্ণয় আর খরচের প্রস্তাব — টেকনিশিয়ান */
    public function diagnose(User $user, JobCard $job): bool
    {
        return $user->can('service.job.diagnose') && $job->isOpen();
    }

    /** ⓘ গ্রাহকের সম্মতি লেখা — ফোনে বা দোকানে; কে নিলেন তা কার্ডে থাকে */
    public function consent(User $user, JobCard $job): bool
    {
        return $user->can('service.job.consent') && $job->status === JobCard::AWAITING_CONSENT;
    }

    /** ⓘ ব্র্যান্ডে পাঠানো, ফেরত নেওয়া, দাবি — ম্যানেজার আর ডেস্ক */
    public function rma(User $user, JobCard $job): bool
    {
        return $user->can('service.job.rma');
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

    /** ⭐ S4 — বিল বানানো আর হাতে দেওয়া, কেবল প্রস্তুত কাজে */
    public function bill(User $user, JobCard $job): bool
    {
        return $user->can('service.job.bill') && $job->status === JobCard::READY;
    }

    /** ⭐ ফাঁক ১১৪ (sv22) — বদলি যন্ত্র: বিলের চাবি, কিন্তু যেকোনো খোলা ধাপে, আর কেবল বিনা টাকার (ওয়ারেন্টির) কাজে */
    public function exchange(User $user, JobCard $job): bool
    {
        return $user->can('service.job.bill') && $job->isOpen() && $job->isWarrantyLike();
    }

    /** ⭐ S6 — লোনার দেওয়া-ফেরা আর আনা-নেওয়া, খোলা কাজে */
    public function logistics(User $user, JobCard $job): bool
    {
        return $user->can('service.logistics.manage') && ($job->isOpen() || $job->status === JobCard::READY);
    }
}
