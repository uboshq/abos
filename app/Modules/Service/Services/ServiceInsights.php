<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\DocumentStatus;
use App\Core\Support\ViewedBranch;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\Estimate;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobEvent;
use App\Modules\Service\Models\JobSublet;
use App\Modules\Service\Models\Loaner;
use App\Modules\Service\Models\PackageSale;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\WorkSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ⭐ সার্ভিসের পঞ্চম ফাঁকের তালিকা (১৭১–১৮৫) — "আরও রিপোর্ট" পাতার হিসাব ([[ServiceInsightsController]])।
 * ⓘ সব হিসাব জব কার্ড আর তার সঙ্গের সারি থেকে; হেডারের শাখা মানে (জবের শাখা ধরে); টাকা bcmath-এ, ৪ ঘর।
 */
final class ServiceInsights
{
    /**
     * ⭐ ফাঁক ১৭৩ — বাইরের মেরামতকারী ধরে (ServiceTitan-এর "subcontractor performance"): সময়কালে পাঠানো কাজ, খরচ,
     *   ফেরতের গড় দিন, দেরি (কথার দিনের পরে ফেরত, বা কথার দিন পেরিয়ে এখনো বাইরে), এখনো বাইরে। নাম বড়-ছোট হাতের অক্ষর মানে না।
     *
     * @return Collection<int, array{vendor: string, sent: int, cost: string, avg_days: ?float, late: int, out: int}>
     */
    public function sublets(Carbon $from, Carbon $to): Collection
    {
        $rows = JobSublet::query()->whereIn('job_card_id', $this->jobs()->select('svc_job_cards.id'))
            ->whereBetween('sent_at', [$from, $to])->get(['vendor_name', 'cost', 'expected_on', 'sent_at', 'returned_at']);

        return $rows->groupBy(fn (JobSublet $s) => mb_strtolower(trim((string) $s->vendor_name)))
            ->map(function (Collection $g): array {
                $back = $g->filter(fn (JobSublet $s) => $s->returned_at !== null && $s->sent_at !== null);

                return [
                    'vendor' => trim((string) $g->first()->vendor_name),
                    'sent' => $g->count(),
                    'cost' => (string) $g->reduce(fn (string $sum, JobSublet $s) => bcadd($sum, (string) ($s->cost ?? '0'), 4), '0'),
                    'avg_days' => $back->isEmpty() ? null : round($back->avg(fn (JobSublet $s) => $s->sent_at->diffInHours($s->returned_at) / 24), 1),
                    'late' => $g->filter(fn (JobSublet $s) => $s->expected_on !== null
                        && ($s->returned_at !== null ? $s->returned_at->toDateString() > $s->expected_on->toDateString() : $s->expected_on->toDateString() < Carbon::today()->toDateString()))->count(),
                    'out' => $g->whereNull('returned_at')->count(),
                ];
            })
            ->sortByDesc('sent')->values();
    }

