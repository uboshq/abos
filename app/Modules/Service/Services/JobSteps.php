<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobStep;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১৭১ — জবের করণীয় ধাপ: যোগ, শেষ/আবার খোলা; বন্ধ জবে বদল নয়; এক জবে [[JobStep::MAX]]টা পর্যন্ত।
 * ⭐ ফাঁক ১৭২ — যন্ত্রের ধরনের ধাপের ছাঁচ: সেটিং `service.steps.{ধরন}` (প্রতি লাইনে একটা); "ছাঁচ থেকে আনুন" যা নেই কেবল সেগুলো যোগ করে।
 */
final class JobSteps
{
    public function add(JobCard $job, string $title, ?int $userId): JobStep
    {
        return DB::transaction(function () use ($job, $title, $userId): JobStep {
            $locked = $this->lockOpen($job);
            $title = mb_substr(trim($title), 0, 120);
            $have = JobStep::query()->where('job_card_id', $locked->id)->get(['title', 'position']);
            if ($have->count() >= JobStep::MAX) {
                throw ValidationException::withMessages(['title' => __('service::validation.steps_too_many', ['max' => JobStep::MAX])]);
            }
            if ($have->contains(fn (JobStep $s) => mb_strtolower($s->title) === mb_strtolower($title))) {
                throw ValidationException::withMessages(['title' => __('service::validation.step_twice')]);
            }

            return JobStep::query()->create(['job_card_id' => $locked->id, 'title' => $title,
                'position' => (int) $have->max('position') + 1, 'created_by' => $userId]);
        });
    }

    /** ⓘ শেষ হলে খোলে, খোলা হলে শেষ — কে আর কখন লেখা থাকে */
    public function toggle(JobCard $job, JobStep $step, ?int $userId): JobStep
    {
        return DB::transaction(function () use ($job, $step, $userId): JobStep {
            $locked = $this->lockOpen($job);
            /** @var JobStep $row */
            $row = JobStep::query()->where('job_card_id', $locked->id)->lockForUpdate()->findOrFail($step->id);
            $row->forceFill($row->isDone() ? ['done_at' => null, 'done_by' => null] : ['done_at' => Carbon::now(), 'done_by' => $userId])->save();

            return $row;
        });
    }

    /** @return int যতগুলো নতুন ধাপ যোগ হলো */
    public function fromTemplate(JobCard $job, ?int $userId): int
    {
        return DB::transaction(function () use ($job, $userId): int {
            $locked = $this->lockOpen($job);
            $have = JobStep::query()->where('job_card_id', $locked->id)->get(['title', 'position']);
            $known = $have->map(fn (JobStep $s) => mb_strtolower($s->title))->all();
            $position = (int) $have->max('position');
            $added = 0;
            foreach (self::template((string) $locked->device_type) as $title) {
                if (in_array(mb_strtolower($title), $known, true) || $have->count() + $added >= JobStep::MAX) {
                    continue;
                }
                JobStep::query()->create(['job_card_id' => $locked->id, 'title' => $title, 'position' => ++$position, 'created_by' => $userId]);
                $known[] = mb_strtolower($title);
                $added++;
            }

            return $added;
        });
    }

    /** ⓘ প্রস্তুত করার আগে খোলা ধাপ কয়টা ([[JobWorkflow::move()]] এটা দেখে) */
    public static function openCount(int $jobId): int
    {
        return JobStep::query()->where('job_card_id', $jobId)->whereNull('done_at')->count();
    }

    /** @return list<string> */
    public static function template(string $deviceType): array
    {
        $type = in_array($deviceType, JobCard::DEVICE_TYPES, true) ? $deviceType : 'other';
        $raw = (string) app(SettingsService::class)->get('service.steps.'.$type, '');
        $items = [];
        foreach (preg_split('/\R+/', $raw) ?: [] as $line) {
            $line = mb_substr(trim($line), 0, 120);
            if ($line !== '' && ! in_array(mb_strtolower($line), array_map('mb_strtolower', $items), true)) {
                $items[] = $line;
            }
        }

        return array_slice($items, 0, JobStep::MAX);
    }

    private function lockOpen(JobCard $job): JobCard
    {
        /** @var JobCard $locked */
        $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
        if (! $locked->isOpen() || $locked->status === JobCard::READY) {
            throw ValidationException::withMessages(['title' => __('service::validation.steps_job_closed')]);
        }

        return $locked;
    }
}
