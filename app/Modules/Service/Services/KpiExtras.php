<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\ViewedBranch;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\WorkSession;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের অষ্টম তালিকা, ফাঁক ২২৭–২৩০ — KPI-র পাশের হিসাব ([[ServiceKpis]]-এ হাত না দিয়ে):
 *   ২২৭ KPI-র CSV সারি, ২২৮ সাপ্তাহিক খবরের লেখা, ২২৯ ফেরা গ্রাহক (ServiceTitan "repeat customer rate"),
 *   ২৩০ টেকনিশিয়ানের ব্যবহার ১২ সপ্তাহ ধরে (Salesforce Field Service "utilization")। ⓘ সবই হেডারের দেখার শাখা মানে।
 */
final class KpiExtras
{
    public const PCT = ['promise_kept', 'stages_on_time', 'first_time_fix', 'field_ftf', 'comeback_rate'];

    public const HOURS = ['tat_avg', 'tat_median'];

    public function __construct(private readonly ServiceKpis $kpis, private readonly SettingsService $settings) {}

    /**
     * ⭐ ফাঁক ২২৭ — এক সারি এক KPI: নাম, এখন, আগে, বদল
     *
     * @return list<array{key: string, label: string, now: string, before: string, change: string}>
     */
    public function csvRows(Carbon $from, Carbon $to): array
    {
        $kpi = $this->kpis->compare($from, $to);
        $rows = [];
        foreach ($kpi['now'] as $k => $v) {
            $rows[] = [
                'key' => (string) $k,
                'label' => (string) __('service::field.kpi_tile_is.'.$k),
                'now' => $v === null ? '' : (string) $v,
                'before' => ($kpi['before'][$k] ?? null) === null ? '' : (string) $kpi['before'][$k],
                'change' => (string) ($kpi['change'][$k]['delta'] ?? ''),
            ];
        }

        return $rows;
    }

    /** ⭐ ফাঁক ২২৮ — খবরের এক লাইনের সারাংশ (জমা, হাতে দেওয়া, আয়, প্রথমবারেই ঠিক) */
    public function weeklyLine(Carbon $from, Carbon $to): string
    {
        $now = $this->kpis->snapshot($from, $to);

        return (string) __('service::kpix.weekly_body', [
            'in' => (string) ($now['received'] ?? 0), 'out' => (string) ($now['delivered'] ?? 0),
            'revenue' => \App\Core\Support\Money::format((string) ($now['revenue'] ?? '0')), 'ftf' => $now['first_time_fix'] === null ? '—' : $now['first_time_fix'].'%',
        ]);
    }

    /**
     * ⭐ ফাঁক ২২৯ — সময়কালে আসা কাজের কতটা এমন গ্রাহকের, যাঁর আগের ১২ মাসে আরেকটা কাজ এসেছিল; আর মাঝের গড় দিন।
     *   ⓘ গ্রাহক চেনা হয় ফোনে, ফোন না থাকলে গ্রাহকের খাতায়; দুটোই না থাকলে গোনায় নেই (চেনা যায় না)।
     *
     * @return array{jobs: int, known: int, returning: int, rate: ?string, avg_gap_days: ?string}
     */
    public function returning(Carbon $from, Carbon $to): array
    {
        $since = $from->copy()->subDays(365)->startOfDay();
        $byKey = [];
        ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')
            ->whereBetween('received_at', [$since, $to])
            // ⓘ রিভিউ: lazyById নিজেই id ধরে সাজায় আর "id > শেষটা" দিয়ে পাতা ধরে — আগে অন্য orderBy থাকলে পাতার মাঝে সারি বাদ পড়ত; সময় ধরে সাজানো নিচে (sort)
            ->select(['id', 'customer_phone', 'customer_id', 'received_at'])
            ->lazyById(1000, 'id')
            ->each(function (JobCard $job) use (&$byKey): void {
                $key = self::who($job);
                if ($key !== null && $job->received_at !== null) {
                    $byKey[$key][] = $job->received_at->getTimestamp();
                }
            });

        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereBetween('received_at', [$from, $to])->count();
        $known = 0;
        $back = 0;
        $gapSum = 0;
        $lo = $from->getTimestamp();
        $hi = $to->getTimestamp();
        foreach ($byKey as $times) {
            sort($times);
            foreach ($times as $i => $t) {
                if ($t < $lo || $t > $hi) {
                    continue;
                }
                $known++;
                $prev = $times[$i - 1] ?? null;
                if ($prev !== null && $t - $prev <= 365 * 86400) {
                    $back++;
                    $gapSum += intdiv($t - $prev, 86400);
                }
            }
        }

        return [
            'jobs' => $jobs,
            'known' => $known,
            'returning' => $back,
            'rate' => $known === 0 ? null : bcdiv(bcmul((string) $back, '100', 2), (string) $known, 1),
            'avg_gap_days' => $back === 0 ? null : bcdiv((string) $gapSum, (string) $back, 1),
        ];
    }

