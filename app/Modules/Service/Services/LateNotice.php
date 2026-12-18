<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ সার্ভিসের ফাঁক ১৯৩ — কথার দিন পেরিয়ে গেছে অথচ কাজ প্রস্তুত নয়: গ্রাহককে নিজে থেকে একটা SMS ("দেরি হচ্ছে, দুঃখিত"), তাঁর ভাষায়,
 *   দোকানের নিজের লেখা থাকলে সেটা ([[JobWorkflow::text()]] — অগ্রগতির SMS বন্ধ থাকলে বা ফোন না থাকলে কিছু যায় না)।
 * ⓘ সেটিং `service.sms.on_late` (ডিফল্ট বন্ধ)। একই কথার দিনে একবারই (`late_noticed_at`); নতুন দিন দিলে সেটা পেরোলে আবার।
 *   আটকে রাখা কাজ বা ব্র্যান্ডের কাছে থাকা কাজ নয় — সেখানে দেরি দোকানের হাতে নয়, আলাদা খবর যায়। কনসোল থেকে ([[ServiceLateNotice]])।
 */
final class LateNotice
{
    public const LIMIT = 500;

    public function __construct(private readonly SettingsService $settings, private readonly JobWorkflow $workflow) {}

    public function run(): int
    {
        if (! (bool) $this->settings->get('service.sms.on_late', false)) {
            return 0;
        }
        $today = Carbon::today()->toDateString();
        $ids = JobCard::query()->withoutGlobalScope('user-branch')
            ->whereIn('status', [JobCard::RECEIVED, JobCard::DIAGNOSING, JobCard::AWAITING_CONSENT, JobCard::AWAITING_PARTS, JobCard::IN_REPAIR, JobCard::QC])
            ->whereNull('hold_since')->whereNotNull('promised_on')->whereDate('promised_on', '<', $today)
            ->where(fn ($q) => $q->whereNull('late_noticed_at')->orWhereColumn('late_noticed_at', '<', 'promised_on'))
            ->orderBy('id')->limit(self::LIMIT)->pluck('id');
        $n = 0;
        foreach ($ids as $id) {
            $job = DB::transaction(function () use ($id, $today): ?JobCard {
                /** @var JobCard|null $locked */
                $locked = JobCard::query()->withoutGlobalScope('user-branch')->lockForUpdate()->find($id);
                if ($locked === null || $locked->promised_on === null || $locked->promised_on->toDateString() >= $today
                    || ($locked->late_noticed_at !== null && $locked->late_noticed_at->toDateString() >= $locked->promised_on->toDateString())) {
                    return null;
                }
                $locked->forceFill(['late_noticed_at' => Carbon::now()])->save();

                return $locked;
            });
            if ($job !== null) {
                $this->workflow->text($job, 'service::sms.running_late');
                $n++;
            }
        }

        return $n;
    }
}
