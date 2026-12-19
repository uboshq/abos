<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\PartyMessages;
use App\Modules\Customer\Models\Customer;
use App\Modules\Service\Models\JobCard;

/**
 * ⭐ S5 — জব কার্ডের গ্রাহককে খাতার গ্রাহকের সাথে মেলানো, ফোন নম্বরে (পরিকল্পনার অংশ ৮: বিলে গ্রাহক)।
 *
 * ⛔ একই শাখার গ্রাহক — মালিকের নিয়ম: একই মানুষ প্রতিটা শাখায় আলাদা আইডি আর আলাদা হিসাব; অন্য শাখার খাতায় মেলানো নয়।
 * ⓘ একাধিক মিললে কাউকে বাছা হয় না (ভুল খাতায় টাকা ওঠার চেয়ে হাঁটা-গ্রাহক ভালো); কিছু না মিললে বিল হাঁটা-গ্রাহকে।
 */
final class CustomerMatch
{
    public function find(JobCard $job): ?int
    {
        $phone = PartyMessages::phone($job->customer_phone);
        if ($phone === null) {
            return null;
        }

        $tail = substr($phone, -10);
        $hits = Customer::query()
            // ⓘ the job's branch, or a customer of the whole company (branch empty) - before 20 Dec 2026 such a customer never
            //   matched and the bill went to the walk-in customer
            ->when($job->branch_id !== null, fn ($q) => $q->where(fn ($w) => $w->where('branch_id', $job->branch_id)->orWhereNull('branch_id')))
            ->where('phone', 'like', '%'.$tail)
            ->limit(5)->get(['id', 'phone'])
            ->filter(fn (Customer $c) => PartyMessages::phone($c->phone) === $phone);

        return $hits->count() === 1 ? (int) $hits->first()->id : null;
    }

    /** ⓘ এখনো বাঁধা না থাকলে বাঁধা — জমায় আর বিলে, দুইবারই চেষ্টা (মাঝে গ্রাহক খোলা হতে পারে) */
    public function link(JobCard $job): void
    {
        if ($job->customer_id !== null) {
            return;
        }

        $id = $this->find($job);
        if ($id !== null) {
            $job->forceFill(['customer_id' => $id])->save();
        }
    }
}