    /**
     * ⭐ ফাঁক ২৩০ — প্রতি টেকনিশিয়ানের সপ্তাহে কাজের মিনিট ÷ (সপ্তাহের ঘণ্টা × ৬০), শেষ N সপ্তাহ (এই সপ্তাহসহ)।
     *   ⓘ সপ্তাহের ঘণ্টা সেটিং `service.tech.hours_per_week` (ডিফল্ট ৪৮)। কাজের ঘড়ি ([[WorkSession]]) যে সপ্তাহে শুরু, সেই সপ্তাহে।
     *
     * @return array{weeks: list<string>, capacity_minutes: int, rows: list<array{technician: string, weeks: array<string, ?string>, minutes: int}>}
     */
    public function utilisation(int $weeks = 12): array
    {
        $weeks = max(2, min(26, $weeks));
        $hours = max(1, (int) $this->settings->get('service.tech.hours_per_week', 48));
        $capacity = $hours * 60;
        $first = now()->startOfWeek()->subWeeks($weeks - 1);
        $labels = [];
        for ($i = 0; $i < $weeks; $i++) {
            $labels[] = $first->copy()->addWeeks($i)->toDateString();
        }

        $techs = ViewedBranch::narrow(Technician::query(), 'svc_technicians.branch_id')->with('user')->where('is_active', true)->get();
        $minutes = [];
        if ($techs->isNotEmpty()) {
            WorkSession::query()->whereIn('technician_id', $techs->modelKeys())
                ->where('started_at', '>=', $first)->whereNotNull('minutes')
                ->select(['id', 'technician_id', 'started_at', 'minutes'])
                ->lazyById(1000, 'id')
                ->each(function (WorkSession $s) use (&$minutes): void {
                    $week = $s->started_at?->copy()->startOfWeek()->toDateString();
                    if ($week !== null) {
                        $minutes[(int) $s->technician_id][$week] = ($minutes[(int) $s->technician_id][$week] ?? 0) + (int) $s->minutes;
                    }
                });
        }

        $rows = [];
        foreach ($techs as $tech) {
            $cells = [];
            $total = 0;
            foreach ($labels as $w) {
                $m = $minutes[(int) $tech->id][$w] ?? 0;
                $total += $m;
                $cells[$w] = $m === 0 ? null : bcdiv(bcmul((string) $m, '100', 2), (string) $capacity, 1);
            }
            $rows[] = ['technician' => $tech->name(), 'weeks' => $cells, 'minutes' => $total];
        }
        usort($rows, fn (array $a, array $b): int => $b['minutes'] <=> $a['minutes']);

        return ['weeks' => $labels, 'capacity_minutes' => $capacity, 'rows' => $rows];
    }

    private static function who(JobCard $job): ?string
    {
        $phone = preg_replace('/\D+/', '', (string) $job->customer_phone) ?? '';
        if (strlen($phone) >= 6) {
            return 'p'.substr($phone, -10);
        }

        return $job->customer_id === null ? null : 'c'.$job->customer_id;
    }
}
