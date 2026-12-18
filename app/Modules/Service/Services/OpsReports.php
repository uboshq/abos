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
            // ⭐ ফাঁক ৩০৭ — কারণ-কোড ধরে কয়টা (কোড না থাকলে "other")
            'codes' => $rows->countBy(fn ($v) => $v->fail_code ?: 'other')->sortDesc()->all(),
            'techs' => $rows->groupBy('technician_id')->map(fn ($g) => ['technician' => $g->first()->technician?->name() ?? '—',
                'failed' => $g->where('state', $FV::FAILED)->count(), 'cancelled' => $g->where('state', $FV::CANCELLED)->count()])
                ->sortByDesc(fn ($r) => $r['failed'] + $r['cancelled'])->values(),
        ];
    }

    /**
     * ⭐ ফাঁক ২৮৩ — বাড়তি সময় (ServiceTitan-এর "overtime / timesheet"): দেখার শাখার টেকনিশিয়ানের বন্ধ হওয়া কাজের ঘড়ি দিন ধরে যোগ,
     *   দিনের কাজের ঘণ্টা (`service.work_hours_per_day`) ছাড়ালে যত মিনিট বেশি — দিনওয়ারি সারি আর টেকনিশিয়ানের মোট।
     *
     * @return array{limit: int, rows: \Illuminate\Support\Collection<int, array{technician: string, day: string, minutes: int, over: int}>, techs: \Illuminate\Support\Collection<int, array{technician: string, days: int, over: int}>, over: int}
     */
    public function overtime(Carbon $from, Carbon $to): array
    {
        $limit = max(1, (int) app(\App\Core\Services\SettingsService::class)->get('service.work_hours_per_day', 8)) * 60;
        $techs = \App\Modules\Service\Models\Technician::query()->inViewedBranch()->with('user')->get()->keyBy('id');
        $daily = \App\Modules\Service\Models\WorkSession::query()->whereIn('technician_id', $techs->keys()->all())->whereNotNull('ended_at')
            ->whereBetween('started_at', [$from, $to])->get(['id', 'technician_id', 'started_at', 'minutes'])
            ->groupBy(fn ($w) => $w->technician_id.'|'.$w->started_at->toDateString())
            ->map(fn ($g) => ['technician_id' => (int) $g->first()->technician_id, 'technician' => $techs->get($g->first()->technician_id)?->name() ?? '—',
                'day' => $g->first()->started_at->toDateString(), 'minutes' => (int) $g->sum('minutes')]);
        // ⭐ ফাঁক ৩১৯ — সপ্তাহের সীমা (`service.work_hours_per_week`, ডিফল্ট ৪৮ — বাংলাদেশ শ্রম আইন ধারা ১০২; ০ = দেখায় না)
        $weekLimit = max(0, (int) app(\App\Core\Services\SettingsService::class)->get('service.work_hours_per_week', 48)) * 60;
        $weeks = $weekLimit === 0 ? collect() : $daily->groupBy(fn (array $r) => $r['technician_id'].'|'.Carbon::parse($r['day'])->startOfWeek()->toDateString())
            ->map(fn ($g) => ['technician' => $g->first()['technician'], 'week' => Carbon::parse($g->first()['day'])->startOfWeek()->toDateString(), 'minutes' => (int) $g->sum('minutes')])
            ->filter(fn (array $w) => $w['minutes'] > $weekLimit)->map(fn (array $w) => $w + ['over' => $w['minutes'] - $weekLimit])->sortByDesc('week')->values();
        $rows = $daily->filter(fn (array $r) => $r['minutes'] > $limit)->map(fn (array $r) => $r + ['over' => $r['minutes'] - $limit])
            ->sortByDesc('day')->values();

        return [
            'limit' => $limit,
            'rows' => $rows,
            'techs' => $rows->groupBy('technician_id')->map(fn ($g) => ['technician' => $g->first()['technician'], 'days' => $g->count(), 'over' => (int) $g->sum('over')])
                ->sortByDesc('over')->values(),
            'over' => (int) $rows->sum('over'),
            'week_limit' => $weekLimit,
            'weeks' => $weeks,
        ];
    }

    /**
     * ⭐ ফাঁক ২৯২ — বারবার বিকল (রক্ষণাবেক্ষণের "bad actors / repeat failures"): গত ১২ মাসে কমপক্ষে `service.equipment.repeat_jobs`
     *   (ডিফল্ট ৩)টা কাজ হওয়া চালু যন্ত্র — বদলানোর প্রস্তাবের তালিকা; বেশি কাজ আগে, বয়সসহ।
     *
     * @return array{min: int, rows: \Illuminate\Support\Collection<int, \App\Modules\Service\Models\Equipment>}
     */
    public function repeatFailures(): array
    {
        $min = max(2, (int) app(\App\Core\Services\SettingsService::class)->get('service.equipment.repeat_jobs', 3));
        $since = Carbon::now()->subYear();
        $rows = \App\Modules\Service\Models\Equipment::query()->where('is_active', true)
            ->withCount(['jobs as recent_jobs' => fn ($q) => $q->where('received_at', '>=', $since)])
            ->having('recent_jobs', '>=', $min)->orderByDesc('recent_jobs')->orderBy('id')->limit(300)->get();

        return ['min' => $min, 'rows' => $rows];
    }

    /**
     * ⭐ ফাঁক ৩১৪ — এলাকা ধরে কাজ (FSM-এর "work by territory"): সময়ে জমা পড়া, বসানো যন্ত্রের সাথে জোড়া কাজ — এলাকা ধরে কয়টা,
     *   কয়টা যন্ত্রে, কয়টা এখনও খোলা; দেখার শাখার কাজ। বেশি কাজ আগে।
     *
     * @return \Illuminate\Support\Collection<int, array{area: string, jobs: int, machines: int, open: int}>
     */
    public function jobsByArea(Carbon $from, Carbon $to): \Illuminate\Support\Collection
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->whereNotNull('equipment_id')
            ->whereBetween('received_at', [$from, $to])->get(['id', 'equipment_id', 'status']);
        $areas = \App\Modules\Service\Models\Equipment::query()->whereIn('id', $jobs->pluck('equipment_id')->unique()->all())->pluck('area', 'id');

        return $jobs->groupBy(fn ($j) => (string) ($areas[$j->equipment_id] ?? ''))
            ->map(fn ($g, $area) => ['area' => (string) $area, 'jobs' => $g->count(), 'machines' => $g->pluck('equipment_id')->unique()->count(),
                'open' => $g->filter(fn ($j) => in_array($j->status, JobCard::OPEN_STATES, true))->count()])
            ->sortByDesc('jobs')->values();
    }

    /**
     * ⭐ ফাঁক ৩৩২ — বিপদের খাতা (Salesforce FSM / ISO 45001-এর "hazard log"): সময়ে পৌঁছানো যে ভিজিটে টেকনিশিয়ান বিপদের কথা লিখেছেন (ফাঁক ৩২৮) —
     *   দিন, কাজ, ঠিকানা, টেকনিশিয়ান, বিপদ; দেখার শাখার। নতুন আগে।
     *
     * @return \Illuminate\Support\Collection<int, \App\Modules\Service\Models\FieldVisit>
     */
    public function hazards(Carbon $from, Carbon $to): \Illuminate\Support\Collection
    {
        return ViewedBranch::narrow(\App\Modules\Service\Models\FieldVisit::query(), 'svc_field_visits.branch_id')->whereNotNull('hazard_note')
            ->whereBetween('arrived_at', [$from, $to])->with(['job:id,document_no,customer_name', 'technician.user'])
            ->orderByDesc('arrived_at')->limit(500)->get();
    }

    /**
     * ⭐ ফাঁক ৩৪৮ — সপ্তাহের হাতে-সময় (ServiceTitan "capacity planning" / Salesforce FSM-এর "resource availability"):
     *   দেখার শাখার প্রতিটা চালু টেকনিশিয়ান × সপ্তাহের ৭ দিন — সাপ্তাহিক ছুটি (ফাঁক ৩৩৭), কোম্পানির ছুটির দিন (ফাঁক ৩৩৮),
     *   ব্যক্তিগত ছুটি (off_until), নইলে সেদিনের ভিজিট (প্রধান বা সহকারী, বাতিল/ব্যর্থ বাদে) আর দিনের সীমা (ফাঁক ৩৩৬)।
     *
     * @return \Illuminate\Support\Collection<int, array{technician: string, id: int, days: list<array{date: string, state: string, n: int, cap: int}>, booked: int}>
     */
    public function availability(Carbon $weekStart): \Illuminate\Support\Collection
    {
        $start = $weekStart->copy()->startOfDay();
        $end = $start->copy()->addDays(6)->endOfDay();
        $holidays = \App\Modules\Service\Services\FieldService::holidays();
        $techs = ViewedBranch::narrow(\App\Modules\Service\Models\Technician::query(), 'svc_technicians.branch_id')->where('is_active', true)->with('user')->get();
        $counts = [];
        \App\Modules\Service\Models\FieldVisit::query()->whereNotIn('state', [\App\Modules\Service\Models\FieldVisit::CANCELLED, \App\Modules\Service\Models\FieldVisit::FAILED])
            ->whereBetween('scheduled_at', [$start, $end])->get(['technician_id', 'helper_technician_id', 'scheduled_at'])
            ->each(function ($v) use (&$counts): void {
                $d = $v->scheduled_at->toDateString();
                foreach (array_unique(array_filter([(int) $v->technician_id, (int) $v->helper_technician_id])) as $t) {
                    $counts[$t][$d] = ($counts[$t][$d] ?? 0) + 1;
                }
            });

        return $techs->map(function ($t) use ($start, $holidays, $counts): array {
            $days = [];
            $booked = 0;
            for ($k = 0; $k < 7; $k++) {
                $day = $start->copy()->addDays($k);
                $date = $day->toDateString();
                $n = (int) ($counts[(int) $t->id][$date] ?? 0);
                $booked += $n;
                $state = match (true) {
                    ! $t->worksOn($day) => 'day_off',
                    in_array($date, $holidays, true) => 'holiday',
                    $t->off_until !== null && $t->off_until->toDateString() >= $date => 'leave',
                    (int) ($t->max_visits_per_day ?? 0) > 0 && $n >= (int) $t->max_visits_per_day => 'full',
                    default => 'open',
                };
                $days[] = ['date' => $date, 'state' => $state, 'n' => $n, 'cap' => (int) ($t->max_visits_per_day ?? 0)];
            }

            return ['technician' => $t->name(), 'id' => (int) $t->id, 'days' => $days, 'booked' => $booked];
        })->sortBy('technician')->values();
    }
}
