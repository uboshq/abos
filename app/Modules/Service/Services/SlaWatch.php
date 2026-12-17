<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\NotificationService;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * ⭐ সার্ভিসের ফাঁক ৫ (১৮ ডিসেম্বর ২০২৬) — SLA-র সময় পেরোনোর আগে আর পরে খবর, আর দায়িত্ব ওপরে (ServiceTitan / Zoho FSM /
 *   SAP Service-এর "SLA escalation")।
 *
 *     ১ · আগাম সতর্ক   — সময় ফুরোতে `service.sla.warn_minutes` বাকি: কাজের টেকনিশিয়ান
 *     ২ · পেরিয়েছে     — টেকনিশিয়ান + যাঁরা কাজ ভাগ করেন (`service.job.assign`)
 *     ৩ · ওপরে          — পেরিয়ে `service.sla.escalate_after` ঘণ্টা: সার্ভিসের ম্যানেজার (`service.settings.manage`)
 *
 * ⓘ প্রতিটা ধাপে একবারই — কার্ডের `sla_alert` আর খবরের চাবি (ধাপে ঢোকার সময় সহ) দুইটাই; ধাপ বদলালে আবার শূন্য থেকে
 *   ([[JobWorkflow::record()]])। ⓘ "প্রস্তুত" ধাপ বাদ — না নিতে আসা গ্রাহকের আলাদা পাহারা আছে (`service:uncollected`)।
 */
final class SlaWatch
{
    public const WARNED = 1;

    public const BREACHED = 2;

    public const ESCALATED = 3;

    public function __construct(private readonly SettingsService $settings, private readonly NotificationService $notify) {}

    /** @return array{warned: int, breached: int, escalated: int} এই কোম্পানিতে (চলতি CompanyContext) */
    public function run(?Carbon $now = null): array
    {
        $now ??= Carbon::now();
        $done = ['warned' => 0, 'breached' => 0, 'escalated' => 0];
        if (! (bool) $this->settings->get('service.enabled', false)) {
            return $done;
        }
        $warn = max(0, (int) $this->settings->get('service.sla.warn_minutes', 60));
        $after = max(0, (int) $this->settings->get('service.sla.escalate_after', 4));

        JobCard::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
            ->whereIn('status', array_values(array_diff(JobCard::OPEN_STATES, [JobCard::READY])))
            ->where('sla_alert', '<', self::ESCALATED)
            ->whereNotNull('stage_since')
            ->whereNull('hold_since')
            ->with(['technician' => fn ($q) => $q->withoutGlobalScopes(), 'contract']) // ⓘ ফাঁক ৭৩ — চুক্তির SLA
            ->orderBy('id')->chunkById(200, function ($jobs) use ($now, $warn, $after, &$done): void {
                foreach ($jobs as $job) {
                    $due = $job->slaDue();
                    if ($due === null) {
                        continue;
                    }
                    $level = (int) $job->sla_alert;
                    $over = $now->gt($due);

                    if ($over && $level < self::ESCALATED && $after > 0 && $now->gte(\App\Modules\Service\Support\OpenHours::add($due, $after))) {
                        $this->tell($job, 'escalated', $this->whoCan('service.settings.manage'), 'high');
                        $this->mark($job, self::ESCALATED);
                        $done['escalated']++;
                    } elseif ($over && $level < self::BREACHED) {
                        $this->tell($job, 'breached', $this->technicianOf($job)->merge($this->whoCan('service.job.assign')), 'high');
                        $this->mark($job, self::BREACHED);
                        $done['breached']++;
                    } elseif (! $over && $level < self::WARNED && $warn > 0 && $now->gte($due->copy()->subMinutes($warn))) {
                        $this->tell($job, 'warned', $this->technicianOf($job), 'normal');
                        $this->mark($job, self::WARNED);
                        $done['warned']++;
                    }
                }
            });

        return $done;
    }

    /** @param  Collection<int, User>  $people */
    private function tell(JobCard $job, string $what, Collection $people, string $priority): void
    {
        $due = $job->slaDue();
        $title = __('service::notify.sla_'.$what, [
            'no' => $job->document_no, 'stage' => __('service::field.state_is.'.$job->status),
            'due' => $due?->format('d/m H:i') ?? '—', 'device' => $job->deviceName(),
        ]);
        $url = Route::has('service.job.show') ? route('service.job.show', ['job' => $job->id]) : null;
        foreach ($people->unique('id') as $user) {
            $this->notify->send($user, 'service.sla_'.$what, $title, null, $url, priority: $priority,
                key: 'svc-sla:'.$job->id.':'.($due?->timestamp ?? $job->stage_since?->timestamp).':'.$what, about: $job);
        }
    }

    private function mark(JobCard $job, int $level): void
    {
        JobCard::query()->withoutGlobalScopes()->whereKey($job->id)->update(['sla_alert' => $level]);
    }

    /** @return Collection<int, User> */
    private function technicianOf(JobCard $job): Collection
    {
        $userId = $job->technician?->user_id;
        $user = $userId === null ? null : User::query()->where('is_active', true)->find($userId);

        return collect($user === null ? [] : [$user]);
    }

    /**
     * ⓘ `can()` ধরে — ব্যক্তির ব্যতিক্রমে কেড়ে নেওয়া অধিকার মানে খবর নয় ([[\App\Modules\Finance\Services\DueNotices]]-এর একই নিয়ম)।
     *
     * @return Collection<int, User>
     */
    private function whoCan(string $permission): Collection
    {
        return User::query()->where('is_active', true)
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->get()->filter(fn (User $u): bool => $u->can($permission))->values();
    }
}
