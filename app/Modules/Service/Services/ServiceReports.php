<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\DocumentStatus;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ⭐ S5 — সার্ভিসের রিপোর্ট (পরিকল্পনার অংশ ১২): খোলা কাজ ধাপ আর বয়স ধরে, TAT, SLA ভাঙা, টেকনিশিয়ান, যন্ত্রাংশের খরচ,
 *   ওয়ারেন্টি বনাম টাকার কাজ, ব্র্যান্ডের কাছে বাকি দাবি, আবার ফেরত আসার হার, গ্রাহকের মতামত।
 * ⓘ সব হিসাব জব কার্ড, তার ঘটনা আর বিক্রয়ের বিল থেকে — আলাদা কোনো খাতা নেই। শাখার দেয়াল কার্ডের নিজের স্কোপে।
 */
final class ServiceReports
{
    /** ⓘ বয়সের ভাগ, দিনে — মেরামতের দোকানের সাধারণ ভাগ */
    public const AGE_BUCKETS = ['0_1' => [0, 1], '2_3' => [2, 3], '4_7' => [4, 7], '8_plus' => [8, PHP_INT_MAX]];

    /** @return Collection<int, array{state: string, total: int, buckets: array<string, int>, breached: int}> */
    public function openByStage(): Collection
    {
        $jobs = JobCard::query()->whereIn('status', JobCard::OPEN_STATES)->get(['id', 'status', 'received_at', 'stage_since', 'express']);

        return collect(JobCard::OPEN_STATES)->map(function (string $state) use ($jobs) {
            $here = $jobs->where('status', $state);
            $buckets = [];
            foreach (self::AGE_BUCKETS as $key => [$from, $to]) {
                $buckets[$key] = $here->filter(function (JobCard $j) use ($from, $to) {
                    $age = $j->received_at === null ? 0 : (int) $j->received_at->diffInDays(now());

                    return $age >= $from && $age <= $to;
                })->count();
            }

            return ['state' => $state, 'total' => $here->count(), 'buckets' => $buckets,
                'breached' => $here->filter(fn (JobCard $j) => $j->slaBreached())->count()];
        })->filter(fn ($r) => $r['total'] > 0)->values();
    }

    /**
     * ⓘ TAT = জমা থেকে প্রথমবার "প্রস্তুত" — ঘণ্টায়; সময়সীমায় প্রস্তুত হওয়া কাজ ধরে।
     *
     * @return array{count: int, avg_hours: ?float, median_hours: ?float, within_promise: int}
     */
    public function turnaround(Carbon $from, Carbon $to): array
    {
        $ready = JobEvent::query()->where('to_state', JobCard::READY)->whereBetween('happened_at', [$from, $to])
            ->orderBy('happened_at')->get(['job_card_id', 'happened_at'])->unique('job_card_id');
        $jobs = JobCard::query()->whereIn('id', $ready->pluck('job_card_id'))->get(['id', 'received_at', 'promised_on'])->keyBy('id');

        $hours = [];
        $kept = 0;
        foreach ($ready as $e) {
            $job = $jobs->get($e->job_card_id);
            if ($job === null || $job->received_at === null) {
                continue;
            }
            $hours[] = round($job->received_at->diffInMinutes($e->happened_at) / 60, 1);
            if ($job->promised_on !== null && $e->happened_at->toDateString() <= $job->promised_on->toDateString()) {
                $kept++;
            }
        }
        sort($hours);
        $n = count($hours);

        return [
            'count' => $n,
            'avg_hours' => $n === 0 ? null : round(array_sum($hours) / $n, 1),
            'median_hours' => $n === 0 ? null : ($n % 2 === 1 ? $hours[intdiv($n, 2)] : round(($hours[$n / 2 - 1] + $hours[$n / 2]) / 2, 1)),
            'within_promise' => $kept,
        ];
    }

