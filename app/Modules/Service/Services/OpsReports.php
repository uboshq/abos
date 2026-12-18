<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\ViewedBranch;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের দশম তালিকা — কাজ চালানোর রিপোর্ট (দেখার শাখার): খোলা কাজের বয়স (ফাঁক ২৪৬), আর পরের ফাঁকগুলোর হিসাব।
 */
final class OpsReports
{
    /** ⓘ বয়সের ঘর (দিন, নিচের সীমা) */
    public const BUCKETS = ['0_2' => 0, '3_7' => 3, '8_14' => 8, '15_30' => 15, '31_' => 31];

    /**
     * ⭐ ফাঁক ২৪৬ — খোলা কাজের বয়স (RepairShopr-এর "ticket aging"): জমা থেকে আজ পর্যন্ত দিন, ধাপ × বয়সের ঘরে কাজের সংখ্যা,
     *   সারি আর কলামের মোট; সবচেয়ে পুরনো ২০টা কাজ।
     *
     * @return array{grid: array<string, array<string, int>>, cols: array<string, int>, total: int, oldest: \Illuminate\Support\Collection<int, JobCard>}
     */
    public function aging(): array
    {
        $today = Carbon::today();
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereIn('status', JobCard::OPEN_STATES)
            ->get(['id', 'status', 'received_at']);
        $bucket = function (JobCard $j) use ($today): string {
            $days = (int) $j->received_at->copy()->startOfDay()->diffInDays($today);
            $key = '0_2';
            foreach (self::BUCKETS as $k => $min) {
                if ($days >= $min) {
                    $key = $k;
                }
            }

            return $key;
        };
        $grid = [];
        foreach (JobCard::OPEN_STATES as $s) {
            $grid[$s] = array_fill_keys(array_keys(self::BUCKETS), 0);
        }
        $cols = array_fill_keys(array_keys(self::BUCKETS), 0);
        foreach ($jobs as $j) {
            $b = $bucket($j);
            $grid[$j->status][$b]++;
            $cols[$b]++;
        }

        return ['grid' => $grid, 'cols' => $cols, 'total' => $jobs->count(),
            'oldest' => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereIn('status', JobCard::OPEN_STATES)
                ->orderBy('received_at')->limit(20)->get(['id', 'document_no', 'customer_name', 'brand', 'model', 'status', 'received_at'])];
    }
}
