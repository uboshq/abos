<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\Actor;
use App\Modules\Service\Models\CommissionPayout;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৩ — কমিশনের হিসাব-পাতায় "দেওয়া হয়েছে" ([[CommissionPayout]])।
 *   ⓘ কাজগুলোয় তালা দিয়ে আবার হিসাব — একই কাজ দুই পাতায় দুবার দেওয়া যায় না (দুজন একসাথে চাপলেও)।
 *   ⓘ খাতায় কিছু লেখে না; টাকা দেওয়া হিসাবের ভাউচারে।
 */
final class CommissionPayouts
{
    public function __construct(private readonly ServiceReports $reports) {}

    public function pay(Technician $technician, Carbon $from, Carbon $to, ?string $note): CommissionPayout
    {
        return DB::transaction(function () use ($technician, $from, $to, $note): CommissionPayout {
            // ⓘ রিভিউ (abos-64): প্রথম পড়াটাই তালা-পড়া — সাধারণ SELECT আগে হলে MySQL-এর snapshot পুরনো থেকে যায়, দ্বিতীয়জন পুরনো ছবি দেখে
            JobCard::query()->where('technician_id', $technician->id)->whereNull('commission_payout_id')->lockForUpdate()->get(['id']);
            $rows = $this->reports->commissionJobs((int) $technician->id, $from, $to);
            $amount = (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['incentive'], 4), '0');
            if ($rows->isEmpty() || bccomp($amount, '0', 4) <= 0) {
                throw ValidationException::withMessages(['technician_id' => __('service::validation.commission_nothing')]);
            }
            $payout = CommissionPayout::query()->create(['technician_id' => $technician->id, 'period_from' => $from->toDateString(), 'period_to' => $to->toDateString(),
                'jobs' => $rows->count(), 'amount' => $amount, 'note' => $note, 'paid_by' => Actor::userId(), 'paid_at' => Carbon::now(), 'branch_id' => $technician->branch_id]);
            $jobs = JobCard::query()->whereKey($rows->pluck('id')->all())->whereNull('commission_payout_id')->lockForUpdate()->get();
            if ($jobs->count() !== $rows->count()) {
                throw ValidationException::withMessages(['technician_id' => __('service::validation.commission_nothing')]);
            }
            foreach ($jobs as $job) {
                $job->forceFill(['commission_payout_id' => $payout->id])->save();
            }

            return $payout;
        });
    }
}
