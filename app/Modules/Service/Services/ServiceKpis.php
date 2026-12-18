<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\ViewedBranch;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের অষ্টম তালিকা — KPI (ServiceTitan/Salesforce Field Service-এর মাপ)। একটা সময়কালের সব মূল মাপ এক জায়গায়, আর
 *   আগের সমান সময়কালের সাথে তুলনা। ⓘ আগে থেকে থাকা হিসাব ([[ServiceReports]]) আবার ব্যবহার — একই মাপ দুই জায়গায় দুই রকম নয়।
 *   ⓘ প্রতিটা মাপের "ভালো দিক" (বাড়া ভালো না কমা ভালো) — পর্দার রং তাই দিয়ে। হেডারের শাখা মানে।
 */
final class ServiceKpis
{
    /** ⓘ বাড়লে ভালো (true) না কমলে ভালো (false) */
    public const BETTER_UP = [
        'received' => true, 'delivered' => true, 'tat_avg' => false, 'tat_median' => false, 'promise_kept' => true, 'stages_on_time' => true,
        'first_time_fix' => true, 'field_ftf' => true, 'comeback_rate' => false, 'revenue' => true, 'avg_ticket' => true, 'csat' => true,
    ];

    public function __construct(private readonly ServiceReports $reports) {}

    /**
     * ⭐ ফাঁক ২১৬ — এক সময়কালের মাপ
     *
     * @return array<string, string|float|int|null>
     */
    public function snapshot(Carbon $from, Carbon $to): array
    {
        $tat = $this->reports->turnaround($from, $to);
        $bench = $this->reports->benchKpis($from, $to);
        $back = $this->reports->comebackRate($from, $to);
        $money = $this->reports->money($from, $to);

        return [
            'received' => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereBetween('received_at', [$from, $to])->count(),
            'delivered' => $back['delivered'],
            'tat_avg' => $tat['avg_hours'],
            'tat_median' => $tat['median_hours'],
            'promise_kept' => $bench['promise_kept'],
            'stages_on_time' => $bench['stages_on_time'],
            'first_time_fix' => $bench['first_time_fix'],
            'field_ftf' => $this->reports->firstTimeFix($from, $to)['rate'],
            'comeback_rate' => $back['rate'],
            'revenue' => bcadd((string) $money['paid_revenue'], '0', 2),
            'avg_ticket' => (int) $money['paid_jobs'] === 0 ? null : bcdiv((string) $money['paid_revenue'], (string) $money['paid_jobs'], 2),
            'csat' => $money['csat'],
        ];
    }

    /**
     * ⭐ ফাঁক ২১৬ — এই সময়কাল আর ঠিক আগের সমান সময়কাল, পাশাপাশি; পরিবর্তন আর ভালো হলো কি না
     *
     * @return array{now: array<string, mixed>, before: array<string, mixed>, change: array<string, array{delta: ?string, good: ?bool}>, prev_from: Carbon, prev_to: Carbon}
     */
    public function compare(Carbon $from, Carbon $to): array
    {
        $days = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
        $prevTo = $from->copy()->subDay()->endOfDay();
        $prevFrom = $prevTo->copy()->subDays($days - 1)->startOfDay();
        $now = $this->snapshot($from, $to);
        $before = $this->snapshot($prevFrom, $prevTo);
        $change = [];
        foreach ($now as $k => $v) {
            $b = $before[$k] ?? null;
            if ($v === null || $b === null) {
                $change[$k] = ['delta' => null, 'good' => null];
                continue;
            }
            $delta = bcsub((string) $v, (string) $b, 2);
            $cmp = bccomp($delta, '0', 2);
            $change[$k] = ['delta' => $delta, 'good' => $cmp === 0 ? null : (($cmp > 0) === (self::BETTER_UP[$k] ?? true))];
        }

        return ['now' => $now, 'before' => $before, 'change' => $change, 'prev_from' => $prevFrom, 'prev_to' => $prevTo];
    }

    /**
     * ⭐ ফাঁক ২১৭ — টেকনিশিয়ানের স্কোরকার্ড (ServiceTitan-এর "revenue per technician hour"): হাতে দেওয়া কাজ, আয়, লাভ, ঘড়িতে কাজের ঘণ্টা,
     *   ঘণ্টাপ্রতি আয় আর লাভ, ফেরত আসার হার, সন্তুষ্টি। ⓘ আয়-লাভ [[ServiceReports::profit()]], ঘণ্টা [[ServiceReports::benchKpis()]]-এর
     *   কাজে লাগা সময়, ফেরত আর সন্তুষ্টি [[ServiceReports::technicians()]] — নাম ধরে জোড়া। ঘণ্টাপ্রতি আয় বেশি আগে।
     *
     * @return \Illuminate\Support\Collection<int, array{name: string, jobs: int, revenue: string, profit: string, hours: ?float, per_hour: ?string, profit_per_hour: ?string, comeback_rate: ?float, csat: ?float, visit_rating: ?float, visit_rated: int, recs: int, recs_won: int}>
     */
    public function technicianScorecard(Carbon $from, Carbon $to): \Illuminate\Support\Collection
    {
        $money = collect($this->reports->profit($from, $to)['technicians'])->keyBy('name');
        $hours = collect($this->reports->benchKpis($from, $to)['utilisation'])->keyBy('technician');
        $people = $this->reports->technicians($from, $to)->keyBy('technician');
        $names = $money->keys()->merge($hours->keys())->merge($people->keys())->unique()->reject(fn ($n) => $n === '—' || $n === '');
        $ratings = $this->visitRatings($from, $to); // ⭐ ফাঁক ৩৪৫
        $recs = $this->recommendations($from, $to); // ⭐ ফাঁক ৩৫৭

        return $names->map(function (string $name) use ($money, $hours, $people, $ratings, $recs): array {
            $m = $money->get($name);
            $h = $hours->get($name)['hours'] ?? null;
            $revenue = (string) ($m['revenue'] ?? '0');
            $profit = (string) ($m['profit'] ?? '0');
            $per = $h === null || $h <= 0 ? null : bcdiv($revenue, (string) $h, 2);

            return ['name' => $name, 'jobs' => (int) ($m['jobs'] ?? ($people->get($name)['done'] ?? 0)), 'revenue' => bcadd($revenue, '0', 2), 'profit' => bcadd($profit, '0', 2),
                'hours' => $h, 'per_hour' => $per, 'profit_per_hour' => $h === null || $h <= 0 ? null : bcdiv($profit, (string) $h, 2),
                'comeback_rate' => $people->get($name)['comeback_rate'] ?? null, 'csat' => $people->get($name)['csat'] ?? null,
                'visit_rating' => $ratings[$name]['avg'] ?? null, 'visit_rated' => $ratings[$name]['n'] ?? 0,
                'recs' => $recs[$name]['n'] ?? 0, 'recs_won' => $recs[$name]['won'] ?? 0];
        })->sort(fn (array $a, array $b) => bccomp((string) ($b['per_hour'] ?? '-1'), (string) ($a['per_hour'] ?? '-1'), 2))->values();
    }

