<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Production\Models\Downtime;
use App\Modules\Production\Models\MaintenancePlan;
use App\Modules\Production\Models\ProductionOrderMove;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Models\WorkCenterClosure;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ মেশিনের রক্ষণাবেক্ষণ আর OEE — প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬ (SAP PM, D365 Asset management, Odoo Maintenance; OEE =
 *   availability × performance × quality, Nakajima/ISO 22400)।
 *
 * - সার্ভিসের ছক: প্রতি N দিনে বা N ঘণ্টা চলার পরে — "চলা" মানে মেঝের লেখা সময় ([[ProductionOrderTime]])। শেষ সার্ভিস =
 *   ছকের শুরুর দিন বা এই ছকের সবচেয়ে নতুন পেরোনো সার্ভিস-বন্ধ। সার্ভিস বসানো মানেই বন্ধের সময় লেখা (আগে বা পরে)।
 * - বিকল: শুরু লেখা, সারলে শেষ। খোলা বিকল আজ পর্যন্ত গোনে।
 * - ⭐ ধারণক্ষমতা: বন্ধের মিনিট সেই দিনের ঘড়ির মিনিট থেকে কাটে ([[WorkCenter::minutesAfterDown()]]), তাই ক্যালেন্ডার আর
 *   "কবে শেষ" নিজে থেকেই পিছোয়।
 * - ⭐ OEE, প্রতিটা কাজের জায়গা, একটা সময়ে:
 *   সময় (A) = (পরিকল্পিত ঘড়ি − বিকল) ÷ পরিকল্পিত ঘড়ি; পরিকল্পিত ঘড়ি = শিফট × ঘণ্টা × মেশিন, ছুটি/বন্ধের দিন আর সার্ভিস বাদে।
 *   গতি (P) = আদর্শ মিনিট ÷ লেখা মিনিট (১০০%-এ ছাদ); আদর্শ = BOM-এর ধাপের মিনিট ÷ ফলন × (ভালো + নষ্ট) একক।
 *   মান (Q) = ভালো ÷ (ভালো + নষ্ট) — তৈরি মালের গ্রহণ আর লেখা নষ্ট থেকে।
 */
final class Maintenance
{
    /**
     * ⭐ প্রতিটা চালু ছক — শেষ সার্ভিস, তারপর কত ঘণ্টা চলল, পরের দিন, আর এখন পাওনা কি না।
     *
     * @return list<array{plan: MaintenancePlan, last: ?string, run_hours: string, next_on: ?string, due: bool, scheduled: ?string}>
     */
    public function schedule(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $now = CarbonImmutable::now();
        $rows = [];

        foreach (MaintenancePlan::query()->where('is_active', true)->with('workCenter')->orderBy('work_center_id')->orderBy('id')->get() as $plan) {
            $lastService = Downtime::query()->where('plan_id', $plan->id)->where('starts_at', '<=', $now)->max('starts_at');
            $last = collect([$plan->last_done_on?->toDateString(), $lastService ? CarbonImmutable::parse($lastService)->toDateString() : null])->filter()->max();
            $runHours = bcdiv($this->runMinutes((int) $plan->work_center_id, $last), '60', 2);
            $nextOn = $plan->every_days ? CarbonImmutable::parse($last ?? $plan->created_at ?? $today)->addDays((int) $plan->every_days)->toDateString() : null;
            $byHours = $plan->every_run_hours !== null && bccomp($runHours, (string) $plan->every_run_hours, 2) >= 0;
            $scheduled = Downtime::query()->where('plan_id', $plan->id)->where('starts_at', '>', $now)->min('starts_at');

            $rows[] = ['plan' => $plan, 'last' => $last, 'run_hours' => $runHours, 'next_on' => $nextOn,
                'due' => $scheduled === null && ($byHours || ($nextOn !== null && $nextOn <= $today->toDateString())),
                'scheduled' => $scheduled ? CarbonImmutable::parse($scheduled)->toDateTimeString() : null];
        }

        return $rows;
    }

    /** ⭐ সার্ভিস বসানো — ছকের মিনিট ধরে বন্ধের সময় (আজ, পরে বা আগে হয়ে যাওয়া) */
    public function service(MaintenancePlan $plan, string $startsAt, ?int $minutes = null, ?string $note = null): Downtime
    {
        $start = CarbonImmutable::parse($startsAt);
        $end = $start->addMinutes(max(1, $minutes ?? (int) $plan->duration_minutes));

        /*
         * ⛔ একই জায়গায় সময়ে-মেলা দ্বিতীয় সার্ভিস নয় — দুবার চাপলে দুই সারি বসত, আর [[downMinutes()]] দুটোই যোগ করত:
         *   ক্যালেন্ডারে আর OEE-তে একই বন্ধ দুবার কাটা (প্রোডাকশন নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬)। জায়গার সারিতে তালা, তারপর দেখা।
         */
        return DB::transaction(function () use ($plan, $start, $end, $note): Downtime {
            WorkCenter::query()->whereKey($plan->work_center_id)->lockForUpdate()->first();
            $booked = Downtime::query()->where('work_center_id', $plan->work_center_id)->where('kind', Downtime::MAINTENANCE)
                ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
            if ($booked) {
                throw ValidationException::withMessages(['starts_at' => __('production::message.mp_already_booked')]);
            }

            return Downtime::query()->create(['company_id' => CompanyContext::id(), 'work_center_id' => $plan->work_center_id,
                'kind' => Downtime::MAINTENANCE, 'plan_id' => $plan->id, 'starts_at' => $start, 'ends_at' => $end,
                'reason' => $note ?? $plan->name, 'created_by' => auth()->id()]);
        });
    }

