<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\DocumentStatus;
use App\Core\Support\ViewedBranch;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Models\Estimate;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobSublet;
use App\Modules\Service\Models\Loaner;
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

        $ids = $jobs->pluck('customer_id')->filter()->unique()->values();
        $phones = $jobs->whereNull('customer_id')->pluck('customer_phone')->filter()->unique()->values();
        $before = $this->jobs()->where('received_at', '<', $from)
            ->where(fn (Builder $q) => $q->whereIn('customer_id', $ids)->orWhereIn('customer_phone', $phones))
            ->get(['customer_id', 'customer_phone'])->map($key)->unique()->flip();
        $returning = $groups->keys()->filter(fn ($k) => $before->has($k))->count();

        $billed = fn (Collection $g) => (string) $g->reduce(fn (string $s, JobCard $j) => $j->invoice !== null && in_array($j->invoice->status, DocumentStatus::POSTED, true)
            ? bcadd($s, (string) $j->invoice->total, 4) : $s, '0');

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
