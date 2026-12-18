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

    /**
     * ⭐ ফাঁক ২৪৮ — মডেল ধরে যন্ত্রাংশের ব্যবহার (RepairShopr-এর "parts usage by device"): সময়ে দেওয়া কাজের যন্ত্রাংশের সারি
     *   (গ্রাহকের নিজের যন্ত্রাংশ বাদ) — ব্র্যান্ড + মডেল + যন্ত্রাংশ ধরে কয়টা কাজে, কত পরিমাণ, কত টাকা (bcmath); বেশি কাজের আগে, ৫০টা।
     *   মজুদ কেনার পরিকল্পনার জন্য। দেখার শাখার কাজ।
     *
     * @return array{rows: \Illuminate\Support\Collection<int, array{brand: string, model: string, part: string, jobs: int, qty: string, amount: string}>, qty: string, amount: string}
     */
    public function partsByModel(Carbon $from, Carbon $to): array
    {
        $lines = \App\Modules\Service\Models\QuoteLine::query()->where('kind', \App\Modules\Service\Models\QuoteLine::PART)->where('customer_supplied', false)
            ->whereIn('job_card_id', ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('status', JobCard::DELIVERED)
                ->whereBetween('delivered_at', [$from, $to])->select('id'))
            ->with(['jobCard' => fn ($q) => $q->withoutGlobalScope('user-branch')->select(['id', 'brand', 'model']), 'product:id,name'])
            ->get(['id', 'job_card_id', 'product_id', 'description', 'qty', 'amount']);
        $rows = $lines->groupBy(fn ($l) => mb_strtolower(trim((string) $l->jobCard?->brand).'|'.trim((string) $l->jobCard?->model).'|'.($l->product_id ?? trim((string) $l->description))))
            ->map(fn ($g) => [
                'brand' => (string) ($g->first()->jobCard?->brand ?: '—'), 'model' => (string) ($g->first()->jobCard?->model ?: '—'),
                'part' => (string) ($g->first()->product?->name ?? $g->first()->description),
                'jobs' => $g->pluck('job_card_id')->unique()->count(),
                'qty' => (string) $g->reduce(fn (string $s, $l) => bcadd($s, (string) $l->qty, 4), '0'),
                'amount' => (string) $g->reduce(fn (string $s, $l) => bcadd($s, (string) $l->amount, 4), '0'),
            ])->sortByDesc('jobs')->take(50)->values();

        return ['rows' => $rows, 'qty' => (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['qty'], 4), '0'),
            'amount' => (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['amount'], 4), '0')];
    }

    /**
     * ⭐ ফাঁক ২৭৪ — ব্যর্থ আর বাতিল ভিজিট (Salesforce FSM-এর "incomplete appointments"): সময়ে শেষ হওয়া ব্যর্থ/বাতিল ভিজিট কারণসহ,
     *   টেকনিশিয়ান ধরে সংখ্যা, গ্রাহকের দোষে জরিমানা হওয়া কয়টা আর তার মোট (bcmath)। দেখার শাখার ভিজিট।
     *
     * @return array{rows: \Illuminate\Support\Collection<int, \App\Modules\Service\Models\FieldVisit>, failed: int, cancelled: int, charged: int, penalty: string, techs: \Illuminate\Support\Collection<int, array{technician: string, failed: int, cancelled: int}>}
     */
    public function lostVisits(Carbon $from, Carbon $to): array
    {
        $FV = \App\Modules\Service\Models\FieldVisit::class;
        $rows = ViewedBranch::narrow($FV::query(), 'svc_field_visits.branch_id')->whereIn('state', [$FV::FAILED, $FV::CANCELLED])
            ->whereBetween('finished_at', [$from, $to])->with(['technician.user', 'job'])->orderByDesc('finished_at')->limit(500)->get();
        $charged = $rows->filter(fn ($v) => $v->penalty !== null && bccomp((string) $v->penalty, '0', 4) > 0);

        return [
            'rows' => $rows,
            'failed' => $rows->where('state', $FV::FAILED)->count(),
            'cancelled' => $rows->where('state', $FV::CANCELLED)->count(),
            'charged' => $charged->count(),
            'penalty' => (string) $charged->reduce(fn (string $s, $v) => bcadd($s, (string) $v->penalty, 4), '0'),
            'techs' => $rows->groupBy('technician_id')->map(fn ($g) => ['technician' => $g->first()->technician?->name() ?? '—',
                'failed' => $g->where('state', $FV::FAILED)->count(), 'cancelled' => $g->where('state', $FV::CANCELLED)->count()])
                ->sortByDesc(fn ($r) => $r['failed'] + $r['cancelled'])->values(),
        ];
    }
}
