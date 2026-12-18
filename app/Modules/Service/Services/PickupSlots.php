<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Support\OpenHours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৫ — যন্ত্র নিতে আসার সময়-স্লট (RepairDesk/Shopmonkey "pickup scheduling"):
 *   প্রস্তুত কাজের ট্র্যাক পাতায় পরের ৩ খোলা দিনের স্লট; প্রতি স্লটে সর্বোচ্চ `service.pickup_slot_capacity` জন।
 *   ⓘ সেটিং `service.pickup_slots` বন্ধ থাকলে (ডিফল্ট) কিছুই দেখায় না। ⓘ এক ঘণ্টার আগের স্লট দেওয়া হয় না।
 *   ⛔ ভরা স্লট — শাখার প্রস্তুত কাজগুলোয় তালা দিয়ে গুনে তবে বসানো (দুজন একসাথে শেষ জায়গা নিতে পারেন না)।
 */
final class PickupSlots
{
    public function __construct(private readonly SettingsService $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('service.pickup_slots', false);
    }

    /** @return Collection<int, Carbon> */
    public function offered(JobCard $job, ?Carbon $now = null): Collection
    {
        if (! $this->enabled() || $job->status !== JobCard::READY) {
            return collect();
        }
        $now ??= Carbon::now();
        $step = max(15, (int) $this->settings->get('service.pickup_slot_minutes', 30));
        $earliest = $now->copy()->addHour();
        $taken = $this->taken((int) $job->branch_id, $now, $now->copy()->addDays(10), (int) $job->id);
        $cap = $this->capacity();
        $slots = collect();
        $day = $now->copy()->startOfDay();
        for ($open = 0, $guard = 0; $open < 3 && $guard < 14; $guard++, $day = $day->copy()->addDay()) {
            $window = OpenHours::window($day);
            if ($window === null) {
                continue;
            }
            $open++;
            for ($t = $window[0]->copy(); $t->copy()->addMinutes($step)->lte($window[1]); $t = $t->copy()->addMinutes($step)) {
                if ($t->gte($earliest) && ($taken[$t->format('Y-m-d H:i')] ?? 0) < $cap) {
                    $slots->push($t->copy());
                }
            }
        }

        return $slots;
    }

    public function book(JobCard $job, string $slot): JobCard
    {
        return DB::transaction(function () use ($job, $slot): JobCard {
            // ⓘ রিভিউ (abos-64): শাখার সারিতে তালা — শাখায় তখনো কারও সময় না থাকলেও একসাথে দুজন বসাতে পারেন না
            \App\Models\Branch::query()->whereKey((int) $job->branch_id)->lockForUpdate()->first(['id']);
            /** @var JobCard $locked */
            $locked = JobCard::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($job->id);
            // ⓘ শাখার যে কাজগুলোয় এই সময় বাছা — তালা দিয়ে, তারপর গোনা
            JobCard::query()->withoutGlobalScopes()->where('company_id', $locked->company_id)->where('branch_id', $locked->branch_id)
                ->whereNotNull('pickup_slot_at')->lockForUpdate()->get(['id']);
            $pick = $this->offered($locked)->first(fn (Carbon $c) => $c->format('Y-m-d H:i') === $slot);
            if ($pick === null) {
                throw ValidationException::withMessages(['slot' => __('service::validation.pickup_slot_gone')]);
            }
            $locked->forceFill(['pickup_slot_at' => $pick])->save();

            return $locked;
        });
    }

    /** @return array<string, int> "Y-m-d H:i" => কয়জন (এই কাজ বাদে) */
    private function taken(int $branchId, Carbon $from, Carbon $to, int $except): array
    {
        return JobCard::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('status', JobCard::READY)
            ->whereKeyNot($except)->whereBetween('pickup_slot_at', [$from, $to])->pluck('pickup_slot_at')
            ->countBy(fn ($at) => Carbon::parse($at)->format('Y-m-d H:i'))->all();
    }

    private function capacity(): int
    {
        return max(1, (int) $this->settings->get('service.pickup_slot_capacity', 3));
    }
}