    /**
     * ⭐ ফাঁক ২১৮ — রোগনির্ণয় থেকে সম্মতি (Salesforce FSM-এর "quote conversion"): সময়কালে দাম জানানো কাজ — কয়টায় হ্যাঁ, কয়টায় না,
     *   কয়টা এখনো অপেক্ষায়; হ্যাঁর হার (সিদ্ধান্ত হওয়াগুলোর মধ্যে); জমা থেকে দাম জানাতে গড় ঘণ্টা; দাম জানানো থেকে গ্রাহকের হ্যাঁ বলতে গড় ঘণ্টা।
     *
     * @return array{sent: int, approved: int, declined: int, waiting: int, rate: ?float, diagnose_hours: ?float, decide_hours: ?float}
     */
    public function quoteFunnel(Carbon $from, Carbon $to): array
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereBetween('quote_sent_at', [$from, $to])
            ->get(['id', 'status', 'outcome', 'received_at', 'quote_sent_at', 'consent_at']);
        $approved = $jobs->filter(fn (JobCard $j) => $j->consent_at !== null);
        $declined = $jobs->filter(fn (JobCard $j) => $j->consent_at === null && ($j->status === JobCard::DECLINED || $j->outcome === JobCard::DECLINED));
        $decided = $approved->count() + $declined->count();
        $diag = $jobs->filter(fn (JobCard $j) => $j->received_at !== null);
        $hours = fn ($rows, \Closure $start, \Closure $end) => $rows->isEmpty() ? null : round($rows->avg(fn (JobCard $j) => max(0, $start($j)->diffInMinutes($end($j))) / 60), 1);

