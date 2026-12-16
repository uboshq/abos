<?php

declare(strict_types=1);

namespace App\Modules\Service\Events;

use App\Modules\Service\Models\JobCard;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * ⭐ S6 ধাপ ৪ — জবের অবস্থা বদলালে (যে পথেই হোক: ধাপ, সম্মতি, বিল, হাতে দেওয়া) একবার।
 *
 * ⓘ CRM-এর টিকিট এটা শুনে নিজের টিকিট এগোয়: `$job->source === JobCard::FROM_CRM_TICKET` হলে `$job->source_ref` = টিকিটের নম্বর।
 * ⓘ লেনদেন পাকা হওয়ার পরেই ছাড়ে — ফিরে যাওয়া বদলের খবর যায় না।
 * ⓘ সার্ভিস CRM-কে চেনে না — কেবল ঘটনা ছাড়ে; CRM বন্ধ থাকলে কেউ শোনে না, কিছু ভাঙে না।
 */
final class JobCardStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly JobCard $job, public readonly ?string $from, public readonly string $to) {}
}
