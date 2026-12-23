<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Core\Support\ViewedBranch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\QuoteLine;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\WorkSession;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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
        $jobs = $this->jobs()->whereIn('status', JobCard::OPEN_STATES)->with('contract')->get(['id', 'status', 'received_at', 'stage_since', 'express', 'contract_id', 'hold_since', 'held_seconds']);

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
        // ⓘ কেবল আসল ধাপ বদল — নোটের ঘটনা (একই ধাপে) প্রস্তুত ধরা হলে TAT ফুলত (abos-64, ফাঁক ৮৭)
        $ready = JobEvent::query()->where('to_state', JobCard::READY)->whereColumn('from_state', '!=', 'to_state')->whereBetween('happened_at', [$from, $to])
            ->orderBy('happened_at')->get(['job_card_id', 'happened_at'])->unique('job_card_id');
        $jobs = $this->jobs()->whereIn('id', $ready->pluck('job_card_id'))->get(['id', 'received_at', 'promised_on'])->keyBy('id');

        return self::turnaroundOf($ready, $jobs);
    }

    /**
     * ⓘ এক হিসাব, দুই পথে: এক সময়কাল ([[turnaround()]]) আর সপ্তাহের সারি ([[weekly()]]), যেখানে সব সপ্তাহের ঘটনা একবারে পড়া।
     *
     * @param  Collection<int, mixed>  $ready  প্রতি কাজের প্রথম "প্রস্তুত", সময় ধরে সাজানো (JobEvent)
     * @param  Collection<int|string, mixed>  $jobs  id ধরে (JobCard)
     * @return array{count: int, avg_hours: ?float, median_hours: ?float, within_promise: int}
     */
    private static function turnaroundOf(Collection $ready, Collection $jobs): array
    {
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

    /**
     * ⭐ ফাঁক ২৩ — প্রতি কাজে গড় মিনিট আর আবার-ফেরতের হার (%) — টেকনিশিয়ানের কাজের মাপ এক নজরে
     *
     * ⭐ ফাঁক ৩৩ — প্রণোদনা: সময়ের মধ্যে হাতে দেওয়া (`delivered_at`) আর বিলের টাকা পুরো আদায় হওয়া কাজের মজুরি, বিলের ছাড়ের
     *   অনুপাতে কমিয়ে; ফেরত হওয়া বিল বাদ (abos-64-এর পর্যালোচনা, ১৯ ডিসেম্বর);
     *   প্রণোদনা = সেই মজুরির `service.incentive_percent`%। ⛔ যে কাজ ৩০ দিনে আবার ফিরেছে তার মজুরি প্রণোদনায় নয় (শিল্পের সাধারণ নিয়ম)।
     *   ⓘ এটা রিপোর্ট — বেতনে বা খাতায় কিছু লেখে না।
     *
     * @return Collection<int, array{technician_id: int, technician: string, done: int, minutes: int, avg_minutes: ?int, csat: ?float, comebacks: int, comeback_rate: ?float, labour: string, incentive: string}>
     */
    public function technicians(Carbon $from, Carbon $to): Collection
    {
        $pct = self::nonNegative(app(SettingsService::class)->get('service.incentive_percent', 0));
        // ⓘ মজুরি আর প্রণোদনা হাতে দেওয়ার দিন ধরে — `updated_at` পরে বদলায় (মতামত, মনে করানো), তাই এক কাজ দুই মাসে গোনা যেত
        $paidRows = $this->jobs()->with(['invoice', 'lines'])->whereNotNull('technician_id')->where('status', JobCard::DELIVERED)
            ->whereBetween('delivered_at', [$from, $to])->get()->groupBy('technician_id');
        $jobs = $this->jobs()->with(['technician.user'])->whereNotNull('technician_id')
            ->whereIn('status', [JobCard::READY, JobCard::DELIVERED])->whereBetween('updated_at', [$from, $to])->get();
        $comebacks = $this->comebackIds($from, $to);

        return $jobs->groupBy('technician_id')->map(fn (Collection $g) => [
            'technician_id' => (int) $g->first()->technician_id, // ⭐ ফাঁক ১১৭ — মাসের বেতন-পাতা নাম নয়, এটা ধরে মেলায়
            'technician' => $g->first()->technician?->name() ?? '—',
            'done' => $g->count(),
            'minutes' => (int) $g->sum('work_minutes'),
            'csat' => $g->whereNotNull('csat_score')->isEmpty() ? null : round($g->whereNotNull('csat_score')->avg('csat_score'), 1),
            'comebacks' => $back = $g->filter(fn (JobCard $j) => in_array($j->id, $comebacks, true))->count(),
            'avg_minutes' => ($timed = $g->filter(fn (JobCard $j) => (int) $j->work_minutes > 0))->isEmpty() ? null : (int) round($timed->avg('work_minutes')),
            'comeback_rate' => ($delivered = $g->where('status', JobCard::DELIVERED)->count()) === 0 ? null : round($back * 100 / $delivered, 1),
            'labour' => ($paidRows[$g->first()->technician_id] ?? collect())->reduce(fn (string $sum, JobCard $j) => bcadd($sum, $this->paidLabour($j), 4), '0'),
            'incentive' => bcadd(($paidRows[$g->first()->technician_id] ?? collect())->reject(fn (JobCard $j) => in_array($j->id, $comebacks, true))
                ->reduce(fn (string $sum, JobCard $j) => bcadd($sum, $this->incentive($j, $pct), 6), '0'), '0', 2),
        ])->sortByDesc('done')->values();
    }

    /**
     * ⓘ ফাঁক ৩৩ — মজুরির সারির টাকা, কেবল হাতে দেওয়া, বিল নিশ্চিত, পুরো আদায় আর ফেরত-না-হওয়া কাজে; বিলের ছাড় থাকলে সেই অনুপাতে কম।
     *   ⓘ বাকিতে দেওয়া কাজ আদায় হলে তবেই গোনা হয় (আন্তর্জাতিক সাধারণ নিয়ম: আদায়ের ওপর প্রণোদনা)।
     */
    /**
     * ⭐ ফাঁক ১৫৭ — এই মডেলে আগের কাজের বিল (কোটেশনের সময় দামের ইঙ্গিত): গত এক বছরে হাতে দেওয়া, নিশ্চিত বিলের একই ব্র্যান্ড-মডেলের
     *   কাজ — কয়টা, গড়, সবচেয়ে কম আর বেশি (কর বাদে)। ⓘ বড়-ছোট হাতের অক্ষর মানে না; এই কাজটা বাদ; হেডারের শাখা মানে।
     *   ⓘ কেবল ইঙ্গিত — দাম কোথাও বসায় না।
     *
     * @return array{jobs: int, avg: string, min: string, max: string}|null
     */
    public function modelHistory(JobCard $job): ?array
    {
        $brand = mb_strtolower(trim((string) $job->brand));
        $model = mb_strtolower(trim((string) $job->model));
        if ($brand === '' || $model === '') {
            return null;
        }
        $bills = $this->jobs()->with('invoice')->whereKeyNot($job->id)->where('status', JobCard::DELIVERED)
            ->where('delivered_at', '>=', Carbon::now()->subYear())
            ->whereRaw('LOWER(brand) = ?', [$brand])->whereRaw('LOWER(model) = ?', [$model])->whereNotNull('sales_invoice_id')
            ->latest('delivered_at')->limit(200)->get()
            ->filter(fn (JobCard $j) => $j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true) && $j->invoice->cancelled_at === null)
            // ⓘ রিভিউ (abos-64): ফেরত বাদ দিয়ে — যা আসলে থাকল
            ->map(fn (JobCard $j) => bcsub(bcsub((string) $j->invoice->total, (string) ($j->invoice->tax ?? '0'), 4), $j->invoice->returnedAmount(), 4))->values();
        if ($bills->isEmpty()) {
            return null;
        }
        $sum = (string) $bills->reduce(fn (string $s, string $v) => bcadd($s, $v, 4), '0');
        $sorted = $bills->sort(fn (string $a, string $b) => bccomp($a, $b, 4))->values();

        return ['jobs' => $bills->count(), 'avg' => bcdiv($sum, (string) $bills->count(), 2),
            'min' => bcadd((string) $sorted->first(), '0', 2), 'max' => bcadd((string) $sorted->last(), '0', 2)];
    }

    /**
     * ⭐ ফাঁক ১৩৭ — গ্রাহক কোথা থেকে চিনলেন: সময়ে জমা হওয়া কাজ উৎস ধরে — কয়টা এল, কয়টা হাতে দেওয়া, আর নিশ্চিত বিলের আয়
     *   (কর বাদে; ফেরত বাদ দেওয়া হয় না — এটা বিপণনের মাপ, লাভ নয়)। ⓘ উৎস না-লেখা কাজ `null` সারিতে। হেডারের শাখা মানে।
     *
     * @return Collection<int, array{source: ?string, jobs: int, delivered: int, revenue: string}>
     */
    public function heardFrom(Carbon $from, Carbon $to): Collection
    {
        return $this->jobs()->with('invoice')->whereBetween('received_at', [$from, $to])->get(['id', 'heard_from', 'status', 'sales_invoice_id'])
            ->groupBy(fn (JobCard $j) => (string) $j->heard_from)
            ->map(fn (Collection $g, string $k) => [
                'source' => $k === '' ? null : $k,
                'jobs' => $g->count(),
                'delivered' => $g->where('status', JobCard::DELIVERED)->count(),
                'revenue' => (string) $g->reduce(fn (string $s, JobCard $j) => $j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true)
                    ? bcadd($s, bcsub((string) $j->invoice->total, (string) ($j->invoice->tax ?? '0'), 4), 4) : $s, '0'),
            ])->sortByDesc('jobs')->values();
    }

    /**
     * ⭐ ফাঁক ১৩৩ — এক টেকনিশিয়ানের কমিশনের হিসাব-পাতা: সময়ে হাতে দেওয়া, এখনো না-দেওয়া (`commission_payout_id` ফাঁকা) কাজ,
     *   প্রতিটির আদায়-হওয়া মজুরি আর প্রণোদনা ([[technicians()]]-এর একই নিয়ম — ৩০ দিনে ফেরত কাজ শূন্য)।
     *
     * @return Collection<int, array{id: int, no: string, device: string, delivered_at: string, labour: string, incentive: string, comeback: bool}>
     */
    public function commissionJobs(int $technicianId, Carbon $from, Carbon $to): Collection
    {
        $pct = self::nonNegative(app(SettingsService::class)->get('service.incentive_percent', 0));
        $comebacks = $this->comebackIds($from, $to);

        return $this->jobs()->with(['invoice', 'lines'])->where('technician_id', $technicianId)->where('status', JobCard::DELIVERED)
            ->whereNull('commission_payout_id')->whereBetween('delivered_at', [$from, $to])->orderBy('delivered_at')->get()
            ->map(function (JobCard $j) use ($pct, $comebacks): array {
                $back = in_array((int) $j->id, $comebacks, true);

                return ['id' => (int) $j->id, 'no' => (string) $j->document_no, 'device' => $j->deviceName(), 'delivered_at' => $j->delivered_at->format('d/m/Y'),
                    'labour' => bcadd($this->paidLabour($j), '0', 2), 'incentive' => $back ? '0.00' : bcadd($this->incentive($j, $pct), '0', 2), 'comeback' => $back];
            })->values();
    }

    /**
     * ⭐ ফাঁক ৮৪ — এক কাজের প্রণোদনা: নির্দিষ্ট টাকার সারি = টাকা × সংখ্যা; বাকি মজুরি (ছাড়ের অনুপাতে কমানো) × %।
     *   ⓘ বিল আদায় না হলে, ফেরত হলে বা হাতে না দিলে শূন্য ([[paidLabour()]]-এর একই শর্ত)।
     *
     *   ⓘ নির্দিষ্ট টাকা সারিতে বসার দিনের ([[QuoteLine]]-এর `commission`) — দামের তালিকা পরে বদলালে পুরনো হিসাব বদলায় না;
     *   ⓘ সারির নিজের টাকার বেশি নয় (হাতে দাম কমালে; abos-64)।
     */
    private function incentive(JobCard $job, string $pct): string
    {
        $paid = $this->paidLabour($job);
        $labour = $job->lines->where('kind', QuoteLine::LABOUR);
        $gross = (string) $labour->reduce(fn (string $s, QuoteLine $l) => bcadd($s, (string) $l->amount, 4), '0');
        if (bccomp($paid, '0', 4) <= 0 || bccomp($gross, '0', 4) <= 0) {
            return '0';
        }
        $flat = '0';
        $flatGross = '0';
        foreach ($labour as $l) {
            if ($l->commission !== null) {
                $share = bcmul((string) $l->commission, (string) $l->qty, 4);
                $flat = bcadd($flat, bccomp($share, (string) $l->amount, 4) > 0 ? (string) $l->amount : $share, 4);
                $flatGross = bcadd($flatGross, (string) $l->amount, 4);
            }
        }
        $rest = bcmul(bcsub($gross, $flatGross, 4), bcdiv($paid, $gross, 8), 6);

        return bcadd($flat, bcdiv(bcmul($rest, $pct, 6), '100', 6), 6);
    }

    /**
     * ⭐ ফাঁক ১০৪ — কাজের লাভ: আয় = নিশ্চিত বিল (কর বাদে) − সেই বিলের নিশ্চিত বিক্রয় ফেরত (কর বাদে);
     *   খরচ = বিলের মালের খরচ − ফেরতের মালের খরচ + ওয়ারেন্টি/চুক্তিতে মজুদ থেকে যাওয়া যন্ত্রাংশ (`parts_issue_cost`)
     *   + ঘড়ির সময় × ঘণ্টার মজুরি (সেটিং `service.labour_cost_per_hour`) + টেকনিশিয়ানের প্রণোদনা + বাইরের মেরামতকারীর খরচ (ফাঁক ১১১)।
     *   ⓘ সময়কালে হাতে দেওয়া সব কাজ — বিল না থাকলে (ওয়ারেন্টি, চুক্তি, ফেরত-মেরামত) আয় শূন্য, খরচ থাকে (abos-64:
     *   লোকসান সেখানেই বেশি)। হেডারের শাখা মানে।
     *   ⓘ কাজ ধরে (কম লাভ আগে, ৫০টা), টেকনিশিয়ান আর যন্ত্রের ধরন ধরে, আর মোট।
     *
     * @return array{rate: string, total: array<string, mixed>, jobs: Collection<int, array<string, mixed>>, technicians: Collection<int, array<string, mixed>>, types: Collection<int, array<string, mixed>>}
     */
    public function profit(Carbon $from, Carbon $to): array
    {
        $settings = app(SettingsService::class);
        $rate = bcadd(self::nonNegative($settings->get('service.labour_cost_per_hour', 0)), '0', 4);
        $pct = self::nonNegative($settings->get('service.incentive_percent', 0));
        $jobs = $this->jobs()->with(['invoice', 'lines', 'technician.user'])->withSum('sublets', 'cost')->where('status', JobCard::DELIVERED)
            ->whereBetween('delivered_at', [$from, $to])->get();
        $billIds = $jobs->filter(fn (JobCard $j) => $j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true))->pluck('sales_invoice_id');
        $returns = $billIds->isEmpty() ? collect() : SalesReturn::query()->whereIn('sales_invoice_id', $billIds)
            ->whereIn('status', DocumentStatus::POSTED)->get(['sales_invoice_id', 'total', 'tax', 'cost_of_goods'])->groupBy('sales_invoice_id');
        $rows = $jobs
            ->map(function (JobCard $j) use ($rate, $pct, $returns): array {
                $revenue = '0';
                $parts = bcadd((string) ($j->parts_issue_cost ?? '0'), '0', 4);
                if ($j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true)) {
                    $revenue = bcsub((string) $j->invoice->total, (string) ($j->invoice->tax ?? '0'), 4);
                    $parts = bcadd($parts, (string) ($j->invoice->cost_of_goods ?? '0'), 4);
                    foreach ($returns->get($j->sales_invoice_id, collect()) as $r) {
                        $revenue = bcsub($revenue, bcsub((string) $r->total, (string) ($r->tax ?? '0'), 4), 4);
                        $parts = bcsub($parts, (string) ($r->cost_of_goods ?? '0'), 4);
                    }
                }
                $labour = bcdiv(bcmul((string) (int) $j->work_minutes, $rate, 6), '60', 4);
                $incentive = bcadd($this->incentive($j, $pct), '0', 4);
                $sublet = bcadd((string) ($j->sublets_sum_cost ?? '0'), '0', 4); // ⭐ ফাঁক ১১১ — বাইরের মেরামতকারীর খরচ
                $profit = bcsub(bcsub(bcsub(bcsub($revenue, $parts, 4), $labour, 4), $incentive, 4), $sublet, 4);

                return ['id' => (int) $j->id, 'no' => (string) $j->document_no, 'device' => $j->deviceName(), 'type' => (string) $j->device_type,
                    // ⭐ ফাঁক ১৭৮ — দল ছোট হাতের অক্ষরে, দেখানো প্রথম আসল বানান ("iPhone", "HP" বদলায় না — abos-64)
                    'brand' => mb_strtolower(trim((string) $j->brand)), 'brand_name' => trim((string) $j->brand) === '' ? '—' : trim((string) $j->brand),
                    'technician' => $j->technician?->name() ?? '—', 'revenue' => $revenue, 'parts' => $parts, 'labour' => $labour,
                    'incentive' => $incentive, 'sublet' => $sublet, 'profit' => $profit];
            })->values();
        $sum = function (string $name, Collection $g): array {
            $t = ['name' => $name, 'jobs' => $g->count()];
            foreach (['revenue', 'parts', 'labour', 'incentive', 'sublet', 'profit'] as $k) {
                $t[$k] = (string) $g->reduce(fn (string $s, array $r) => bcadd($s, $r[$k], 4), '0');
            }
            $t['margin'] = bccomp($t['revenue'], '0', 4) > 0 ? Money::round(bcdiv(bcmul($t['profit'], '100', 6), $t['revenue'], 4), 1) : null;

            return $t;
        };

        return [
            'rate' => $rate,
            'total' => $sum('', $rows),
            'jobs' => $rows->sort(fn ($a, $b) => bccomp((string) $a['profit'], (string) $b['profit'], 4))->take(50)->values(),
            'technicians' => $rows->groupBy('technician')->map(fn (Collection $g, string $n) => $sum($n, $g))->sort(fn ($a, $b) => bccomp((string) $b['profit'], (string) $a['profit'], 4))->values(),
            'types' => $rows->groupBy('type')->map(fn (Collection $g, string $t) => $sum(__('service::field.device_type_is.'.$t), $g))->sort(fn ($a, $b) => bccomp((string) $b['profit'], (string) $a['profit'], 4))->values(),
            // ⭐ ফাঁক ১৭৮ — ব্র্যান্ড ধরে লাভ (বড়-ছোট হাতের অক্ষর এক)
            'brands' => $rows->groupBy('brand')->map(fn (Collection $g) => $sum((string) $g->first()['brand_name'], $g))->sort(fn ($a, $b) => bccomp((string) $b['profit'], (string) $a['profit'], 4))->values(),
        ];
    }

    private function paidLabour(JobCard $job): string
    {
        $bill = $job->invoice;
        if ($job->status !== JobCard::DELIVERED || $bill === null || ! in_array($bill->status, DocumentStatus::POSTED, true)
            || bccomp($bill->dueAmount(), '0', 4) > 0 || bccomp($bill->returnedAmount(), '0', 4) > 0) {
            return '0';
        }
        $gross = (string) $job->lines->where('kind', QuoteLine::LABOUR)->reduce(fn (string $s, QuoteLine $l) => bcadd($s, (string) $l->amount, 4), '0');
        $sub = (string) ($bill->subtotal ?? '0');
        $off = bcadd((string) ($bill->discount ?? '0'), (string) ($bill->bill_discount ?? '0'), 4);
        if (bccomp($sub, '0', 4) <= 0 || bccomp($off, '0', 4) <= 0) {
            return $gross;
        }
        $keep = bcdiv(bcsub($sub, min($off, $sub), 8), $sub, 8); // ⓘ ছাড়ের পরে কত অংশ থাকে (০–১)

        return bcmul($gross, $keep, 4);
    }

    /**
     * ⓘ টাকার কাজের আয় = নিশ্চিত বিলের মোট; যন্ত্রাংশের খরচ = সেই বিলের বিক্রিত মালের খরচ। ওয়ারেন্টির কাজে বিল নেই — সংখ্যা আর দাবি।
     *
     * @return array{paid_jobs: int, paid_revenue: string, parts_cost: string, warranty_jobs: int, claims_open: string, claims_settled: string, csat: ?float, csat_count: int}
     */
    public function money(Carbon $from, Carbon $to): array
    {
        $jobs = $this->jobs()->with('invoice')->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])->get();

        $paid = $jobs->filter(fn (JobCard $j) => $j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true));
        $revenue = '0';
        $cost = '0';
        foreach ($paid as $j) {
            $revenue = bcadd($revenue, (string) $j->invoice->total, 4);
            $cost = bcadd($cost, (string) ($j->invoice->cost_of_goods ?? '0'), 4);
        }

        $claims = $this->jobs()->whereNotNull('claim_state')->get(['claim_state', 'claim_amount']);
        $rated = $jobs->whereNotNull('csat_score');

        return [
            'paid_jobs' => $paid->count(),
            'paid_revenue' => $revenue,
            'parts_cost' => $cost,
            'warranty_jobs' => $jobs->filter(fn (JobCard $j) => $j->isWarrantyLike())->count(),
            'claims_open' => (string) $claims->where('claim_state', 'open')->sum('claim_amount'),
            'claims_settled' => (string) $claims->where('claim_state', 'settled')->sum('claim_amount'),
            'csat' => $rated->isEmpty() ? null : round($rated->avg('csat_score'), 1),
            'csat_count' => $rated->count(),
        ];
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৫২ — আটকে থাকা চলতি কাজ: কারণ, কবে থেকে, কত দিন — পুরনোটা আগে। হেডারের শাখা মানে।
     *
     * @return Collection<int, array{id: int, no: string, device: string, reason: string, stage: string, days: ?int}>
     */
    public function held(): Collection
    {
        return $this->jobs()->whereIn('status', JobCard::OPEN_STATES)->whereNotNull('hold_reason')
            ->orderByRaw('hold_since is null')->orderBy('hold_since')->orderBy('id')->limit(200)->get()
            ->map(fn (JobCard $j): array => [
                'id' => (int) $j->id, 'no' => (string) $j->document_no, 'device' => $j->deviceName(), 'reason' => (string) $j->hold_reason,
                'stage' => $j->status, 'days' => $j->hold_since === null ? null : (int) $j->hold_since->diffInDays(Carbon::now()),
            ]);
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৫৮ — গত ৯০ দিনে হাতে দেওয়া কাজে কোন মজুদের যন্ত্রাংশ কত লাগল, আর এখন মজুদে কত — কত সপ্তাহ চলবে।
     *   ⓘ কেনাকাটার আগাম ইঙ্গিত (আবার কেনার সংখ্যা নয় — সেটা মজুদের নিজের নিয়মে)। কম সপ্তাহ আগে।
     *
     * @return Collection<int, array{product_id: int, part: string, used: string, available: string, weeks: ?float}>
     */
    public function partsDemand(int $days = 90, int $top = 20): Collection
    {
        $jobIds = $this->jobs()->where('status', JobCard::DELIVERED)->where('delivered_at', '>=', Carbon::now()->subDays($days))->pluck('id');
        if ($jobIds->isEmpty()) {
            return collect();
        }
        $stock = app(StockService::class);
        // ⛔ abos-64 — মজুদ পড়া দেখা-শাখার গুদাম থেকেই ("সব শাখা"-তে সব), নইলে শাখার লাগা আর কোম্পানির মজুদ মিলত না
        $warehouses = ViewedBranch::narrow(Warehouse::query(), 'branch_id')->get();
        // ⛔ abos-64 — গোনা কোয়েরিতে, পণ্য একবারে (আগে প্রতি পণ্যে আলাদা খোঁজ)
        $used = QuoteLine::query()->whereIn('job_card_id', $jobIds)->where('kind', QuoteLine::PART)->whereNotNull('product_id')
            ->groupBy('product_id')->selectRaw('product_id, SUM(COALESCE(used_qty, qty)) as used')->pluck('used', 'product_id');
        $products = Product::query()->whereIn('id', $used->keys())->get()->keyBy('id');
        // ⭐ ফাঁক ১২৭ — কত সপ্তাহের মাল হাতে রাখা হবে (আনার প্রস্তাব = সেই সপ্তাহের লাগা − হাতে, ওপরের পূর্ণ সংখ্যায়)
        $cover = max(1, (int) app(SettingsService::class)->get('service.reorder_cover_weeks', 4));

        return $used
            ->map(function ($sum, $productId) use ($stock, $days, $warehouses, $products, $cover): ?array {
                $product = $products->get((int) $productId);
                if ($product === null || $product->isService() || bccomp((string) $sum, '0', 4) <= 0) {
                    return null;
                }
                $usedQty = bcadd((string) $sum, '0', 4);
                $available = '0';
                foreach ($warehouses as $w) {
                    $available = bcadd($available, (string) $stock->availableQty($product, $w), 4);
                }
                $perWeek = bcdiv(bcmul($usedQty, '7', 6), (string) $days, 6);
                $need = bcsub(bcdiv(bcmul($usedQty, (string) ($cover * 7), 6), (string) $days, 6), $available, 6);
                $suggest = bccomp($need, '0', 6) > 0 ? self::ceilUp($need) : '0';

                return ['product_id' => (int) $productId, 'part' => (string) $product->name(), 'used' => $usedQty, 'available' => $available,
                    'weeks' => bccomp($perWeek, '0', 6) > 0 ? Money::round(bcdiv(bccomp($available, '0', 4) > 0 ? $available : '0', $perWeek, 6), 1) : null, 'suggest' => $suggest];
            })
            ->filter()
            ->sortBy(fn (array $r) => $r['weeks'] ?? PHP_FLOAT_MAX)->take($top)->values();
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ৫০ — কোটেশনের যন্ত্রাংশ বনাম সত্যিই লাগা ([[QuoteLine::billedQty()]]), হাতে দেওয়া কাজে, যন্ত্রাংশ ধরে।
     *   ⓘ কোন যন্ত্রাংশ বারবার বেশি ধরা হয় (রোগনির্ণয়ে ভুল, নাকি কোটেশন ফোলানো) — আর গ্রাহকের কত টাকা কম লাগল।
     *
     * @return Collection<int, array{part: string, lines: int, quoted: string, used: string, less_value: string}>
     */
    public function partsVariance(Carbon $from, Carbon $to): Collection
    {
        $jobIds = $this->jobs()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])->pluck('id');
        if ($jobIds->isEmpty()) {
            return collect();
        }

        return QuoteLine::query()->whereIn('job_card_id', $jobIds)->where('kind', QuoteLine::PART)->whereNotNull('used_qty')
            ->whereColumn('used_qty', '!=', 'qty')->get()
            ->groupBy(fn (QuoteLine $l) => $l->product_id !== null ? 'p'.$l->product_id : 'd'.mb_strtolower(trim((string) $l->description)))
            ->map(function (Collection $rows): array {
                $quoted = '0';
                $used = '0';
                $less = '0';
                foreach ($rows as $l) {
                    $quoted = bcadd($quoted, (string) $l->qty, 4);
                    $used = bcadd($used, (string) $l->used_qty, 4);
                    $less = bcadd($less, bcsub((string) $l->amount, $l->billedAmount(), 4), 4);
                }

                return ['part' => (string) $rows->first()->description, 'lines' => $rows->count(), 'quoted' => $quoted, 'used' => $used, 'less_value' => $less];
            })
            ->sort(fn ($a, $b) => bccomp((string) $b['less_value'], (string) $a['less_value'], 4))->values();
    }

    /**
     * ⭐ ফাঁক ৭৪ — আমাদের মেরামতের পরে ফেরত আসা কাজ, কারণ ধরে, আর আগের কাজটা কার হাতে ছিল (জমার তারিখ ধরে)।
     *
     * @return array{reasons: Collection<int, array{reason: ?string, total: int}>, technicians: Collection<int, array{technician: string, total: int}>}
     */
    /**
     * ⭐ ফাঁক ৮০ — ত্রুটির কোড ধরে: সময়ে ফেরত দেওয়া কাজের সংখ্যা, জমা থেকে ফেরত পর্যন্ত গড় ঘণ্টা, আর পরিশোধিত বিলের আয়।
     *
     * @return Collection<int, array{code: string, label: ?string, jobs: int, avg_hours: ?float, revenue: string}>
     */
    public function faultCodes(Carbon $from, Carbon $to): Collection
    {
        $names = JobCard::faultCodes();
        $jobs = $this->jobs()->with('invoice')->where('status', JobCard::DELIVERED)->whereNotNull('fault_code')
            ->whereBetween('delivered_at', [$from, $to])->get();

        return $jobs->groupBy(fn (JobCard $j) => (string) $j->fault_code)->map(function (Collection $g, string $code) use ($names): array {
            $revenue = '0';
            foreach ($g as $j) {
                if ($j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true)) {
                    $revenue = bcadd($revenue, (string) $j->invoice->total, 4);
                }
            }
            $timed = $g->filter(fn (JobCard $j) => $j->received_at !== null && $j->delivered_at !== null);

            return ['code' => $code, 'label' => $names[$code] ?? null, 'jobs' => $g->count(), 'revenue' => $revenue,
                'avg_hours' => $timed->isEmpty() ? null : round($timed->avg(fn (JobCard $j) => $j->received_at->diffInMinutes($j->delivered_at)) / 60, 1)];
        })->sortByDesc('jobs')->values();
    }

    /**
     * ⭐ ফাঁক ৯০ — দামের তালিকার নির্দিষ্ট সময় (flat-rate) বনাম আসল ঘড়ির সময়, কাজ আর টেকনিশিয়ান ধরে (ServiceTitan)।
     *   ⓘ সময়কালে হাতে দেওয়া কাজ, যার প্রতিটা মজুরির সারিতে নির্দিষ্ট সময় ধরা আছে আর ঘড়ি চলেছে — নইলে তুলনা মিথ্যা হত।
     *   ⓘ দক্ষতা % = নির্দিষ্ট ÷ আসল × ১০০ (১০০-র ওপরে = তালিকার চেয়ে তাড়াতাড়ি)।
     *
     * @return array{jobs: Collection<int, array{name: string, jobs: int, std_hours: float, actual_hours: float, efficiency: ?float}>, technicians: Collection<int, array{name: string, jobs: int, std_hours: float, actual_hours: float, efficiency: ?float}>}
     */
    public function flatRate(Carbon $from, Carbon $to): array
    {
        $jobs = $this->jobs()->with(['lines', 'technician.user'])->where('status', JobCard::DELIVERED)
            ->whereBetween('delivered_at', [$from, $to])->where('work_minutes', '>', 0)->get()
            ->filter(function (JobCard $j): bool {
                $labour = $j->lines->where('kind', QuoteLine::LABOUR);

                return $labour->isNotEmpty() && $labour->every(fn (QuoteLine $l) => (int) $l->std_minutes > 0);
            });
        $std = fn (JobCard $j): int => (int) $j->lines->where('kind', QuoteLine::LABOUR)->sum(fn (QuoteLine $l) => (int) bcmul((string) (int) $l->std_minutes, (string) $l->qty, 0));
        $row = fn (string $name, Collection $g): array => [
            'name' => $name, 'jobs' => $g->count(),
            'std_hours' => round($g->sum($std) / 60, 1), 'actual_hours' => round($g->sum('work_minutes') / 60, 1),
            'efficiency' => (int) $g->sum('work_minutes') > 0 ? round($g->sum($std) * 100 / (int) $g->sum('work_minutes'), 1) : null,
        ];

        return [
            'jobs' => $jobs->groupBy(fn (JobCard $j) => (string) $j->lines->where('kind', QuoteLine::LABOUR)->pluck('description')->sort()->implode(' + '))
                ->map(fn (Collection $g, string $name) => $row($name, $g))->sortByDesc('jobs')->values()->take(30),
            'technicians' => $jobs->filter(fn (JobCard $j) => $j->technician_id !== null)->groupBy('technician_id')
                ->map(fn (Collection $g) => $row((string) ($g->first()->technician?->name() ?? '—'), $g))->sortByDesc('jobs')->values(),
        ];
    }

    public function comebackReasons(Carbon $from, Carbon $to): array
    {
        $jobs = $this->jobs()->whereNotNull('rework_of_id')->whereBetween('received_at', [$from, $to])->with('reworkOf.technician.user')->get();

        return [
            'reasons' => $jobs->groupBy(fn (JobCard $j) => (string) $j->comeback_reason)
                ->map(fn (Collection $g, string $r): array => ['reason' => $r === '' ? null : $r, 'total' => $g->count()])->sortByDesc('total')->values(),
            'technicians' => $jobs->groupBy(fn (JobCard $j) => (string) ($j->reworkOf?->technician?->name() ?? '—'))
                ->map(fn (Collection $g, string $t): array => ['technician' => $t, 'total' => $g->count()])->sortByDesc('total')->values(),
        ];
    }

    /**
     * ⓘ আবার ফেরত = একই IMEI/সিরিয়ালের যন্ত্র আগের কাজ হাতে দেওয়ার ৩০ দিনের মধ্যে আবার জমা (শিল্পের সাধারণ "repeat repair" মাপ)।
     *
     * @return array{delivered: int, comebacks: int, rate: ?float}
     */
    public function comebackRate(Carbon $from, Carbon $to): array
    {
        $delivered = $this->jobs()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])->count();
        $back = count($this->comebackIds($from, $to));

        return ['delivered' => $delivered, 'comebacks' => $back, 'rate' => $delivered === 0 ? null : round($back * 100 / $delivered, 1)];
    }

    /**
     * ⭐ ফাঁক ৭৫ (১৯ ডিসেম্বর ২০২৬) — মাঠের কাজে প্রথমবারেই ঠিক (first-time fix rate, মাঠ-সার্ভিসের মূল KPI)।
     *   ⓘ গোনা হয় সেই কাজ, যার শেষ "শেষ হলো" ভিজিট এই সময়ে; প্রথমবারেই = বাতিল বাদে ভিজিট ঠিক একটা।
     *   ⓘ "হলো না" (FAILED) ভিজিট বা আবার যাওয়া থাকলে প্রথমবারে নয়।
     *
     * @return array{jobs: int, first_time: int, rate: ?float}
     */
    public function firstTimeFix(Carbon $from, Carbon $to): array
    {
        $narrow = fn () => ViewedBranch::narrow(FieldVisit::query(), 'svc_field_visits.branch_id');
        $jobIds = $narrow()->where('state', FieldVisit::DONE)->whereNotNull('job_card_id')
            ->groupBy('job_card_id')->havingRaw('MAX(finished_at) BETWEEN ? AND ?', [$from, $to])->pluck('job_card_id');
        if ($jobIds->isEmpty()) {
            return ['jobs' => 0, 'first_time' => 0, 'rate' => null];
        }
        // ⓘ গোনায় শাখার ছাঁকনি নেই (কাজ বাছাই শাখা ধরে হয়েছে; অন্য শাখার "হলো না" ভিজিটও গুনতে হয় — abos-64);
        //   কেবল হয়ে যাওয়া ভিজিট — সামনের পরিকল্পিত ভিজিট গোনে না (প্রচলিত FTF সংজ্ঞা)
        $visits = FieldVisit::query()->withoutGlobalScope('user-branch')->whereIn('job_card_id', $jobIds)->whereIn('state', [FieldVisit::DONE, FieldVisit::FAILED])
            ->selectRaw('job_card_id, COUNT(*) as n')->groupBy('job_card_id')->pluck('n', 'job_card_id');
        $jobs = $jobIds->count();
        $first = $visits->filter(fn ($n) => (int) $n === 1)->count();

        return ['jobs' => $jobs, 'first_time' => $first, 'rate' => round($first * 100 / $jobs, 1)];
    }

    /** @return list<int> আগের কাজগুলোর id, যাদের যন্ত্র ৩০ দিনে ফিরেছে */
    private function comebackIds(Carbon $from, Carbon $to): array
    {
        $done = $this->jobs()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])
            ->where(fn ($q) => $q->whereNotNull('imei1')->orWhereNotNull('serial_no'))->get(['id', 'imei1', 'serial_no', 'delivered_at']);
        if ($done->isEmpty()) {
            return [];
        }

        return self::cameBack($done, $this->laterJobs($done, $from));
    }

    /**
     * @param  Collection<int, mixed>  $done
     * @return Collection<int, mixed> যে কাজ `$from`-এর পরে জমা, যন্ত্র `$done`-এর কোনোটার
     */
    private function laterJobs(Collection $done, Carbon $from): Collection
    {
        if ($done->isEmpty()) {
            return new Collection;
        }

        return $this->jobs()->where('received_at', '>=', $from)
            ->where(fn ($q) => $q->whereIn('imei1', $done->pluck('imei1')->filter())->orWhereIn('serial_no', $done->pluck('serial_no')->filter()))
            ->get(['id', 'imei1', 'serial_no', 'received_at']);
    }

    /**
     * @param  Collection<int, mixed>  $done
     * @param  Collection<int, mixed>  $later
     * @return list<int>
     */
    private static function cameBack(Collection $done, Collection $later): array
    {
        return $done->filter(fn (JobCard $d) => $later->contains(fn (JobCard $l) => $l->id !== $d->id
            && (($d->imei1 && $l->imei1 === $d->imei1) || ($d->serial_no && $l->serial_no === $d->serial_no))
            && $l->received_at->greaterThan($d->delivered_at) && $l->received_at->lessThanOrEqualTo($d->delivered_at->copy()->addDays(30))))
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * ⭐ ড্যাশবোর্ড (১৯ ডিসেম্বর ২০২৬) — হেডারের শাখা মানে: একটা শাখা বাছা থাকলে সব হিসাব সেই শাখার ([[ViewedBranch]])।
     *   ⓘ ব্যবহারকারীর নিজের শাখার দেয়াল (user-branch scope) তার ওপরে থাকেই।
     *
     * @return Builder<JobCard>
     */
    /**
     * ⭐ সার্ভিসের ফাঁক ৭৬ — দোকানের কাজের KPI (RepairDesk/ServiceM8-এর KPI প্যানেল), এক জায়গায়:
     *   - প্রথমবারেই ঠিক: হাতে দেওয়া কাজের যত % ৩০ দিনে ফেরেনি (আবার-ফেরতের হারের উল্টো, [[comebackRate()]]);
     *   - কথা রাখা: প্রস্তুত হওয়া কাজের মধ্যে যাদের কথা দেওয়া দিন ছিল, তাদের যত % সেই দিনের মধ্যে;
     *   - ধাপ সময়ে: সময় বাঁধা ধাপ (`service.sla.{ধাপ}`) থেকে বেরোনোর যত % সময়ের মধ্যে (তাড়ার কাজে অর্ধেক সময়);
     *   - যন্ত্রের ধরন ধরে গড় মেরামতের ঘণ্টা (জমা থেকে প্রথম "প্রস্তুত");
     *   - টেকনিশিয়ানের ব্যস্ততা: প্রস্তুত হওয়া কাজের ঘড়ির মিনিট ÷ কাজের সময় (দিন × ৬/৭ × `service.work_hours_per_day`)।
     *
     * @return array{first_time_fix: ?float, promise_kept: ?float, stages_on_time: ?float, by_device: Collection<int, array{device_type: string, jobs: int, avg_hours: float}>, utilisation: Collection<int, array{technician: string, hours: float, rate: ?float}>}
     */
    /**
     * ⭐ ফাঁক ৭৬ (CRM রিভিউ) — সময়কালের ভেতরের ঘড়ির মিনিট, সেই সময়ের টেকনিশিয়ান ধরে ([[WorkSession]]);
     *   ⓘ সময়কালের বাইরে পড়া অংশ কাটা, আর এখন চলা ঘড়ির মিনিটও (চলতি টেকনিশিয়ানের নামে) ধরা।
     *
     * @return Collection<int, int> technician_id => মিনিট
     */
    private function benchMinutes(Carbon $from, Carbon $to): Collection
    {
        $clip = fn ($start, $end): int => max(0, (int) $start->copy()->max($from)->diffInMinutes($end->copy()->min($to), false));
        $minutes = [];
        $sessions = WorkSession::query()->whereIn('job_card_id', $this->jobs()->select('id'))->whereNotNull('technician_id')
            ->where('ended_at', '>=', $from)->where('started_at', '<=', $to)->get(['technician_id', 'started_at', 'ended_at']);
        foreach ($sessions as $s) {
            $minutes[(int) $s->technician_id] = ($minutes[(int) $s->technician_id] ?? 0) + $clip($s->started_at, $s->ended_at);
        }
        $running = $this->jobs()->whereNotNull('work_started_at')->whereNotNull('technician_id')->where('work_started_at', '<=', $to)->get(['technician_id', 'work_started_at']);
        foreach ($running as $j) {
            $minutes[(int) $j->technician_id] = ($minutes[(int) $j->technician_id] ?? 0) + $clip($j->work_started_at, Carbon::now());
        }

        return collect($minutes)->filter(fn (int $m) => $m > 0);
    }

    public function benchKpis(Carbon $from, Carbon $to): array
    {
        $back = $this->comebackRate($from, $to);
        // ⓘ কাজের জীবনের প্রথম READY — সেটা এই সময়কালে পড়লে তবেই গোনা (ফেরত আসা কাজ দুবার নয়; CRM রিভিউ)
        $inRange = JobEvent::query()->where('to_state', JobCard::READY)->whereBetween('happened_at', [$from, $to])->select('job_card_id');
        $ready = JobEvent::query()->where('to_state', JobCard::READY)->whereIn('job_card_id', $inRange)
            ->orderBy('happened_at')->get(['job_card_id', 'happened_at'])->unique('job_card_id')
            ->filter(fn (JobEvent $e) => $e->happened_at->between($from, $to))->keyBy('job_card_id');
        $jobs = $this->jobs()->whereIn('id', $ready->keys())->with('technician.user')
            ->get(['id', 'received_at', 'promised_on', 'device_type', 'technician_id', 'work_minutes']);

        $promised = $jobs->filter(fn (JobCard $j) => $j->promised_on !== null);
        $kept = $promised->filter(fn (JobCard $j) => $ready[$j->id]->happened_at->toDateString() <= $j->promised_on->toDateString())->count();

        $settings = app(SettingsService::class);
        $steps = JobEvent::query()->whereIn('job_card_id', $this->jobs()->select('id'))->whereBetween('happened_at', [$from, $to])
            ->whereNotNull('minutes_in_stage')->whereNotNull('from_state')->whereColumn('from_state', '!=', 'to_state')->with('job:id,express')->get(['job_card_id', 'from_state', 'minutes_in_stage']);
        $timed = 0;
        $onTime = 0;
        foreach ($steps as $e) {
            $hours = (int) $settings->get('service.sla.'.$e->from_state, 0);
            if ($hours <= 0) {
                continue;
            }
            $hours = $e->job?->express ? max(1, intdiv($hours, 2)) : $hours;
            $timed++;
            $onTime += (int) $e->minutes_in_stage <= $hours * 60 ? 1 : 0;
        }

        $days = max(1, (int) $from->diffInDays($to) + 1);
        $available = $days * 6 / 7 * max(1, (int) $settings->get('service.work_hours_per_day', 8)) * 60;

        return [
            'first_time_fix' => $back['rate'] === null ? null : round(100 - $back['rate'], 1),
            'promise_kept' => $promised->isEmpty() ? null : round($kept * 100 / $promised->count(), 1),
            'stages_on_time' => $timed === 0 ? null : round($onTime * 100 / $timed, 1),
            'by_device' => $jobs->filter(fn (JobCard $j) => $j->received_at !== null)->groupBy('device_type')
                ->map(fn (Collection $g, string $type): array => ['device_type' => $type, 'jobs' => $g->count(),
                    'avg_hours' => round($g->avg(fn (JobCard $j) => $j->received_at->diffInMinutes($ready[$j->id]->happened_at) / 60), 1)])
                ->sortByDesc('avg_hours')->values(),
            'utilisation' => $this->benchMinutes($from, $to)->map(fn (int $minutes, int $techId): array => [
                'technician' => (string) (Technician::acrossBranches()->with('user')->find($techId)?->name() ?? '—'),
                'hours' => round($minutes / 60, 1), 'rate' => round($minutes * 100 / $available, 1)])
                ->sortByDesc('hours')->values(),
        ];
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১৬৮ — মাসে মাসে কী আসছে: জমা নেওয়া কাজ যন্ত্রের ধরন বা ব্র্যান্ড ধরে (দেখা শাখার, বাতিলসহ — জমাই মাপ)।
     *   ⓘ ব্র্যান্ড বড় হাতের-ছোট হাতের এক ধরা; সবচেয়ে বেশি ১২টা, বাকি "অন্যান্য"।
     *
     * @return array{months: list<string>, rows: list<array{key: string, months: array<string, int>, total: int}>}
     */
    public function intakeMonths(int $months, string $by, ?Carbon $until = null): array
    {
        $months = max(2, min(12, $months));
        $by = $by === 'brand' ? 'brand' : 'device_type';
        $last = ($until ?? now())->copy()->startOfMonth();
        $first = $last->copy()->subMonthsNoOverflow($months - 1);
        $cols = [];
        for ($i = 0; $i < $months; $i++) {
            $cols[] = $first->copy()->addMonthsNoOverflow($i)->format('Y-m');
        }
        $jobs = $this->jobs()->whereBetween('received_at', [$first, $last->copy()->endOfMonth()])->get(['id', 'received_at', 'device_type', 'brand']);
        $label = fn (JobCard $j): string => $by === 'brand'
            ? (trim((string) $j->brand) === '' ? '—' : mb_convert_case(trim((string) $j->brand), MB_CASE_TITLE))
            : (string) $j->device_type;
        $grouped = $jobs->groupBy($label)->map(fn (Collection $g, string $k) => [
            'key' => $k,
            'months' => collect($cols)->mapWithKeys(fn (string $m) => [$m => $g->filter(fn (JobCard $j) => $j->received_at->format('Y-m') === $m)->count()])->all(),
            'total' => $g->count(),
        ])->sortByDesc('total')->values();
        if ($grouped->count() > 12) {
            $rest = $grouped->slice(11);
            $grouped = $grouped->take(11)->push([
                'key' => '…',
                'months' => collect($cols)->mapWithKeys(fn (string $m) => [$m => (int) $rest->sum(fn (array $r) => $r['months'][$m])])->all(),
                'total' => (int) $rest->sum('total'),
            ]);
        }

        return ['months' => $cols, 'rows' => $grouped->values()->all()];
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১৬৬ — টেকনিশিয়ানের মাসে মাসে KPI: শেষ :months মাস, প্রতি মাসে [[technicians()]]-এর একই হিসাব
     *   (কাজ শেষ, CSAT, আবার ফেরতের হার, গড় মিনিট) — মাসের মাপ একই সংজ্ঞায়, যাতে রিপোর্টের পাতার সঙ্গে মেলে।
     *
     * @return array{months: list<string>, rows: Collection<int, array{technician: string, months: array<string, array<string, mixed>>}>}
     */
    public function technicianMonths(int $months, ?Carbon $until = null): array
    {
        $months = max(2, min(12, $months));
        $last = ($until ?? now())->copy()->startOfMonth();
        $cols = [];
        $rows = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = $last->copy()->subMonthsNoOverflow($i);
            $key = $start->format('Y-m');
            $cols[] = $key;
            foreach ($this->technicians($start->copy(), $start->copy()->endOfMonth()) as $r) {
                $rows[$r['technician_id']]['technician'] = $r['technician'];
                $rows[$r['technician_id']]['months'][$key] = [
                    'done' => $r['done'], 'csat' => $r['csat'], 'comeback_rate' => $r['comeback_rate'], 'avg_minutes' => $r['avg_minutes'],
                ];
            }
        }

        return ['months' => $cols, 'rows' => collect($rows)->sortBy('technician')->values()];
    }

    /**
     * ⭐ সার্ভিসের ফাঁক ১৫২ — দিনের লক্ষ্য আর অর্জন: সেদিন কোন টেকনিশিয়ানের হাতে কয়টা কাজ "প্রস্তুত" ধাপে গেল
     *   ([[JobEvent]]-এর ধাপ বদল; এক কাজ দুবার প্রস্তুত হলে একবারই)। ⓘ লক্ষ্য দেওয়া সক্রিয় টেকনিশিয়ান, দেখা শাখার।
     *
     * @return Collection<int, array{technician: string, target: int, done: int, percent: int}>
     */
    public function targets(Carbon $day): Collection
    {
        $done = JobEvent::query()->where('to_state', JobCard::READY)->whereNotNull('technician_id')
            ->whereBetween('happened_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()])
            ->whereIn('job_card_id', $this->jobs()->select('svc_job_cards.id'))
            ->get(['job_card_id', 'technician_id'])->unique('job_card_id')->countBy('technician_id');

        return ViewedBranch::narrow(Technician::query(), 'svc_technicians.branch_id')->with('user')
            ->where('is_active', true)->whereNotNull('daily_target')->where('daily_target', '>', 0)->get()
            ->map(fn (Technician $t) => [
                'technician' => $t->name(), 'target' => (int) $t->daily_target, 'done' => $n = (int) ($done[$t->id] ?? 0),
                'percent' => (int) min(999, round($n * 100 / max(1, (int) $t->daily_target))),
            ])->sortBy('percent')->values();
    }

    private function jobs(): Builder
    {
        return ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id');
    }

    /**
     * ⭐ সপ্তাহ ধরে — গড় মেরামতের সময় (ঘণ্টা), হাতে দেওয়া আর আবার-ফেরত; শেষ `$weeks` সপ্তাহ, পুরোনো আগে।
     *
     * @return list<array{from: Carbon, to: Carbon, avg_hours: float, median_hours: float, delivered: int, comebacks: int}>
     */
    public function weekly(int $weeks = 8): array
    {
        $end = Carbon::today()->endOfDay();
        $spans = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $to = $end->copy()->subWeeks($i);
            $spans[] = [$to->copy()->subDays(6)->startOfDay(), $to];
        }
        if ($spans === []) {
            return [];
        }
        $start = $spans[0][0];

        /*
         * ⓘ সব সপ্তাহ একবারে পড়া, তারপর সপ্তাহে ভাগ — হিসাব [[turnaround()]] আর [[comebackRate()]]-এরই
         *   (হোমের কোয়েরির ছাদ, ২৪ ডিসেম্বর ২০২৬: সপ্তাহপ্রতি চার-পাঁচটা প্রশ্নে আট সপ্তাহে ৪০টা হত)।
         */
        $events = JobEvent::query()->where('to_state', JobCard::READY)->whereColumn('from_state', '!=', 'to_state')->whereBetween('happened_at', [$start, $end])
            ->orderBy('happened_at')->get(['job_card_id', 'happened_at']);
        $readyJobs = $events->isEmpty() ? new Collection
            : $this->jobs()->whereIn('id', $events->pluck('job_card_id')->unique()->values())->get(['id', 'received_at', 'promised_on'])->keyBy('id');
        $delivered = $this->jobs()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$start, $end])
            ->get(['id', 'imei1', 'serial_no', 'delivered_at']);
        // ⓘ খালি IMEI/সিরিয়াল কোনোদিন মেলে না ([[cameBack()]]) — তাই বাদ দিলে ফল একই
        $withDevice = $delivered->filter(fn ($j): bool => ! blank($j->getAttribute('imei1')) || ! blank($j->getAttribute('serial_no')))->values();
        $later = $this->laterJobs($withDevice, $start);

        $out = [];
        foreach ($spans as [$from, $to]) {
            $in = fn ($at): bool => $at instanceof CarbonInterface && $at->greaterThanOrEqualTo($from) && $at->lessThanOrEqualTo($to);
            $tat = self::turnaroundOf($events->filter(fn ($e): bool => $in($e->happened_at))->unique('job_card_id'), $readyJobs);
            $done = $withDevice->filter(fn ($j): bool => $in($j->getAttribute('delivered_at')))->values();
            $back = count(self::cameBack($done, $later->filter(fn ($l): bool => $l->received_at instanceof CarbonInterface && $l->received_at->greaterThanOrEqualTo($from))));
            $out[] = ['from' => $from, 'to' => $to, 'avg_hours' => $tat['avg_hours'] ?? 0.0, 'median_hours' => $tat['median_hours'] ?? 0.0,
                'delivered' => $delivered->filter(fn ($j): bool => $in($j->getAttribute('delivered_at')))->count(), 'comebacks' => $back];
        }

        return $out;
    }

    /** ⓘ সেটিংয়ের হার/টাকা — ঋণাত্মক বা অঙ্ক নয় এমন হলে শূন্য; float ছাড়াই */
    private static function ceilUp(string $value): string
    {
        $whole = bcadd($value, '0', 0);

        return bccomp($value, $whole, 6) > 0 ? bcadd($whole, '1', 0) : $whole;
    }

    private static function nonNegative(mixed $value): string
    {
        return is_numeric($value) && bccomp((string) $value, '0', 6) > 0 ? (string) $value : '0';
    }
}