        return [
            'sent' => $jobs->count(), 'approved' => $approved->count(), 'declined' => $declined->count(),
            'waiting' => $jobs->count() - $decided,
            'rate' => $decided === 0 ? null : round($approved->count() * 100 / $decided, 1),
            'diagnose_hours' => $hours($diag, fn (JobCard $j) => $j->received_at, fn (JobCard $j) => $j->quote_sent_at),
            'decide_hours' => $hours($approved, fn (JobCard $j) => $j->quote_sent_at, fn (JobCard $j) => $j->consent_at),
        ];
    }

    /** ⓘ দেখার শাখার কাজের ধাপ বদল (আসল বদল — একই ধাপের নোট নয়), সময়কালে, ধাপে কত মিনিট ছিল জানা */
    private function stageExits(Carbon $from, Carbon $to): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Modules\Service\Models\JobEvent::query()
            ->whereIn('job_card_id', ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->select('id'))
            ->whereBetween('happened_at', [$from, $to])->whereNotNull('from_state')->whereColumn('from_state', '!=', 'to_state')
            ->whereNotNull('minutes_in_stage');
    }

    /**
     * ⭐ ফাঁক ২৩৫ — প্রথম সাড়া (Zoho FSM / RepairShopr-এর "first response time"): যন্ত্র জমা থেকে প্রথম হাত লাগা (প্রথমবার
     *   "জমা হয়েছে" ধাপ ছাড়া) পর্যন্ত ঘণ্টা — কয়টা, গড়, মাঝের; লক্ষ্যের ভেতরে কয়টা আর হার (সেটিং `service.kpi.first_response_hours`,
     *   হার bcmath-এ লেখা); এখনো হাত না লাগা কাজের মধ্যে লক্ষ্য পেরোনো কয়টা। দেখার শাখার কাজ।
     *
     * @return array{count: int, avg_hours: ?float, median_hours: ?float, within: int, rate: ?string, target_hours: int, overdue_now: int}
     */
    public function firstResponse(Carbon $from, Carbon $to): array
    {
        $target = max(1, (int) app(\App\Core\Services\SettingsService::class)->get('service.kpi.first_response_hours', 4));
        $hours = $this->stageExits($from, $to)->where('from_state', JobCard::RECEIVED)->orderBy('happened_at')->get(['job_card_id', 'minutes_in_stage'])
            ->unique('job_card_id')->map(fn ($e) => round((int) $e->minutes_in_stage / 60, 1))->sort()->values();
        $n = $hours->count();
        $within = $hours->filter(fn (float $h) => $h <= $target)->count();

        return [
            'count' => $n,
            'avg_hours' => $n === 0 ? null : round($hours->avg(), 1),
            'median_hours' => $n === 0 ? null : ($n % 2 === 1 ? $hours[intdiv($n, 2)] : round(($hours[$n / 2 - 1] + $hours[$n / 2]) / 2, 1)),
            'within' => $within,
            'rate' => $n === 0 ? null : bcdiv(bcmul((string) $within, '100', 2), (string) $n, 1),
            'target_hours' => $target,
            'overdue_now' => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('status', JobCard::RECEIVED)
                ->where('received_at', '<', Carbon::now()->subHours($target))->count(),
        ];
    }

    /**
     * ⭐ ফাঁক ২১৯ — যন্ত্রাংশের অপেক্ষা (ServiceTitan-এর "parts wait time"): "যন্ত্রাংশের অপেক্ষা" ধাপ ছেড়ে যাওয়া কাজ — কয়টা, গড়, মাঝের
     *   আর সবচেয়ে লম্বা অপেক্ষা (ঘণ্টা), ব্র্যান্ড ধরে গড় (সবচেয়ে লম্বা আগে, ১০টা)। এখনো অপেক্ষায় কয়টা।
     *
     * @return array{count: int, avg_hours: ?float, median_hours: ?float, max_hours: ?float, waiting_now: int, brands: \Illuminate\Support\Collection<int, array{brand: string, jobs: int, avg_hours: float}>}
     */
    public function partsWait(Carbon $from, Carbon $to): array
    {
        $exits = $this->stageExits($from, $to)->where('from_state', JobCard::AWAITING_PARTS)->with('job:id,brand')->get(['job_card_id', 'minutes_in_stage']);
        $hours = $exits->map(fn ($e) => round((int) $e->minutes_in_stage / 60, 1))->sort()->values();
        $n = $hours->count();

        return [
            'count' => $n,
            'avg_hours' => $n === 0 ? null : round($hours->avg(), 1),
            'median_hours' => $n === 0 ? null : ($n % 2 === 1 ? $hours[intdiv($n, 2)] : round(($hours[$n / 2 - 1] + $hours[$n / 2]) / 2, 1)),
            'max_hours' => $n === 0 ? null : $hours->last(),
            'waiting_now' => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('status', JobCard::AWAITING_PARTS)->count(),
            'brands' => $exits->groupBy(fn ($e) => mb_strtolower(trim((string) $e->job?->brand)) ?: '—')
                ->map(fn ($g, string $b) => ['brand' => (string) (trim((string) $g->first()->job?->brand) ?: '—'), 'jobs' => $g->count(), 'avg_hours' => round($g->avg('minutes_in_stage') / 60, 1)])
                ->sortByDesc('avg_hours')->take(10)->values(),
        ];
    }

    /**
     * ⭐ ফাঁক ২২০ — SLA লঙ্ঘন, ধাপ ধরে (Salesforce FSM-এর "SLA violations"): সময়কালে যে ধাপগুলো শেষ হলো, যেখানে সময়সীমা ঠিক করা
     *   (`service.sla.<ধাপ>` ঘণ্টা; জরুরি কাজে অর্ধেক — [[ServiceReports::benchKpis()]]-এর একই নিয়ম) — কয়টা, কয়টা সময় পেরিয়েছে, হার,
     *   আর পেরোনোগুলোর গড় বাড়তি ঘণ্টা। সবচেয়ে বেশি লঙ্ঘনের ধাপ আগে।
     *
     * @return \Illuminate\Support\Collection<int, array{stage: string, limit_hours: int, timed: int, breached: int, rate: float, over_hours: ?float}>
     */
    public function slaBreaches(Carbon $from, Carbon $to): \Illuminate\Support\Collection
    {
        $settings = app(\App\Core\Services\SettingsService::class);
        $rows = [];
        foreach ($this->stageExits($from, $to)->with('job:id,express')->get(['job_card_id', 'from_state', 'minutes_in_stage']) as $e) {
            $limit = (int) $settings->get('service.sla.'.$e->from_state, 0);
            if ($limit <= 0) {
                continue;
            }
            $limit = $e->job?->express ? max(1, intdiv($limit, 2)) : $limit;
            $r = $rows[$e->from_state] ??= ['stage' => (string) $e->from_state, 'limit_hours' => (int) $settings->get('service.sla.'.$e->from_state, 0), 'timed' => 0, 'breached' => 0, 'over' => 0];
            $r['timed']++;
            $over = (int) $e->minutes_in_stage - $limit * 60;
            if ($over > 0) {
                $r['breached']++;
                $r['over'] += $over;
            }
            $rows[$e->from_state] = $r;
        }

        return collect($rows)->map(fn (array $r) => ['stage' => $r['stage'], 'limit_hours' => $r['limit_hours'], 'timed' => $r['timed'], 'breached' => $r['breached'],
            'rate' => round($r['breached'] * 100 / max(1, $r['timed']), 1), 'over_hours' => $r['breached'] === 0 ? null : round($r['over'] / $r['breached'] / 60, 1)])
            ->sortByDesc('breached')->values();
    }

    /**
     * ⭐ ফাঁক ২২১ — জমে থাকা কাজের ধারা (backlog trend): শেষ ১২ সপ্তাহের প্রতিটার শেষে কয়টা কাজ খোলা ছিল, তার কয়টা ৭ দিনের বেশি পুরোনো।
     *   ⓘ বন্ধ হওয়ার মুহূর্ত = এখনকার অবস্থায় ঢোকার শেষ ঘটনা (হাতে দেওয়া, বাতিল…); খোলা কাজ এখনো খোলা। দেখার শাখার কাজ।
     *
     * @return list<array{week: string, open: int, old: int}>
     */
    public function backlogTrend(int $weeks = 12): array
    {
        $weeks = max(1, min(26, $weeks));
        $ends = collect(range($weeks - 1, 0))->map(fn (int $i) => Carbon::today()->subWeeks($i)->endOfWeek());
        $start = $ends->first()->copy()->startOfWeek();
        $closedAt = \App\Modules\Service\Models\JobEvent::query()->selectRaw('MAX(happened_at)')
            ->whereColumn('svc_job_events.job_card_id', 'svc_job_cards.id')->whereColumn('svc_job_events.to_state', 'svc_job_cards.status');
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('received_at', '<=', $ends->last())
            ->select(['svc_job_cards.id', 'svc_job_cards.status', 'svc_job_cards.received_at'])->selectSub($closedAt, 'closed_at')
            ->get()
            ->filter(fn (JobCard $j) => in_array($j->status, JobCard::OPEN_STATES, true) || ($j->closed_at !== null && Carbon::parse($j->closed_at)->gte($start)));

        return $ends->map(function (Carbon $end) use ($jobs): array {
            $open = $jobs->filter(fn (JobCard $j) => $j->received_at !== null && $j->received_at->lte($end)
                && (in_array($j->status, JobCard::OPEN_STATES, true) || $j->closed_at === null || Carbon::parse($j->closed_at)->gt($end)));

            return ['week' => $end->toDateString(), 'open' => $open->count(), 'old' => $open->filter(fn (JobCard $j) => $j->received_at->lt($end->copy()->subDays(7)))->count()];
        })->values()->all();
    }

    /**
     * ⭐ ফাঁক ২২২ — গড় বিল আর যন্ত্রাংশ-মজুরির ভাগ (FSM-এর "average ticket" / "revenue mix"): সময়ে হাতে দেওয়া, নিশ্চিত বিলের
     *   কাজ — বিল কর বাদে, ফেরত বাদে; গড়, মাঝের, সবচেয়ে বড়। ভাগ আসে কাজের শেষ লাইন থেকে (সম্মতির পর বাকি বিকল্প মুছে যায়,
     *   তাই যা থাকে তা-ই করা কাজ): যন্ত্রাংশ, মজুরি, আর পরীক্ষার ফি। বাতিল বিল বাদ। দেখার শাখার কাজ। টাকা bcmath-এ।
     *
     * @return array{jobs: int, avg: ?string, median: ?string, max: ?string, parts: string, labour: string, diagnosis: string, parts_pct: ?string, labour_pct: ?string}
     */
    public function ticketMix(Carbon $from, Carbon $to): array
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('status', JobCard::DELIVERED)
            ->whereBetween('delivered_at', [$from, $to])->whereNotNull('sales_invoice_id')->with(['invoice', 'lines'])->get()
            ->filter(fn (JobCard $j) => $j->invoice !== null && in_array($j->invoice->status, \App\Core\Support\DocumentStatus::POSTED, true) && $j->invoice->cancelled_at === null)
            ->values();
        $bills = $jobs->map(fn (JobCard $j) => bcsub(bcsub((string) $j->invoice->total, (string) ($j->invoice->tax ?? '0'), 4), $j->invoice->returnedAmount(), 4))
            ->sort(fn (string $a, string $b) => bccomp($a, $b, 4))->values();
        $n = $bills->count();
        $sum = (string) $bills->reduce(fn (string $s, string $v) => bcadd($s, $v, 4), '0');
        $median = $n === 0 ? null : ($n % 2 === 1 ? (string) $bills[intdiv($n, 2)] : bcdiv(bcadd((string) $bills[$n / 2 - 1], (string) $bills[$n / 2], 4), '2', 4));
        $parts = '0';
        $labour = '0';
        $diagnosis = '0';
        foreach ($jobs as $j) {
            foreach ($j->lines as $l) {
                if ($l->kind === \App\Modules\Service\Models\QuoteLine::LABOUR) {
                    $labour = bcadd($labour, (string) $l->amount, 4);
                } elseif ($l->kind === \App\Modules\Service\Models\QuoteLine::PART) {
                    $parts = bcadd($parts, (string) $l->amount, 4);
                }
            }
            $diagnosis = bcadd($diagnosis, (string) ($j->diagnosis_fee ?? '0'), 4);
        }
        $work = bcadd($parts, $labour, 4);
        // ⛔ রিভিউ (abos-64): টাকার হিসাবে float নয় — শতাংশও bcmath-এ, এক দশমিকে লেখা
        $pct = fn (string $v): ?string => bccomp($work, '0', 4) === 0 ? null : bcdiv(bcmul($v, '100', 4), $work, 1);

        return [
            'jobs' => $n,
            'avg' => $n === 0 ? null : bcdiv($sum, (string) $n, 2),
            'median' => $median === null ? null : bcadd($median, '0', 2),
            'max' => $n === 0 ? null : bcadd((string) $bills->last(), '0', 2),
            'parts' => bcadd($parts, '0', 2),
            'labour' => bcadd($labour, '0', 2),
            'diagnosis' => bcadd($diagnosis, '0', 2),
            'parts_pct' => $pct($parts),
            'labour_pct' => $pct($labour),
        ];
    }

    /**
     * ⭐ ফাঁক ২২৩ — শাখা পাশাপাশি (FSM-এর "location comparison"): দেখার অধিকারের প্রতিটা শাখায় — সময়ে জমা, সময়ে হাতে দেওয়া, এখন
     *   খোলা, গড় সময় (জমা → হাতে দেওয়া, ঘণ্টা), আর হাতে দেওয়া কাজের নিশ্চিত বিল (কর আর ফেরত বাদে, bcmath)। হেডারে এক শাখা বাছা
     *   থাকলে একটাই সারি — তুলনার জন্য "সব শাখা" বাছতে হয়। সবচেয়ে বেশি জমা আগে।
     *
     * @return \Illuminate\Support\Collection<int, array{branch: string, received: int, delivered: int, open: int, avg_hours: ?float, revenue: string}>
     */
    public function branchComparison(Carbon $from, Carbon $to): \Illuminate\Support\Collection
    {
        $q = fn () => ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id');
        $received = $q()->whereBetween('received_at', [$from, $to])->selectRaw('branch_id, COUNT(*) AS n')->groupBy('branch_id')->pluck('n', 'branch_id');
        $open = $q()->whereIn('status', JobCard::OPEN_STATES)->selectRaw('branch_id, COUNT(*) AS n')->groupBy('branch_id')->pluck('n', 'branch_id');
        $delivered = $q()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])->with('invoice')
            ->get(['id', 'branch_id', 'received_at', 'delivered_at', 'sales_invoice_id'])->groupBy('branch_id');
        $ids = collect([...$received->keys(), ...$open->keys(), ...$delivered->keys()])->filter()->unique();
        $names = \App\Models\Branch::query()->whereIn('id', $ids)->get()->mapWithKeys(fn ($b) => [$b->id => $b->name()]);

        return $ids->map(function ($id) use ($received, $open, $delivered, $names): array {
            $done = $delivered->get($id, collect());
            $timed = $done->filter(fn (JobCard $j) => $j->received_at !== null && $j->delivered_at !== null);
            $revenue = '0';
            foreach ($done as $j) {
                $bill = $j->invoice;
                if ($bill !== null && in_array($bill->status, \App\Core\Support\DocumentStatus::POSTED, true) && $bill->cancelled_at === null) {
                    $revenue = bcadd($revenue, bcsub(bcsub((string) $bill->total, (string) ($bill->tax ?? '0'), 4), $bill->returnedAmount(), 4), 4);
                }
            }

            return ['branch' => (string) ($names[$id] ?? '—'), 'received' => (int) ($received[$id] ?? 0), 'delivered' => $done->count(),
                'open' => (int) ($open[$id] ?? 0),
                'avg_hours' => $timed->isEmpty() ? null : round($timed->avg(fn (JobCard $j) => $j->received_at->diffInMinutes($j->delivered_at)) / 60, 1),
                'revenue' => bcadd($revenue, '0', 2)];
        })->sortByDesc('received')->values();
    }

    /**
     * ⭐ ফাঁক ২২৪ — বাড়ির ভিজিটে সময়মতো পৌঁছানো (FSM-এর "on-time arrival"): সময়ে যে ভিজিটে পৌঁছানো হলো — কয়টা, কয়টা সময়মতো
     *   (নির্ধারিত সময় + ছাড়ের মিনিট, সেটিং `service.field.arrive_grace_minutes`), হার, দেরিগুলোর গড় মিনিট; ব্যর্থ ভিজিট আলাদা।
     *   টেকনিশিয়ান ধরে (সবচেয়ে কম হার আগে)। দেখার শাখার ভিজিট।
     *
     * @return array{visits: int, on_time: int, rate: ?float, late_avg_minutes: ?int, failed: int, grace: int, techs: \Illuminate\Support\Collection<int, array{technician: string, visits: int, on_time: int, rate: float}>}
     */
    public function fieldOnTime(Carbon $from, Carbon $to): array
    {
        $grace = max(0, (int) app(\App\Core\Services\SettingsService::class)->get('service.field.arrive_grace_minutes', 15));
        $base = fn () => ViewedBranch::narrow(\App\Modules\Service\Models\FieldVisit::query(), 'svc_field_visits.branch_id');
        $visits = $base()->whereBetween('arrived_at', [$from, $to])->whereNotNull('scheduled_at')->with('technician')
            ->get(['id', 'technician_id', 'scheduled_at', 'arrived_at']);
        $late = fn ($v): int => max(0, (int) $v->scheduled_at->diffInMinutes($v->arrived_at, false) - $grace);
        $onTime = $visits->filter(fn ($v) => $late($v) === 0);
        $lateOnes = $visits->filter(fn ($v) => $late($v) > 0);
        // ⓘ রিভিউ (abos-64): পৌঁছানো হয়নি এমন ব্যর্থ ভিজিটও কথা না রাখা — হারের হরে গোনা, সময়মতো নয়
        $failed = $base()->where('state', \App\Modules\Service\Models\FieldVisit::FAILED)->whereNull('arrived_at')->whereBetween('scheduled_at', [$from, $to])->count();
        $due = $visits->count() + $failed;

        return [
            'visits' => $visits->count(),
            'on_time' => $onTime->count(),
            'rate' => $due === 0 ? null : round($onTime->count() * 100 / $due, 1),
            'late_avg_minutes' => $lateOnes->isEmpty() ? null : (int) round($lateOnes->avg(fn ($v) => (int) $v->scheduled_at->diffInMinutes($v->arrived_at, false))),
            'failed' => $failed,
            'grace' => $grace,
            'techs' => $visits->groupBy('technician_id')->map(fn ($g) => ['technician' => $g->first()->technician?->name() ?? '—', 'visits' => $g->count(),
                'on_time' => $g->filter(fn ($v) => $late($v) === 0)->count(), 'rate' => round($g->filter(fn ($v) => $late($v) === 0)->count() * 100 / $g->count(), 1)])
                ->sortBy('rate')->values(),
        ];
    }

    /** ⓘ ফাঁক ২২৫ — যে মাপগুলোর লক্ষ্য বসানো যায় (সেটিং `service.kpi.target.<মাপ>`; ০ বা খালি = লক্ষ্য নেই) */
    public const TARGETED = ['tat_avg', 'promise_kept', 'first_time_fix', 'comeback_rate', 'avg_ticket', 'csat'];

    /**
     * ⭐ ফাঁক ২২৫ — KPI-র লক্ষ্য আর লাল-সবুজ (ServiceTitan-এর "goals"): কোম্পানির বসানো লক্ষ্যের সাথে এই সময়কালের মান — বাড়া-ভালো
     *   মাপে মান ≥ লক্ষ্য হলে পূরণ, কমা-ভালো মাপে (সময়, ফেরত আসা) মান ≤ লক্ষ্য হলে। মান না থাকলে বিচার নেই। তুলনা bcmath-এ।
     *
     * @param  array<string, mixed>  $now  [[snapshot()]]
     * @return array<string, array{target: string, met: ?bool}>
     */
    public function targets(array $now): array
    {
        $settings = app(\App\Core\Services\SettingsService::class);
        $out = [];
        foreach (self::TARGETED as $k) {
            $raw = trim((string) $settings->get('service.kpi.target.'.$k, ''));
            if ($raw === '' || ! is_numeric($raw) || bccomp($raw, '0', 4) <= 0) {
                continue;
            }
            $target = bcadd($raw, '0', 2);
            $v = $now[$k] ?? null;
            $out[$k] = ['target' => $target, 'met' => $v === null ? null
                : ((self::BETTER_UP[$k] ?? true) ? bccomp((string) $v, $target, 2) >= 0 : bccomp((string) $v, $target, 2) <= 0)];
        }

        return $out;
    }

    /**
     * ⭐ ফাঁক ২২৬ — ওয়ারেন্টির খরচ (FSM-এর "warranty cost ratio"): সময়ে হাতে দেওয়া ওয়ারেন্টি-ধরনের কাজ — কয়টা, যন্ত্রাংশ দেওয়ার খরচ,
     *   দাবিতে ফেরত পাওয়া টাকা, নিজের ঘাড়ে থাকা খরচ (খরচ − ফেরত), আর সেটা একই সময়ের টাকার কাজের আয়ের কত শতাংশ। bcmath।
     *
     * @return array{jobs: int, cost: string, recovered: string, net: string, revenue: string, pct: ?string}
     */
    public function warrantyCost(Carbon $from, Carbon $to): array
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('status', JobCard::DELIVERED)
            ->whereBetween('delivered_at', [$from, $to])->whereNotIn('intake_kind', [JobCard::OWN_PAID, JobCard::OUTSIDE])
            ->get(['id', 'intake_kind', 'parts_issue_cost', 'claim_received']);
        $cost = (string) $jobs->reduce(fn (string $s, JobCard $j) => bcadd($s, (string) ($j->parts_issue_cost ?? '0'), 4), '0');
        $back = (string) $jobs->reduce(fn (string $s, JobCard $j) => bcadd($s, (string) ($j->claim_received ?? '0'), 4), '0');
        $net = bcsub($cost, $back, 4);
        $revenue = (string) $this->reports->money($from, $to)['paid_revenue'];

        return ['jobs' => $jobs->count(), 'cost' => bcadd($cost, '0', 2), 'recovered' => bcadd($back, '0', 2), 'net' => bcadd($net, '0', 2),
            'revenue' => bcadd($revenue, '0', 2),
            'pct' => bccomp($revenue, '0', 4) <= 0 ? null : bcdiv(bcmul($net, '100', 4), $revenue, 1)];
    }

    /**
     * ⭐ ফাঁক ২৩৯ — আনুমানিক বনাম আসল বিল (ServiceTitan-এর "estimate vs actual"): সময়ে দেওয়া কাজ, যাতে জমার সময় আনুমানিক খরচ লেখা আর
     *   বিল হয়েছে — আনুমানিকের যোগ, বিলের যোগ, ফারাক আর শতাংশ (bcmath), কয়টা বেশি / কম / সমান; সবচেয়ে বেশি ফারাকের ১০টা কাজ।
     *
     * @return array{jobs: int, estimate: string, actual: string, diff: string, pct: ?string, over: int, under: int, same: int, rows: \Illuminate\Support\Collection<int, array{id: int, no: string, estimate: string, actual: string, diff: string, pct: string}>}
     */
    public function estimateVariance(Carbon $from, Carbon $to): array
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->where('status', JobCard::DELIVERED)
            ->whereBetween('delivered_at', [$from, $to])->where('estimate_amount', '>', 0)->whereNotNull('sales_invoice_id')
            ->with('invoice:id,total')->get(['id', 'document_no', 'estimate_amount', 'sales_invoice_id'])
            ->filter(fn (JobCard $j) => $j->invoice !== null)->values();
        $rows = $jobs->map(function (JobCard $j): array {
            $est = (string) $j->estimate_amount;
            $act = (string) $j->invoice->total;
            $diff = bcsub($act, $est, 4);

            return ['id' => (int) $j->id, 'no' => (string) $j->document_no, 'estimate' => bcadd($est, '0', 2), 'actual' => bcadd($act, '0', 2),
                'diff' => bcadd($diff, '0', 2), 'pct' => bcdiv(bcmul($diff, '100', 4), $est, 1)];
        });
        $est = (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['estimate'], 2), '0');
        $act = (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, $r['actual'], 2), '0');
        $diff = bcsub($act, $est, 2);

        return [
            'jobs' => $rows->count(), 'estimate' => $est, 'actual' => $act, 'diff' => $diff,
            'pct' => bccomp($est, '0', 2) <= 0 ? null : bcdiv(bcmul($diff, '100', 4), $est, 1),
            'over' => $rows->filter(fn (array $r) => bccomp($r['diff'], '0', 2) > 0)->count(),
            'under' => $rows->filter(fn (array $r) => bccomp($r['diff'], '0', 2) < 0)->count(),
            'same' => $rows->filter(fn (array $r) => bccomp($r['diff'], '0', 2) === 0)->count(),
            'rows' => $rows->sort(fn (array $a, array $b) => bccomp(ltrim($b['pct'], '-'), ltrim($a['pct'], '-'), 1))->take(10)->values(),
        ];
    }

    /**
     * ⭐ ফাঁক ২৪১ — মাঠের যাওয়া-আসা, টেকনিশিয়ান ধরে ([[FieldVisit]]-এর ফাঁক ২৩১-এর লেখা): সময়ে শেষ হওয়া ভিজিট, কয়টায় লেখা আছে,
     *   মোট মিনিট, মোট কিমি (bcmath), ভিজিটপ্রতি গড় মিনিট। দেখার শাখার ভিজিট; সবচেয়ে বেশি কিমি আগে।
     *
     *   ⭐ ফাঁক ২৪৫ — যাতায়াত ভাতা: কিমিপ্রতি টাকা (সেটিং `service.field.km_rate`, ০ = বন্ধ) × কিমি, bcmath-এ, টেকনিশিয়ান ধরে আর মোট।
     *
     * @return array{visits: int, logged: int, minutes: int, km: string, rate: string, allowance: string, techs: \Illuminate\Support\Collection<int, array{technician: string, visits: int, minutes: int, km: string, avg_minutes: ?int, allowance: string}>}
     */
    public function fieldTravel(Carbon $from, Carbon $to): array
    {
        $rate = (string) app(\App\Core\Services\SettingsService::class)->get('service.field.km_rate', '0');
        $rate = is_numeric($rate) && bccomp($rate, '0', 4) > 0 ? bcadd($rate, '0', 4) : '0';
        $visits = ViewedBranch::narrow(\App\Modules\Service\Models\FieldVisit::query(), 'svc_field_visits.branch_id')
            ->where('state', \App\Modules\Service\Models\FieldVisit::DONE)->whereBetween('finished_at', [$from, $to])->with('technician')
            ->get(['id', 'technician_id', 'travel_minutes', 'travel_km', 'trip_expense']);
        $logged = $visits->filter(fn ($v) => $v->travel_minutes !== null);
        $km = fn ($g): string => (string) $g->reduce(fn (string $s, $v) => bcadd($s, (string) ($v->travel_km ?? '0'), 1), '0');
        // ⭐ ফাঁক ২৭৯ — পথের খরচের যোগফল
        $cost = fn ($g): string => (string) $g->reduce(fn (string $s, $v) => bcadd($s, (string) ($v->trip_expense ?? '0'), 4), '0');

        return [
            'visits' => $visits->count(),
            'logged' => $logged->count(),
            'minutes' => (int) $logged->sum('travel_minutes'),
            'km' => $km($logged),
            'rate' => $rate,
            'allowance' => bcmul($km($logged), $rate, 2),
            'expense' => $cost($logged),
            'techs' => $logged->groupBy('technician_id')->map(fn ($g) => ['technician' => $g->first()->technician?->name() ?? '—', 'visits' => $g->count(),
                'minutes' => (int) $g->sum('travel_minutes'), 'km' => $km($g), 'avg_minutes' => (int) round($g->sum('travel_minutes') / max(1, $g->count())),
                'allowance' => bcmul($km($g), $rate, 2), 'expense' => $cost($g)])
                ->sort(fn (array $a, array $b) => bccomp($b['km'], $a['km'], 1))->values(),
        ];
    }

    /**
     * ⭐ ফাঁক ২৪২ — আবার যেতে হলো কতবার (FSM-এর "revisit rate", প্রথমবারে শেষ না হওয়া): সময়ে শেষ বা ব্যর্থ হওয়া ভিজিটের মধ্যে কয়টার পরে
     *   আবার যাওয়া ঠিক হলো (ফাঁক ২৩২), হার (bcmath লেখা); টেকনিশিয়ান ধরে, সবচেয়ে বেশি হার আগে। দেখার শাখার ভিজিট।
     *
     * @return array{visits: int, revisited: int, rate: ?string, techs: \Illuminate\Support\Collection<int, array{technician: string, visits: int, revisited: int, rate: string}>}
     */
    public function revisitRate(Carbon $from, Carbon $to): array
    {
        $FV = \App\Modules\Service\Models\FieldVisit::class;
        $visits = ViewedBranch::narrow($FV::query(), 'svc_field_visits.branch_id')
            ->whereIn('state', [$FV::DONE, $FV::FAILED])->whereBetween('scheduled_at', [$from, $to])->with('technician')->withCount('revisits')
            ->get(['id', 'technician_id']);
        $rate = fn (int $part, int $all): ?string => $all === 0 ? null : bcdiv(bcmul((string) $part, '100', 2), (string) $all, 1);
        $back = fn ($g): int => $g->filter(fn ($v) => (int) $v->revisits_count > 0)->count();

        return [
            'visits' => $visits->count(),
            'revisited' => $back($visits),
            'rate' => $rate($back($visits), $visits->count()),
            'techs' => $visits->groupBy('technician_id')->map(fn ($g) => ['technician' => $g->first()->technician?->name() ?? '—', 'visits' => $g->count(),
                'revisited' => $back($g), 'rate' => (string) $rate($back($g), $g->count())])
                ->sort(fn (array $a, array $b) => bccomp($b['rate'], $a['rate'], 1))->values(),
        ];
    }

    /**
     * ⭐ ফাঁক ২৪৯ — ভিজিটে আসল সময় বনাম ধরা সময় (Salesforce FSM-এর "actual vs estimated duration"): সময়ে শেষ হওয়া ভিজিট, পৌঁছানো
     *   থেকে শেষ — গড় আসল মিনিট, গড় ধরা মিনিট, কয়টা ধরা সময় + ১৫ মিনিট ছাড়িয়েছে; টেকনিশিয়ান ধরে (বেশি ছাড়ানো আগে)।
     *   পরের ভিজিটের সময় ধরতে কাজে লাগে। দেখার শাখার ভিজিট।
     *
     * @return array{visits: int, actual_avg: ?int, planned_avg: ?int, overran: int, techs: \Illuminate\Support\Collection<int, array{technician: string, visits: int, actual_avg: int, planned_avg: int, overran: int}>}
     */
    public function visitDuration(Carbon $from, Carbon $to): array
    {
        $visits = ViewedBranch::narrow(\App\Modules\Service\Models\FieldVisit::query(), 'svc_field_visits.branch_id')
            ->where('state', \App\Modules\Service\Models\FieldVisit::DONE)->whereBetween('finished_at', [$from, $to])->whereNotNull('arrived_at')
            ->with('technician')->get(['id', 'technician_id', 'arrived_at', 'finished_at', 'duration_minutes']);
        $actual = fn ($v): int => max(0, (int) $v->arrived_at->diffInMinutes($v->finished_at, false));
        $over = fn ($g): int => $g->filter(fn ($v) => $actual($v) > (int) $v->duration_minutes + 15)->count();

        return [
            'visits' => $visits->count(),
            'actual_avg' => $visits->isEmpty() ? null : (int) round($visits->avg($actual)),
            'planned_avg' => $visits->isEmpty() ? null : (int) round($visits->avg('duration_minutes')),
            'overran' => $over($visits),
            'techs' => $visits->groupBy('technician_id')->map(fn ($g) => ['technician' => $g->first()->technician?->name() ?? '—', 'visits' => $g->count(),
                'actual_avg' => (int) round($g->avg($actual)), 'planned_avg' => (int) round($g->avg('duration_minutes')), 'overran' => $over($g)])
                ->sortByDesc('overran')->values(),
        ];
    }

    /**
     * ⭐ ফাঁক ২৬০ — খরচে "না"-র কারণ: সময়ে জমা হওয়া যে কাজে গ্রাহক "না" বলে কারণ বেছেছেন, কারণ ধরে সংখ্যা (বেশি আগে)। দেখার শাখার কাজ।
     *
     * @return array<string, int>
     */
    public function declineReasons(Carbon $from, Carbon $to): array
    {
        $counts = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereBetween('received_at', [$from, $to])
            ->whereNotNull('decline_code')->selectRaw('decline_code, count(*) as n')->groupBy('decline_code')->pluck('n', 'decline_code')
            ->map(fn ($n) => (int) $n)->all();
        arsort($counts);

        return $counts;
    }

    /**
     * ⭐ ফাঁক ২৭২ — বসানো যন্ত্রের সার্ভিস সময়মতো (FSM-এর "PM compliance"): সময়ে হওয়া সার্ভিস ([[EquipmentService]]), যেগুলোর বাকির দিন
     *   ছিল তার কয়টা সেই দিনে বা আগে — হার bcmath-এ; দেরিগুলোর গড় দিন; এখন দিন পেরোনো চালু যন্ত্র কয়টা। খাতা কোম্পানির (শাখার নয়)।
     *
     * @return array{done: int, with_due: int, on_time: int, rate: ?string, late_avg_days: ?int, overdue_now: int}
     */
    public function equipmentCompliance(Carbon $from, Carbon $to): array
    {
        $rows = \App\Modules\Service\Models\EquipmentService::query()->whereBetween('done_on', [$from->toDateString(), $to->toDateString()])
            ->get(['id', 'done_on', 'was_due_on']);
        $withDue = $rows->filter(fn ($r) => $r->was_due_on !== null);
        $onTime = $withDue->filter(fn ($r) => $r->done_on->lte($r->was_due_on))->count();
        $late = $withDue->filter(fn ($r) => $r->done_on->gt($r->was_due_on));

        return [
            'done' => $rows->count(),
            'with_due' => $withDue->count(),
            'on_time' => $onTime,
            'rate' => $withDue->isEmpty() ? null : bcdiv(bcmul((string) $onTime, '100', 2), (string) $withDue->count(), 1),
            'late_avg_days' => $late->isEmpty() ? null : (int) round($late->avg(fn ($r) => (int) $r->was_due_on->diffInDays($r->done_on))),
            'overdue_now' => \App\Modules\Service\Models\Equipment::query()->where('is_active', true)->whereNotNull('next_service_on')
                ->whereDate('next_service_on', '<', Carbon::today())->count(),
        ];
    }

    /**
     * ⭐ ফাঁক ৩০৪ — বসানো যন্ত্রের বহর আজ (Salesforce FSM-এর "installed base"): চালু যন্ত্র, দিন পেরোনো সার্ভিস, শিগগির বাকি
     *   (`service.equipment.due_days`), চালু চুক্তিতে কয়টা, ওয়ারেন্টিতে কয়টা; চুক্তির হার (bcmath লেখা, এক দশমিক)।
     *
     * @return array{active: int, overdue: int, due: int, contract: int, warranty: int, contract_rate: ?string}
     */
    public function fleet(): array
    {
        $today = Carbon::today();
        $days = max(0, (int) app(\App\Core\Services\SettingsService::class)->get('service.equipment.due_days', 14));
        $base = fn () => \App\Modules\Service\Models\Equipment::query()->where('is_active', true);
        $active = $base()->count();
        $contract = $base()->whereHas('contract', fn ($c) => $c->where('status', \App\Modules\Service\Models\Contract::ACTIVE)
            ->where(fn ($w) => $w->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today)))->count();

        return [
            'active' => $active,
            'overdue' => $base()->whereNotNull('next_service_on')->whereDate('next_service_on', '<', $today)->count(),
            'due' => $base()->whereNotNull('next_service_on')->whereDate('next_service_on', '>=', $today)->whereDate('next_service_on', '<=', $today->copy()->addDays($days))->count(),
            'contract' => $contract,
            'warranty' => $base()->whereDate('warranty_until', '>=', $today)->count(),
            'contract_rate' => $active === 0 ? null : bcdiv(bcmul((string) $contract, '100', 4), (string) $active, 1),
        ];
    }

    /**
     * ⭐ ফাঁক ৩১৬ — ভিজিট সরানোর হার (FSM-এর "reschedule rate"): সময়ের মধ্যে ঠিক করা ভিজিটের কয়টা অন্তত একবার সরেছে, মোট কতবার;
     *   বেশি সরানো মানে পরিকল্পনা বা গ্রাহকের সাথে কথায় গোলমাল। দেখার শাখার ভিজিট।
     *
     * @return array{visits: int, moved: int, moves: int, rate: ?string}
     */
    public function rescheduleRate(Carbon $from, Carbon $to): array
    {
        $rows = ViewedBranch::narrow(\App\Modules\Service\Models\FieldVisit::query(), 'svc_field_visits.branch_id')
            ->whereBetween('scheduled_at', [$from, $to])->get(['id', 'reschedule_count']);
        $moved = $rows->filter(fn ($v) => (int) $v->reschedule_count > 0);

        return ['visits' => $rows->count(), 'moved' => $moved->count(), 'moves' => (int) $moved->sum('reschedule_count'),
            'rate' => $rows->isEmpty() ? null : bcdiv(bcmul((string) $moved->count(), '100', 4), (string) $rows->count(), 1)];
    }

    /**
     * ⭐ ফাঁক ৩৩৪ — মাঠের নিরাপত্তা আর দল (FSM-এর "safety compliance" আর "crew utilisation"): সময়ে পৌঁছানো ভিজিটের কয়টায় নিরাপত্তা যাচাই হলো
     *   (ফাঁক ৩২৮), কয়টায় বিপদ লেখা (ফাঁক ৩৩২), আর কয়টা ভিজিটে দুজন গেলেন (ফাঁক ৩২৯)। দেখার শাখার ভিজিট।
     *
     * @return array{arrived: int, checked: int, hazards: int, crew: int, checked_rate: ?string}
     */
    public function fieldSafety(Carbon $from, Carbon $to): array
    {
        $rows = ViewedBranch::narrow(\App\Modules\Service\Models\FieldVisit::query(), 'svc_field_visits.branch_id')
            ->whereBetween('arrived_at', [$from, $to])->get(['id', 'safety', 'hazard_note', 'helper_technician_id']);
        $checked = $rows->filter(fn ($v) => ! empty($v->safety))->count();

        return ['arrived' => $rows->count(), 'checked' => $checked, 'hazards' => $rows->whereNotNull('hazard_note')->count(),
            'crew' => $rows->whereNotNull('helper_technician_id')->count(),
            'checked_rate' => $rows->isEmpty() ? null : bcdiv(bcmul((string) $checked, '100', 4), (string) $rows->count(), 1)];
    }

    /**
     * ⭐ ফাঁক ৩৪১ — যন্ত্র বন্ধ থাকা (FSM-এর "asset downtime / uptime"): সময়ের মধ্যে পড়া বন্ধ থাকার ঘণ্টা (সময়কালের ভেতরের অংশটুকু),
     *   কয়টা যন্ত্র, এখন কয়টা বন্ধ, আর চালু যন্ত্রের মোট সময়ের কত শতাংশ চালু ছিল। কোম্পানির সব যন্ত্র (যন্ত্রের শাখা নেই)।
     *
     * @return array{hours: int, machines: int, down_now: int, uptime: ?string, critical_hours: int, critical_down_now: int}
     */
    public function downtime(Carbon $from, Carbon $to): array
    {
        $rows = \App\Modules\Service\Models\EquipmentDowntime::query()->where('down_at', '<=', $to)
            ->where(fn ($q) => $q->whereNull('up_at')->orWhere('up_at', '>=', $from))->with('equipment:id,criticality')->get();
        $hours = (int) $rows->sum(fn ($d) => $d->hours($from, $to));
        // ⭐ ফাঁক ৩৫২ — খুব জরুরি যন্ত্রের বন্ধ থাকা আলাদা
        $critical = $rows->filter(fn ($d) => $d->equipment?->criticality === 'critical');
        $active = \App\Modules\Service\Models\Equipment::query()->where('is_active', true)->count();
        $end = $to->lt(Carbon::now()) ? $to : Carbon::now();
        $span = max(1, (int) floor($from->diffInMinutes($end, false) / 60));

        return ['hours' => $hours, 'machines' => $rows->pluck('equipment_id')->unique()->count(),
            'down_now' => $rows->whereNull('up_at')->count(),
            'critical_hours' => (int) $critical->sum(fn ($d) => $d->hours($from, $to)), 'critical_down_now' => $critical->whereNull('up_at')->count(),
            'uptime' => $active === 0 ? null : (static fn (string $u): string => bccomp($u, '0', 1) < 0 ? '0.0' : $u)(bcsub('100', bcdiv(bcmul((string) $hours, '100', 4), (string) ($active * $span), 4), 1))];
    }

    /**
     * @return array<string, array{avg: float, n: int}> ⭐ ফাঁক ৩৪৫ — বাসার ভিজিটে গ্রাহকের রেটিং (ফাঁক ৩৪৪), টেকনিশিয়ানের নাম ধরে:
     *   সময়ে শেষ হওয়া রেট দেওয়া ভিজিটের গড় আর সংখ্যা; দেখার শাখার।
     */
    public function visitRatings(Carbon $from, Carbon $to): array
    {
        return ViewedBranch::narrow(\App\Modules\Service\Models\FieldVisit::query(), 'svc_field_visits.branch_id')->whereNotNull('visit_rating')
            ->whereBetween('finished_at', [$from, $to])->with('technician.user')->get(['id', 'technician_id', 'visit_rating'])
            ->groupBy(fn ($v) => (string) ($v->technician?->name() ?? ''))->reject(fn ($g, $n) => $n === '')
            ->map(fn ($g) => ['avg' => round((float) $g->avg('visit_rating'), 1), 'n' => $g->count()])->all();
    }

    /**
     * @return array<string, array{n: int, won: int}> ⭐ ফাঁক ৩৫৭ — টেকনিশিয়ানের পরামর্শ (ফাঁক ৩৫৩) কয়টা, কয়টা বিক্রি হলো — নাম ধরে;
     *   সময়ে লেখা পরামর্শ; দেখার শাখার (ServiceTitan-এর "tech-generated leads" / "sold %")।
     */
    public function recommendations(Carbon $from, Carbon $to): array
    {
        return ViewedBranch::narrow(\App\Modules\Service\Models\VisitRecommendation::query(), 'svc_visit_recommendations.branch_id')
            ->whereBetween('created_at', [$from, $to])->with('technician.user')->get(['id', 'technician_id', 'state'])
            ->groupBy(fn ($r) => (string) ($r->technician?->name() ?? ''))->reject(fn ($g, $n) => $n === '')
            ->map(fn ($g) => ['n' => $g->count(), 'won' => $g->where('state', \App\Modules\Service\Models\VisitRecommendation::WON)->count()])->all();
    }

    /**
     * @return array{visits: int, avg_on_site: ?int, avg_planned: ?int, over: int} ⭐ ফাঁক ৩৬৪ — বাসায় থাকার সময় বনাম ধরা সময়
     *   (Salesforce FSM / Zoho FSM-এর "actual vs estimated duration"): সময়ে শেষ হওয়া ভিজিটে পৌঁছানো থেকে শেষ — গড় মিনিট, ধরা গড় মিনিট,
     *   আর কয়টা ধরা সময়ের দেড় গুণের বেশি নিল; দেখার শাখার। ভবিষ্যতে ভিজিটের সময় ঠিক করে ধরার জন্য।
     */
    public function onSite(Carbon $from, Carbon $to): array
    {
        $rows = ViewedBranch::narrow(\App\Modules\Service\Models\FieldVisit::query(), 'svc_field_visits.branch_id')
            ->where('state', \App\Modules\Service\Models\FieldVisit::DONE)->whereNotNull('arrived_at')->whereBetween('finished_at', [$from, $to])
            ->get(['id', 'arrived_at', 'finished_at', 'duration_minutes'])
            ->map(fn ($v) => ['on' => max(0, (int) $v->arrived_at->diffInMinutes($v->finished_at)), 'plan' => (int) $v->duration_minutes]);
        if ($rows->isEmpty()) {
            return ['visits' => 0, 'avg_on_site' => null, 'avg_planned' => null, 'over' => 0];
        }

        return ['visits' => $rows->count(), 'avg_on_site' => (int) round($rows->avg('on')), 'avg_planned' => (int) round($rows->avg('plan')),
            'over' => $rows->filter(fn (array $r): bool => $r['plan'] > 0 && $r['on'] * 2 > $r['plan'] * 3)->count()];
    }
}