    /** @return Collection<int, array{technician: string, done: int, minutes: int, csat: ?float, comebacks: int}> */
    public function technicians(Carbon $from, Carbon $to): Collection
    {
        $jobs = JobCard::query()->with('technician.user')->whereNotNull('technician_id')
            ->whereIn('status', [JobCard::READY, JobCard::DELIVERED])->whereBetween('updated_at', [$from, $to])->get();
        $comebacks = $this->comebackIds($from, $to);

        return $jobs->groupBy('technician_id')->map(fn (Collection $g) => [
            'technician' => $g->first()->technician?->name() ?? '—',
            'done' => $g->count(),
            'minutes' => (int) $g->sum('work_minutes'),
            'csat' => $g->whereNotNull('csat_score')->isEmpty() ? null : round((float) $g->whereNotNull('csat_score')->avg('csat_score'), 1),
            'comebacks' => $g->filter(fn (JobCard $j) => in_array($j->id, $comebacks, true))->count(),
        ])->sortByDesc('done')->values();
    }

    /**
     * ⓘ টাকার কাজের আয় = নিশ্চিত বিলের মোট; যন্ত্রাংশের খরচ = সেই বিলের বিক্রিত মালের খরচ। ওয়ারেন্টির কাজে বিল নেই — সংখ্যা আর দাবি।
     *
     * @return array{paid_jobs: int, paid_revenue: string, parts_cost: string, warranty_jobs: int, claims_open: string, claims_settled: string, csat: ?float, csat_count: int}
     */
    public function money(Carbon $from, Carbon $to): array
    {
        $jobs = JobCard::query()->with('invoice')->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])->get();

        $paid = $jobs->filter(fn (JobCard $j) => $j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true));
        $revenue = '0';
        $cost = '0';
        foreach ($paid as $j) {
            $revenue = bcadd($revenue, (string) $j->invoice->total, 4);
            $cost = bcadd($cost, (string) ($j->invoice->cost_of_goods ?? '0'), 4);
        }

        $claims = JobCard::query()->whereNotNull('claim_state')->get(['claim_state', 'claim_amount']);
        $rated = $jobs->whereNotNull('csat_score');

        return [
            'paid_jobs' => $paid->count(),
            'paid_revenue' => $revenue,
            'parts_cost' => $cost,
            'warranty_jobs' => $jobs->filter(fn (JobCard $j) => ! $j->isChargeable())->count(),
            'claims_open' => (string) $claims->where('claim_state', 'open')->sum('claim_amount'),
            'claims_settled' => (string) $claims->where('claim_state', 'settled')->sum('claim_amount'),
            'csat' => $rated->isEmpty() ? null : round((float) $rated->avg('csat_score'), 1),
            'csat_count' => $rated->count(),
        ];
    }

    /**
     * ⓘ আবার ফেরত = একই IMEI/সিরিয়ালের যন্ত্র আগের কাজ হাতে দেওয়ার ৩০ দিনের মধ্যে আবার জমা (শিল্পের সাধারণ "repeat repair" মাপ)।
     *
     * @return array{delivered: int, comebacks: int, rate: ?float}
     */
    public function comebackRate(Carbon $from, Carbon $to): array
    {
        $delivered = JobCard::query()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])->count();
        $back = count($this->comebackIds($from, $to));

        return ['delivered' => $delivered, 'comebacks' => $back, 'rate' => $delivered === 0 ? null : round($back * 100 / $delivered, 1)];
    }

    /** @return list<int> আগের কাজগুলোর id, যাদের যন্ত্র ৩০ দিনে ফিরেছে */
    private function comebackIds(Carbon $from, Carbon $to): array
    {
        $done = JobCard::query()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])
            ->where(fn ($q) => $q->whereNotNull('imei1')->orWhereNotNull('serial_no'))->get(['id', 'imei1', 'serial_no', 'delivered_at']);
        if ($done->isEmpty()) {
            return [];
        }

        $later = JobCard::query()->where('received_at', '>=', $from)
            ->where(fn ($q) => $q->whereIn('imei1', $done->pluck('imei1')->filter())->orWhereIn('serial_no', $done->pluck('serial_no')->filter()))
            ->get(['id', 'imei1', 'serial_no', 'received_at']);

        return $done->filter(fn (JobCard $d) => $later->contains(fn (JobCard $l) => $l->id !== $d->id
            && (($d->imei1 && $l->imei1 === $d->imei1) || ($d->serial_no && $l->serial_no === $d->serial_no))
            && $l->received_at->greaterThan($d->delivered_at) && $l->received_at->lessThanOrEqualTo($d->delivered_at->copy()->addDays(30))))
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }
}