    /**
     * ⭐ ফাঁক ১৭৪ — বারবার আসা গ্রাহক (RepairShopr-এর "returning customers", Shopmonkey-র "customer retention"): সময়কালে কাজ দেওয়া
     *   গ্রাহক (গ্রাহক-রেকর্ড থাকলে সেটা, নইলে ফোন), তাঁদের কতজন আগেও এসেছেন, আর সবচেয়ে বেশি কাজের ১০ জন — কাজ আর নিশ্চিত বিলের টাকা।
     *
     * @return array{customers: int, returning: int, returning_pct: ?float, top: Collection<int, array{name: string, phone: string, jobs: int, billed: string}>}
     */
    public function customers(Carbon $from, Carbon $to): array
    {
        $jobs = $this->jobs()->with('invoice')->whereBetween('received_at', [$from, $to])
            ->get(['id', 'customer_id', 'customer_name', 'customer_phone', 'sales_invoice_id']);
        $key = fn ($j) => $j->customer_id !== null ? 'c'.$j->customer_id : 'p'.preg_replace('/\D+/', '', (string) $j->customer_phone);
        $groups = $jobs->groupBy($key)->reject(fn ($g, $k) => $k === 'p');

        // ⓘ ফোন মেলানো শেষের ১০ অঙ্কে — "01712-880044" আর "01712880044" একই; আগের কাজ customer_id-তে আর এখনকার কেবল ফোনে
        //   (বা উল্টো) হলেও ফিরে আসা ধরা হয় — দুই চাবির যেকোনোটা মিললেই (abos-64)
        $tail = fn ($phone): string => substr((string) preg_replace('/\D+/', '', (string) $phone), -10);
        $ids = $jobs->pluck('customer_id')->filter()->unique()->values();
        $tails = $jobs->pluck('customer_phone')->map($tail)->filter(fn ($t) => strlen($t) === 10)->unique()->values();
        $digits = "SUBSTR(REPLACE(REPLACE(REPLACE(REPLACE(customer_phone, '-', ''), ' ', ''), '+', ''), '.', ''), -10)";
        $earlier = $this->jobs()->where('received_at', '<', $from)
            ->where(fn (Builder $q) => $q->whereIn('customer_id', $ids)
                ->when($tails->isNotEmpty(), fn ($w) => $w->orWhereRaw($digits.' IN ('.implode(',', array_fill(0, $tails->count(), '?')).')', $tails->all())))
            ->get(['customer_id', 'customer_phone']);
        $oldIds = $earlier->pluck('customer_id')->filter()->map(fn ($id) => (int) $id)->flip();
        $oldTails = $earlier->pluck('customer_phone')->map($tail)->filter(fn ($t) => strlen($t) === 10)->flip();
        $returning = $groups->filter(fn (Collection $g) => $g->contains(fn ($j) => ($j->customer_id !== null && $oldIds->has((int) $j->customer_id))
            || (strlen($tail($j->customer_phone)) === 10 && $oldTails->has($tail($j->customer_phone)))))->count();

        // ⓘ এক বিলে কয়েকটা কাজ (ব্যাচ) — বিল একবারই গোনা (abos-64)
        $billed = fn (Collection $g) => (string) $g->filter(fn (JobCard $j) => $j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true))
            ->unique('sales_invoice_id')->reduce(fn (string $s, JobCard $j) => bcadd($s, (string) $j->invoice->total, 4), '0');