    /** ⭐ বিকল — শুরু লেখা; একই জায়গায় একটা খোলা বিকল থাকতে আরেকটা নয় */
    public function breakdown(WorkCenter $center, string $startsAt, string $reason): Downtime
    {
        $start = CarbonImmutable::parse($startsAt);
        if ($start->greaterThan(CarbonImmutable::now()->addMinutes(5))) {
            throw ValidationException::withMessages(['starts_at' => __('production::message.down_not_future')]);
        }

        return DB::transaction(function () use ($center, $start, $reason): Downtime {
            WorkCenter::query()->whereKey($center->id)->lockForUpdate()->first();
            if (Downtime::query()->where('work_center_id', $center->id)->where('kind', Downtime::BREAKDOWN)->whereNull('ends_at')->exists()) {
                throw ValidationException::withMessages(['work_center_id' => __('production::message.down_already_open', ['center' => $center->code])]);
            }

            return Downtime::query()->create(['company_id' => CompanyContext::id(), 'work_center_id' => $center->id, 'kind' => Downtime::BREAKDOWN,
                'starts_at' => $start, 'reason' => $reason, 'created_by' => auth()->id()]);
        });
    }

    /** ⭐ সারানো — খোলা বিকলের শেষ; শুরুর আগে নয়, ভবিষ্যতে নয় */
    public function repaired(Downtime $down, string $endsAt): Downtime
    {
        $end = CarbonImmutable::parse($endsAt);
        if (! $down->isOpen()) {
            throw ValidationException::withMessages(['ends_at' => __('production::message.down_not_open')]);
        }
        if ($end->lessThan($down->starts_at) || $end->greaterThan(CarbonImmutable::now()->addMinutes(5))) {
            throw ValidationException::withMessages(['ends_at' => __('production::message.down_bad_end')]);
        }
        $down->forceFill(['ends_at' => $end, 'ended_by' => auth()->id()])->save();

        return $down;
    }

