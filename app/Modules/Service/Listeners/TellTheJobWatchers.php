<?php

declare(strict_types=1);

namespace App\Modules\Service\Listeners;

use App\Core\Services\NotificationService;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Modules\Service\Events\JobStageMoved;
use App\Modules\Service\Models\JobWatcher;

/**
 * ⭐ সার্ভিসের ফাঁক ১৮৯ — নজরে রাখা জবের ধাপ বদলালে নজরদারদের খবর (যিনি নিজে বদলালেন তিনি বাদ)।
 * ⓘ জব আর দেখতে না পারলে (চাবি বা শাখা গেছে) খবর নয় — খবরে জবের কথা থাকে।
 */
final class TellTheJobWatchers
{
    public function handle(JobStageMoved $event): void
    {
        $job = \App\Modules\Service\Models\JobCard::acrossBranches()->withoutGlobalScopes()->find($event->jobId());
        if ($job === null) {
            return;
        }
        CompanyContext::forCompany((int) $job->company_id, function () use ($job, $event): void {
            $me = Actor::userId();
            $rows = JobWatcher::query()->with('user')->where('job_card_id', $job->id)
                ->when($me !== null, fn ($q) => $q->where('user_id', '!=', $me))->get();
            foreach ($rows as $row) {
                $user = $row->user;
                if ($user === null || ! $user->can('view', $job)) {
                    continue;
                }
                app(NotificationService::class)->send($user, 'service.job_watched',
                    __('service::notify.job_watched', ['no' => $job->document_no, 'state' => __('service::field.state_is.'.$event->to())]),
                    (string) $job->customer_name.' · '.$job->deviceName(),
                    route('service.job.show', ['job' => $job->id]),
                    key: 'svc-watch:'.$job->id.':'.$event->to().':'.$row->user_id.':'.now()->timestamp, about: $job);
            }
        });
    }
}