        return [
            'customers' => $groups->count(),
            'returning' => $returning,
            'returning_pct' => $groups->isEmpty() ? null : round($returning * 100 / $groups->count(), 1),
            'top' => $groups->map(fn (Collection $g) => ['name' => (string) $g->first()->customer_name, 'phone' => (string) $g->first()->customer_phone,
                'jobs' => $g->count(), 'billed' => $billed($g)])
                ->sort(fn ($a, $b) => ($b['jobs'] <=> $a['jobs']) ?: bccomp($b['billed'], $a['billed'], 4))->take(10)->values(),
        ];
    }

    /**
     * ⭐ ফাঁক ১৭৫ — লোনারের ব্যবহার (ServiceTitan-এর "equipment utilisation"): সময়কালে প্রতিটা লোনার কতবার গেল, কত দিন বাইরে
     *   (সময়কালের ভেতরের অংশটুকু), ব্যবহারের হার (%), ভাঙা ফেরত, আর এখন বাইরে থাকলে কত দিন ধরে।
     *
     * @return Collection<int, array{name: string, imei: string, issues: int, days_out: float, use_pct: float, damaged: int, out_days: ?int}>
     */
    public function loaners(Carbon $from, Carbon $to): Collection
    {
        $span = max(1, $from->diffInHours($to->copy()->min(now())) / 24);
        $loaners = ViewedBranch::narrow(Loaner::query(), 'svc_loaners.branch_id')->where('status', '!=', Loaner::RETIRED)
            ->with(['issues' => fn ($q) => $q->where('issued_at', '<=', $to)->where(fn ($w) => $w->whereNull('returned_at')->orWhere('returned_at', '>=', $from))])
            ->orderBy('name')->get();

        return $loaners->map(function (Loaner $l) use ($from, $to, $span): array {
            $days = 0.0;
            foreach ($l->issues as $i) {
                $start = $i->issued_at->copy()->max($from);
                $end = ($i->returned_at ?? now())->copy()->min($to)->min(now());
                $days += max(0, $start->diffInHours($end, false) / 24);
            }
            $open = $l->issues->firstWhere('returned_at', null);

            return [
                'name' => (string) $l->name, 'imei' => (string) $l->imei,
                'issues' => $l->issues->filter(fn ($i) => $i->issued_at->between($from, $to))->count(),
                'days_out' => round($days, 1),
                'use_pct' => round(min(100, $days * 100 / $span), 1),
                'damaged' => $l->issues->filter(fn ($i) => (bool) $i->damaged && $i->returned_at !== null && $i->returned_at->between($from, $to))->count(),
                'out_days' => $open === null ? null : (int) $open->issued_at->diffInDays(now()),
            ];
        })->sortByDesc('use_pct')->values();
    }

    /**
     * ⭐ ফাঁক ১৭৬ — বুকিং থেকে কাজ (Shopmonkey-র "appointment conversion"): সময়কালে আসা বুকিং — অনলাইন আর দোকানে লেখা আলাদা —
     *   কয়টা জব হলো, ফেরানো, গ্রাহক বাতিল করলেন, এখনো সাড়া নেই; রূপান্তরের হার; আর ফেরানোর কারণ (সবচেয়ে বেশি আগে)।
     *
     * @return array{rows: Collection<int, array{channel: string, total: int, jobs: int, declined: int, cancelled: int, waiting: int, rate: ?float}>, reasons: Collection<int, array{reason: string, count: int}>}
     */
    public function bookings(Carbon $from, Carbon $to): array
    {
        $all = ViewedBranch::narrow(Booking::query(), 'svc_bookings.branch_id')->whereBetween('created_at', [$from, $to])
            ->get(['id', 'state', 'job_card_id', 'walk_in', 'decline_reason']);
        $row = fn (string $channel, Collection $g) => [
            'channel' => $channel, 'total' => $g->count(),
            'jobs' => $jobs = $g->whereNotNull('job_card_id')->count(),
            'declined' => $g->where('state', Booking::DECLINED)->count(),
            'cancelled' => $g->where('state', Booking::CANCELLED)->count(),
            'waiting' => $g->where('state', Booking::NEW)->count(),
            'rate' => $g->isEmpty() ? null : round($jobs * 100 / $g->count(), 1),
        ];

        return [
            'rows' => collect([
                $row('online', $all->filter(fn ($b) => ! (bool) $b->walk_in)),
                $row('walk_in', $all->filter(fn ($b) => (bool) $b->walk_in)),
            ])->filter(fn ($r) => $r['total'] > 0)->push($row('all', $all))->values(),
            'reasons' => $all->where('state', Booking::DECLINED)
                ->groupBy(fn ($b) => mb_strtolower(trim((string) $b->decline_reason)) ?: '—')
                ->map(fn (Collection $g) => ['reason' => trim((string) $g->first()->decline_reason) ?: '—', 'count' => $g->count()])
                ->sortByDesc('count')->take(10)->values(),
        ];
    }

    /**
     * ⭐ ফাঁক ১৭৭ — এস্টিমেট থেকে কাজ (Shopmonkey/RepairShopr-এর "estimate conversion"): সময়কালে লেখা এস্টিমেট — কয়টা আর কত টাকার,
     *   কয়টা জব হলো আর কত টাকার, মেয়াদ পেরিয়ে পড়ে আছে কয়টা, এখনো মেয়াদে কয়টা; সংখ্যায় আর টাকায় রূপান্তরের হার।
     *
     * @return array{count: int, value: string, converted: int, converted_value: string, expired: int, open: int, rate: ?float, value_rate: mixed}
     */
    public function estimates(Carbon $from, Carbon $to): array
    {
        $rows = ViewedBranch::narrow(Estimate::query(), 'svc_estimates.branch_id')->whereBetween('created_at', [$from, $to])
            ->get(['id', 'total', 'valid_until', 'job_card_id']);
        $value = fn (Collection $g) => (string) $g->reduce(fn (string $s, Estimate $e) => bcadd($s, (string) ($e->total ?? '0'), 4), '0');
        $done = $rows->whereNotNull('job_card_id');
        $left = $rows->whereNull('job_card_id');
        $today = Carbon::today()->toDateString();
        $all = $value($rows);
        $won = $value($done);

        return [
            'count' => $rows->count(), 'value' => $all,
            'converted' => $done->count(), 'converted_value' => $won,
            'expired' => $left->filter(fn (Estimate $e) => $e->valid_until !== null && $e->valid_until->toDateString() < $today)->count(),
            'open' => $left->filter(fn (Estimate $e) => $e->valid_until === null || $e->valid_until->toDateString() >= $today)->count(),
            'rate' => $rows->isEmpty() ? null : round($done->count() * 100 / $rows->count(), 1),
            'value_rate' => bccomp($all, '0', 4) > 0 ? \App\Core\Support\Money::round(bcdiv(bcmul($won, '100', 6), $all, 4), 1) : null,
        ];
    }

    /**
     * ⭐ ফাঁক ১৭৯ — কখন কাজ জমা পড়ে (ServiceTitan-এর "call volume by hour"): সপ্তাহের দিন (শনিবার আগে) × দুই ঘণ্টার ঘর,
     *   সময়কালে জমা পড়া জব — কোন সময়ে কাউন্টারে বেশি লোক লাগে।
     *
     * @return array{days: list<int>, bands: list<int>, cells: array<int, array<int, int>>, max: int, total: int}
     */
    public function intakeHeat(Carbon $from, Carbon $to): array
    {
        $days = [Carbon::SATURDAY, Carbon::SUNDAY, Carbon::MONDAY, Carbon::TUESDAY, Carbon::WEDNESDAY, Carbon::THURSDAY, Carbon::FRIDAY];
        $bands = range(0, 22, 2);
        $cells = [];
        foreach ($days as $d) {
            $cells[$d] = array_fill_keys($bands, 0);
        }
        $times = $this->jobs()->whereBetween('received_at', [$from, $to])->pluck('received_at');
        foreach ($times as $t) {
            $at = Carbon::parse($t);
            $cells[$at->dayOfWeek][intdiv($at->hour, 2) * 2]++;
        }
        $max = 0;
        foreach ($cells as $row) {
            $max = max($max, ...array_values($row));
        }

        return ['days' => $days, 'bands' => $bands, 'cells' => $cells, 'max' => $max, 'total' => $times->count()];
    }

    /**
     * ⭐ ফাঁক ১৮০ — চুক্তির লাভ (Salesforce Field Service-এর "service contract profitability"): সময়কালের সাথে মেলে এমন চালু চুক্তি —
     *   চুক্তির দাম বনাম তার আওতার সব কাজের খরচ (মজুদ থেকে যাওয়া যন্ত্রাংশ + ঘড়ির সময় × ঘণ্টার মজুরি + বাইরের মেরামত), লাভ,
     *   আর চুক্তির সময়ের কত অংশ গেছে। লোকসানের চুক্তি আগে।
     *
     * @return Collection<int, array{id: int, no: string, customer: string, price: string, jobs: int, cost: string, profit: string, time_pct: float}>
     */
    public function contracts(Carbon $from, Carbon $to): Collection
    {
        $rate = self::rate();
        $contracts = ViewedBranch::narrow(Contract::query(), 'svc_contracts.branch_id')->where('status', Contract::ACTIVE)
            ->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->with('customer')->get();
        $jobs = JobCard::query()->whereIn('contract_id', $contracts->pluck('id'))->withSum('sublets', 'cost')
            ->get(['id', 'contract_id', 'parts_issue_cost', 'work_minutes'])->groupBy('contract_id');

        return $contracts->map(function (Contract $c) use ($jobs, $rate): array {
            $mine = $jobs->get($c->id, collect());
            $cost = (string) $mine->reduce(fn (string $s, JobCard $j) => bcadd($s, self::jobCost($j, $rate), 4), '0');
            $days = max(1, (int) $c->starts_on->diffInDays($c->ends_on));
            $gone = min($days, max(0, (int) $c->starts_on->diffInDays(Carbon::today(), false)));

            return ['id' => (int) $c->id, 'no' => (string) $c->document_no, 'customer' => (string) ($c->customer?->name() ?? '—'),
                'price' => bcadd((string) $c->price, '0', 4), 'jobs' => $mine->count(), 'cost' => $cost,
                'profit' => bcsub((string) $c->price, $cost, 4), 'time_pct' => round($gone * 100 / $days, 1)];
        })->sort(fn ($a, $b) => bccomp($a['profit'], $b['profit'], 4))->values();
    }

    /**
     * ⭐ ফাঁক ১৮১ — প্যাকেজের অব্যবহৃত দায় (আগাম নেওয়া টাকা যার কাজ এখনো বাকি — IFRS 15-এর "contract liability"): প্যাকেজ ধরে
     *   চালু বিক্রি কয়টা, বিক্রির টাকা, ব্যবহারে গেছে কত (ফেরানো ব্যবহার বাদ), আর বাকি দায়। আজকের অবস্থা — সময়কাল লাগে না।
     *
     * @return Collection<int, array{package: string, sales: int, sold: string, used: string, owed: string}>
     */
    public function packageLiability(): Collection
    {
        // ⓘ মেয়াদ পেরোনো কিন্তু এখনো 'active' (মেয়াদ-শেষের কাজ চলেনি) বিক্রি দায় নয় (abos-64)
        $sales = ViewedBranch::narrow(PackageSale::query(), 'svc_package_sales.branch_id')->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', Carbon::today()->toDateString()))
            ->with(['package', 'uses' => fn ($q) => $q->whereNull('reversed_at')])->get();

        return $sales->groupBy('package_id')->map(function (Collection $g): array {
            $sold = (string) $g->reduce(fn (string $s, PackageSale $p) => bcadd($s, (string) $p->price, 4), '0');
            $used = (string) $g->reduce(fn (string $s, PackageSale $p) => $p->uses->reduce(fn (string $t, $u) => bcadd($t, (string) $u->value, 4), $s), '0');

            return ['package' => (string) ($g->first()->package?->name() ?? '—'), 'sales' => $g->count(), 'sold' => $sold, 'used' => $used,
                'owed' => bccomp($used, $sold, 4) >= 0 ? '0' : bcsub($sold, $used, 4)];
        })->sort(fn ($a, $b) => bccomp($b['owed'], $a['owed'], 4))->values();
    }

    /**
     * ⭐ ফাঁক ১৮২ — ব্র্যান্ড ধরে ওয়ারেন্টির খরচ (ServiceTitan-এর "warranty cost / recall cost"): সময়কালে হাতে দেওয়া ওয়ারেন্টির মতো
     *   কাজ ([[JobCard::isWarrantyLike()]]) — যন্ত্রাংশ, মজুরি, বাইরের মেরামত, ব্র্যান্ডের কাছে দাবি আর পাওয়া, আর নিজের পকেটের খরচ।
     *
     * @return Collection<int, array{brand: string, jobs: int, cost: string, claimed: string, received: string, net: string}>
     */
    public function warrantyCost(Carbon $from, Carbon $to): Collection
    {
        $rate = self::rate();
        // ⓘ ছাঁকনি SQL-এ ([[JobCard::isWarrantyLike()]]-এর একই নিয়ম), দরকারি কলামগুলোই (abos-64)
        $jobs = $this->jobs()->where('status', JobCard::DELIVERED)->whereBetween('delivered_at', [$from, $to])
            ->whereNotIn('intake_kind', [JobCard::OWN_PAID, JobCard::OUTSIDE])->withSum('sublets', 'cost')
            ->get(['svc_job_cards.id', 'brand', 'intake_kind', 'parts_issue_cost', 'work_minutes', 'claim_amount', 'claim_received']);

        // ⓘ দল ছোট হাতের অক্ষরে, দেখানো প্রথম আসল বানান ("iPhone", "HP" বদলায় না)
        return $jobs->groupBy(fn (JobCard $j) => mb_strtolower(trim((string) $j->brand)))
            ->map(function (Collection $g) use ($rate): array {
                $brand = trim((string) $g->first()->brand) === '' ? '—' : trim((string) $g->first()->brand);
                $cost = (string) $g->reduce(fn (string $s, JobCard $j) => bcadd($s, self::jobCost($j, $rate), 4), '0');
                $claimed = (string) $g->reduce(fn (string $s, JobCard $j) => bcadd($s, (string) ($j->claim_amount ?? '0'), 4), '0');
                $received = (string) $g->reduce(fn (string $s, JobCard $j) => bcadd($s, (string) ($j->claim_received ?? '0'), 4), '0');

                return ['brand' => $brand, 'jobs' => $g->count(), 'cost' => $cost, 'claimed' => $claimed, 'received' => $received,
                    'net' => bcsub($cost, $received, 4)];
            })->sort(fn ($a, $b) => bccomp($b['net'], $a['net'], 4))->values();
    }

    /**
     * ⭐ ফাঁক ১৮৩ — টেকনিশিয়ানের দক্ষতার ছক (Salesforce Field Service-এর "skills and certifications"): চালু টেকনিশিয়ান × দক্ষতা —
     *   আছে, ৩০ দিনের মধ্যে মেয়াদ ফুরাবে, মেয়াদ ফুরিয়েছে, বা নেই। কোন দক্ষতায় লোক কম, এক নজরে।
     *
     * @return array{skills: list<string>, rows: Collection<int, array{name: string, cells: array<string, string>}>, have: array<string, int>}
     */
    public function skills(): array
    {
        $soon = Carbon::today()->addDays(30);
        $techs = ViewedBranch::narrow(Technician::query(), 'svc_technicians.branch_id')->with('user')->where('is_active', true)->get();
        $rows = $techs->map(function (Technician $t) use ($soon): array {
            $cells = [];
            foreach (Technician::SKILLS as $skill) {
                $until = $t->skillUntil($skill);
                $cells[$skill] = ! in_array($skill, (array) ($t->skills ?? []), true) ? 'none'
                    : ($until === null ? 'ok' : ($until->lt(Carbon::today()) ? 'expired' : ($until->lte($soon) ? 'soon' : 'ok')));
            }

            return ['name' => $t->name(), 'cells' => $cells];
        })->sortBy('name')->values();
        $have = [];
        foreach (Technician::SKILLS as $skill) {
            $have[$skill] = $rows->filter(fn ($r) => in_array($r['cells'][$skill], ['ok', 'soon'], true))->count();
        }

        return ['skills' => Technician::SKILLS, 'rows' => $rows, 'have' => $have];
    }

    /**
     * ⭐ ফাঁক ১৮৫ — কোথায় কাজ হারাই (RepairShopr-এর "lost jobs", ServiceTitan-এর "cancelled job reasons"): সময়কালে বাতিল, গ্রাহক
     *   ফেরালেন, বা মেরামত হলো না — কোন ধাপ থেকে, আর লেখা কারণ (বড়-ছোট হাতের অক্ষর এক, বেশি আগে)।
     *
     * @return array{stages: Collection<int, array{to: string, from: string, count: int}>, reasons: Collection<int, array{to: string, reason: string, count: int}>, total: int}
     */
    public function lost(Carbon $from, Carbon $to): array
    {
        $ends = [JobCard::CANCELLED, JobCard::DECLINED, JobCard::UNREPAIRABLE];
        $events = JobEvent::query()->whereIn('job_card_id', $this->jobs()->select('svc_job_cards.id'))->whereIn('to_state', $ends)
            ->whereColumn('from_state', '!=', 'to_state')->whereBetween('happened_at', [$from, $to])
            ->orderBy('happened_at')->get(['job_card_id', 'from_state', 'to_state', 'note'])->unique('job_card_id');

        return [
            'total' => $events->count(),
            'stages' => $events->groupBy(fn ($e) => $e->to_state.'|'.$e->from_state)
                ->map(fn (Collection $g) => ['to' => (string) $g->first()->to_state, 'from' => (string) $g->first()->from_state, 'count' => $g->count()])
                ->sortByDesc('count')->values(),
            'reasons' => $events->groupBy(fn ($e) => $e->to_state.'|'.mb_strtolower(trim((string) $e->note)))
                ->map(fn (Collection $g) => ['to' => (string) $g->first()->to_state, 'reason' => trim((string) $g->first()->note) ?: '—', 'count' => $g->count()])
                ->sortByDesc('count')->take(15)->values(),
        ];
    }

    /**
     * ⭐ ফাঁক ১৮৮ — কাজের ঘড়ি কেন থামে: সময়কালে থামা ঘড়ি, কারণ ধরে (কারণ না দেওয়া আলাদা) — কতবার আর থামার আগে কত মিনিট কাজ।
     *
     * @return Collection<int, array{reason: ?string, count: int, minutes: int}>
     */
    public function clockStops(Carbon $from, Carbon $to): Collection
    {
        return WorkSession::query()->whereIn('job_card_id', $this->jobs()->select('svc_job_cards.id'))->whereBetween('ended_at', [$from, $to])
            ->get(['stop_reason', 'minutes'])->groupBy(fn ($s) => (string) $s->stop_reason)
            ->map(fn (Collection $g, string $r) => ['reason' => $r === '' ? null : $r, 'count' => $g->count(), 'minutes' => (int) $g->sum('minutes')])
            ->sortByDesc('count')->values();
    }

    /** ⓘ এক কাজের নিজের খরচ: মজুদ থেকে যাওয়া যন্ত্রাংশ + ঘড়ির সময় × ঘণ্টার মজুরি + বাইরের মেরামত ([[ServiceReports::profit()]]-এর একই ভাগ) */
    private static function jobCost(JobCard $j, string $rate): string
    {
        $parts = bcadd((string) ($j->parts_issue_cost ?? '0'), '0', 4);
        $labour = bcdiv(bcmul((string) (int) $j->work_minutes, $rate, 6), '60', 4);

        return bcadd(bcadd($parts, $labour, 4), bcadd((string) ($j->sublets_sum_cost ?? '0'), '0', 4), 4);
    }

    private static function rate(): string
    {
        $v = app(\App\Core\Services\SettingsService::class)->get('service.labour_cost_per_hour', 0);

        return is_numeric($v) && bccomp((string) $v, '0', 6) > 0 ? bcadd((string) $v, '0', 4) : '0';
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    public static function sum(Collection $rows, string $key): string
    {
        return (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, (string) $r[$key], 4), '0');
    }

    private function jobs(): Builder
    {
        return ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id');
    }
}