    /**
     * ⭐ বন্ধের মিনিট — জায়গা → দিন → ধরন → মিনিট, দিনের সীমায় কাটা; খোলা বিকল এখন পর্যন্ত।
     *
     * @param  list<int>  $centers
     * @return array<int, array<string, array<string, int>>>
     */
    public function downMinutes(array $centers, CarbonImmutable $from, CarbonImmutable $to): array
    {
        if ($centers === []) {
            return [];
        }
        $start = $from->startOfDay();
        $end = $to->addDay()->startOfDay();
        $now = CarbonImmutable::now();
        $out = [];

        $rows = Downtime::query()->whereIn('work_center_id', $centers)->where('starts_at', '<', $end)
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $start))->get();
        foreach ($rows as $d) {
            $a = CarbonImmutable::parse($d->starts_at)->max($start);
            $b = ($d->ends_at ? CarbonImmutable::parse($d->ends_at) : $now)->min($end);
            for ($day = $a->startOfDay(); $day->lessThan($b); $day = $day->addDay()) {
                $s = $a->max($day);
                $e = $b->min($day->addDay());
                $minutes = (int) floor(($e->getTimestamp() - $s->getTimestamp()) / 60);
                if ($minutes > 0) {
                    $key = $day->toDateString();
                    $out[(int) $d->work_center_id][$key][$d->kind] = ($out[(int) $d->work_center_id][$key][$d->kind] ?? 0) + $minutes;
                }
            }
        }

        return $out;
    }

    /**
     * ⭐ OEE — প্রতিটা নিজস্ব কাজের জায়গা, [from, to] দিনগুলোতে (উপরের ব্যাখ্যা)।
     *
     * @return list<array<string, mixed>>
     */
    public function oee(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $company = (int) CompanyContext::id();
        $centers = WorkCenter::query()->where('kind', '!=', WorkCenter::OUTSIDE)->orderBy('code')->get();
        $down = $this->downMinutes($centers->pluck('id')->map(fn ($i) => (int) $i)->all(), $from, $to);
        $closed = WorkCenterClosure::query()->whereBetween('closed_on', [$from->toDateString(), $to->toDateString()])->get(['work_center_id', 'closed_on'])
            ->mapWithKeys(fn (WorkCenterClosure $c) => [((int) $c->work_center_id).'|'.$c->closed_on->toDateString() => true])->all();

        $logged = DB::table('prd_order_times as t')->join('prd_orders as o', 'o.id', '=', 't.order_id')->where('o.company_id', $company)
            ->whereBetween('t.logged_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('t.work_center_id')->selectRaw('t.work_center_id as wc, SUM(t.minutes) as m')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->wc => (string) $r->m])->all();

        // ⓘ ভালো আর নষ্ট একক, আর তাদের আদর্শ মিনিট — যে আদেশের BOM-এ এই জায়গার ধাপ আছে, সময়ের মধ্যে গ্রহণ বা নষ্ট লেখা
        $made = DB::table('prd_order_moves as mv')->join('prd_orders as o', 'o.id', '=', 'mv.order_id')
            ->join('prd_boms as b', 'b.id', '=', 'o.bom_id')
            // ⓘ এক BOM-এ একই জায়গার দুই ধাপ হলে একক দুইবার নয় — ধাপগুলো জায়গাপ্রতি এক সারিতে, মিনিট যোগ করে
            ->joinSub(DB::table('prd_bom_steps')->groupBy('bom_id', 'work_center_id')->select(['bom_id', 'work_center_id'])->selectRaw('SUM(minutes) as minutes'),
                's', 's.bom_id', '=', 'o.bom_id')
            ->where('o.company_id', $company)
            ->whereIn('mv.kind', [ProductionOrderMove::OUTPUT, ProductionOrderMove::SCRAP])
            ->whereBetween('mv.moved_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('s.work_center_id')
            ->select('s.work_center_id')
            ->selectRaw("SUM(CASE WHEN mv.kind = '".ProductionOrderMove::OUTPUT."' THEN mv.qty ELSE 0 END) as good")
            ->selectRaw("SUM(CASE WHEN mv.kind = '".ProductionOrderMove::SCRAP."' THEN mv.qty ELSE 0 END) as scrap")
            ->selectRaw('SUM(mv.qty * s.minutes / NULLIF(b.yield_qty, 0)) as ideal')
            ->get()->keyBy('work_center_id');

        $rows = [];
        foreach ($centers as $center) {
            $id = (int) $center->id;
            // ⓘ bcmath, float নয় — অর্ধেক মিনিট উপরে গোল (আগের round()-এর মতো)
            $clockPerDay = (int) bcadd(bcmul(bcmul(bcmul((string) max(0, (int) $center->shifts), (string) ($center->shift_hours ?? '0'), 4), '60', 4),
                (string) max(0, (int) $center->units), 4), '0.5', 0);
            $planned = 0;
            $broken = 0;
            $serviced = 0;
            for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
                $d = $day->toDateString();
                if ($clockPerDay === 0 || in_array($day->dayOfWeekIso, $center->offDays(), true) || isset($closed['0|'.$d]) || isset($closed[$id.'|'.$d])) {
                    continue;
                }
                $units = max(1, (int) $center->units);
                $m = min($clockPerDay, ($down[$id][$d][Downtime::MAINTENANCE] ?? 0) * $units);
                $b = min($clockPerDay - $m, ($down[$id][$d][Downtime::BREAKDOWN] ?? 0) * $units);
                $planned += $clockPerDay - $m;
                $serviced += $m;
                $broken += $b;
            }
            $run = $planned - $broken;
            $log = (string) ($logged[$id] ?? '0');
            $good = (string) ($made[$id]->good ?? '0');
            $scrap = (string) ($made[$id]->scrap ?? '0');
            $ideal = (string) ($made[$id]->ideal ?? '0');
            $total = bcadd($good, $scrap, 4);

            $a = $planned > 0 ? bcdiv((string) $run, (string) $planned, 6) : null;
            $p = bccomp($log, '0', 4) > 0 ? bcdiv($ideal, $log, 6) : null;
            $p = $p !== null && bccomp($p, '1', 6) > 0 ? '1.000000' : $p;
            $q = bccomp($total, '0', 4) > 0 ? bcdiv($good, $total, 6) : null;

            if ($planned === 0 && $log === '0' && bccomp($total, '0', 4) === 0 && ! $center->is_active) {
                continue;
            }
            $rows[] = ['center' => $center, 'planned' => $planned, 'serviced' => $serviced, 'broken' => $broken, 'run' => $run,
                'logged' => bcadd($log, '0', 2), 'ideal' => bcadd($ideal, '0', 2), 'good' => $good, 'scrap' => $scrap,
                'a' => $a, 'p' => $p, 'q' => $q,
                'oee' => $a !== null && $p !== null && $q !== null ? bcmul(bcmul($a, $p, 6), $q, 6) : null];
        }

        return $rows;
    }

    /** ⓘ এই জায়গায় সেদিনের পর থেকে কত মিনিট লেখা (null = শুরু থেকে) */
    private function runMinutes(int $center, ?string $after): string
    {
        return (string) (DB::table('prd_order_times as t')->join('prd_orders as o', 'o.id', '=', 't.order_id')
            ->where('o.company_id', (int) CompanyContext::id())->where('t.work_center_id', $center)
            ->when($after !== null, fn ($q) => $q->where('t.logged_on', '>', $after))
            ->sum('t.minutes') ?: '0');
    }
}
