<?php

declare(strict_types=1);

namespace App\Modules\Production\Services;

use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderTime;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Models\WorkCenterClosure;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * ⭐ ধারণক্ষমতার ক্যালেন্ডার — কোন কাজের জায়গা কোন দিন কত মিনিট ভরা, আর প্রতিটা খোলা আদেশ কবে শেষ হতে পারে
 *   (প্রোডাকশন স্যুট দ্বিতীয় ভাগ, কাজ ৩ — ২৩ ডিসেম্বর ২০২৬)।
 *
 * নিয়ম — সামনে-ভরাট, সীমিত ধারণক্ষমতায় (SAP PP-এর finite forward scheduling, D365-এর finite capacity, Odoo-র workcenter
 *   planning — তিনটারই একই মূল):
 *   - দিনের মিনিট [[WorkCenter::minutesOn()]]: শিফট × ঘণ্টা × মেশিন × দক্ষতা %; সাপ্তাহিক ছুটি আর বন্ধের দিনে শূন্য।
 *   - আদেশের ক্রম: আগে ছাড়া/চলমান (কথা দেওয়া কাজ), তারপর পরিকল্পিত; প্রতিটার ভিতরে পরিকল্পিত তারিখ, তারপর নম্বর।
 *   - আদেশের ধাপগুলো BOM-এর ক্রমে, একটার পরে আরেকটা — পরের ধাপ শুরু হয় আগেরটা যেদিন শেষ সেদিনই (ঘরে জায়গা থাকলে)।
 *   - ধাপের মিনিট: ছাড়া আদেশে আটকানো আদর্শ থেকে (ছাড়ার পরে BOM বদলালেও আদেশের কাজ বদলায় না), পরিকল্পিত আদেশে
 *     এখনকার BOM থেকে — এক ফলনের মিনিট × (পরিমাণ ÷ ফলন) + প্রস্তুতির মিনিট। লেখা সময় (মেঝে থেকে) বাদ যায়।
 *   - আজ শুরু: আজ যে সময় লেখা হয়েছে, তা আজকের ঘর থেকে আগেই কাটা। আগের দিনগুলো = লেখা আসল সময় (পরিকল্পনা নয়)।
 *   - বাইরের কারিগরের জায়গা ([[WorkCenter::OUTSIDE]]) ক্যালেন্ডারে নেই — তাঁর সময় আমাদের ঘণ্টায় নয়।
 * ⛔ কারখানা কোম্পানির — কাজের জায়গাগুলো কোম্পানির মাস্টার, তাই আদেশ সব শাখার (acrossBranches); এক শাখা বাছা
 *   দর্শকের জন্য মেশিন ফাঁকা দেখালে ভুল তারিখের কথা দেওয়া হতো (শাখার দেয়ালের পাঠ, ২২ ডিসেম্বর)।
 * ⓘ সামনে সর্বোচ্চ HORIZON দিন — তার পরেও শেষ না হলে "এক বছরের মধ্যে নয়" (null), পর্দায় লাল।
 */
final class CapacityPlan
{
    public const HORIZON = 366;

    /** @var array<int, WorkCenter> */
    private array $centers = [];

    /** @var array<string, true> "wc|Y-m-d" বা "0|Y-m-d" (পুরো কারখানা) */
    private array $closed = [];

    /** @var array<int, array<string, array<string, int>>> জায়গা → দিন → ধরন → বন্ধের মিনিট ([[Maintenance::downMinutes()]]) */
    private array $down = [];

    /** @var array<int, array<string, string>> জায়গা → দিন → ভরা মিনিট */
    private array $used = [];

    /** @var array<int, array<string, array<string, string>>> জায়গা → দিন → আদেশের নম্বর → মিনিট */
    private array $detail = [];

    private CarbonImmutable $today;

    /**
     * ⭐ পুরো ছবি — আজ থেকে সব খোলা আদেশ বসানো; ফেরত: প্রতিটা আদেশের শেষের দিন আর জায়গা-দিনের ভরাট।
     *
     * @return array{orders: array<int, array{order: ProductionOrder, start: string, finish: string|null, steps: list<array{center: int, code: string, from: string|null, to: string|null, minutes: string}>}>}
     */
    public function build(?CarbonImmutable $today = null): array
    {
        $this->today = ($today ?? CarbonImmutable::today())->startOfDay();
        $this->centers = WorkCenter::query()->where('kind', '!=', WorkCenter::OUTSIDE)->get()->keyBy('id')->all();
        $this->closed = [];
        $this->used = [];
        $this->detail = [];

        // ⭐ বিকল আর সার্ভিস (রক্ষণাবেক্ষণ) — সেই দিনের মিনিট কাটে
        $this->down = app(Maintenance::class)->downMinutes(array_keys($this->centers), $this->today, $this->today->addDays(self::HORIZON));

        WorkCenterClosure::query()->where('closed_on', '>=', $this->today->toDateString())
            ->where('closed_on', '<=', $this->today->addDays(self::HORIZON)->toDateString())->get(['work_center_id', 'closed_on'])
            ->each(function (WorkCenterClosure $c): void {
                $this->closed[((int) $c->work_center_id).'|'.$c->closed_on->toDateString()] = true;
            });

        // ⓘ আজ লেখা সময় আজকের ঘর আগেই ভরায়
        ProductionOrderTime::query()->where('logged_on', $this->today->toDateString())
            ->whereIn('work_center_id', array_keys($this->centers))->get(['work_center_id', 'minutes'])
            ->each(function ($t): void {
                $this->take((int) $t->work_center_id, $this->today->toDateString(), (string) $t->minutes, '');
            });

        $orders = ProductionOrder::acrossBranches()
            ->whereIn('status', [ProductionOrder::PLANNED, ProductionOrder::RELEASED, ProductionOrder::IN_PROGRESS])
            ->with(['bom.steps', 'times', 'product'])->get()
            ->sortBy(fn (ProductionOrder $o) => sprintf('%d|%s|%010d', $o->status === ProductionOrder::PLANNED ? 1 : 0,
                $o->planned_on?->toDateString() ?? '0000-00-00', (int) $o->id))
            ->values();

        $result = [];
        foreach ($orders as $order) {
            $start = $this->startOf($order->planned_on);
            $spans = [];
            $finish = $this->place($this->remainingSteps($order), $start, (string) $order->document_no, $spans);
            // ⓘ সময়সূচির (Gantt) দণ্ড — প্রতিটা ধাপ কোন জায়গায় কোন দিন থেকে কোন দিন
            $result[(int) $order->id] = ['order' => $order, 'start' => $start->toDateString(), 'finish' => $finish, 'steps' => $spans];
        }

        return ['orders' => $result];
    }

    /**
     * ⭐ নতুন আদেশ কবে শেষ হতে পারে — আজকের সব খোলা আদেশের পরে (তারা আগে কথা পেয়েছে), সামনে-ভরাট।
     *   ⓘ কেবল দেখা — কিছু লেখা হয় না। ফেরত null = এক বছরের মধ্যে নয়, বা BOM-এ নিজেদের কোনো ধাপ নেই (তখন 'no_steps')।
     *
     * @return array{finish: string|null, steps: list<array{center: string, minutes: string, from: string|null, to: string|null}>, no_steps: bool}
     */
    public function estimate(Bom $bom, string $qty, ?string $on = null): array
    {
        $this->build();
        $bom->loadMissing('steps');
        $steps = $this->stepsFromBom($bom, $qty);
        $start = $this->startOf($on !== null && $on !== '' ? CarbonImmutable::parse($on) : null);

        $rows = [];
        $cursor = $start;
        $finish = $start->toDateString();
        foreach ($steps as $step) {
            $span = $this->placeStep($step['center'], $step['minutes'], $cursor, '*');
            $rows[] = ['center' => $this->centers[$step['center']]->code, 'minutes' => $step['minutes'], 'from' => $span[0], 'to' => $span[1]];
            if ($span[1] === null) {
                return ['finish' => null, 'steps' => $rows, 'no_steps' => false];
            }
            $cursor = CarbonImmutable::parse($span[1]);
            $finish = $span[1];
        }

        return ['finish' => $steps === [] ? null : $finish, 'steps' => $rows, 'no_steps' => $steps === []];
    }

    /**
     * ⭐ ক্যালেন্ডারের ঘর — এক জায়গার এক দিনের ধারণক্ষমতা, ভরা মিনিট আর কোন আদেশ কত। আগের দিনে ভরা = লেখা আসল সময়।
     *   [[build()]]-এর পরে ডাকা।
     *
     * @param  list<CarbonImmutable>  $days
     * @return array<int, array{center: WorkCenter, cells: array<string, array{capacity: string, used: string, closed: bool, orders: array<string, string>}>}>
     */
    public function grid(array $days): array
    {
        $past = [];
        $first = $days[0] ?? $this->today;
        if ($first->lessThan($this->today)) {
            ProductionOrderTime::query()
                ->where('logged_on', '>=', $first->toDateString())->where('logged_on', '<', $this->today->toDateString())
                ->whereIn('work_center_id', array_keys($this->centers))->with(['order' => fn ($q) => $q->withoutGlobalScope('user-branch')->select(['id', 'document_no'])])->get()
                ->each(function ($t) use (&$past): void {
                    $key = (int) $t->work_center_id;
                    $day = $t->logged_on->toDateString();
                    $no = (string) ($t->order->document_no ?? '');
                    $past[$key][$day]['used'] = bcadd($past[$key][$day]['used'] ?? '0', (string) $t->minutes, 2);
                    $past[$key][$day]['orders'][$no] = bcadd($past[$key][$day]['orders'][$no] ?? '0', (string) $t->minutes, 2);
                });
        }

        $closures = WorkCenterClosure::query()->whereBetween('closed_on', [$first->toDateString(), end($days) ? end($days)->toDateString() : $first->toDateString()])
            ->get(['work_center_id', 'closed_on'])->mapWithKeys(fn (WorkCenterClosure $c) => [((int) $c->work_center_id).'|'.$c->closed_on->toDateString() => true])->all();

        $down = app(Maintenance::class)->downMinutes(array_keys($this->centers), $first, end($days) ?: $first);

        $rows = [];
        foreach ($this->centers as $id => $center) {
            if (! $center->is_active && ! isset($this->used[$id])) {
                continue;
            }
            $cells = [];
            foreach ($days as $day) {
                $d = $day->toDateString();
                $isClosed = isset($closures['0|'.$d]) || isset($closures[$id.'|'.$d]);
                $downHere = (int) array_sum($down[$id][$d] ?? []);
                $capacity = $isClosed ? '0' : $center->minutesAfterDown($day, $downHere);
                $isPast = $day->lessThan($this->today);
                $cells[$d] = [
                    'capacity' => $capacity,
                    'used' => $isPast ? ($past[$id][$d]['used'] ?? '0') : ($this->used[$id][$d] ?? '0'),
                    'closed' => $isClosed || bccomp($capacity, '0', 2) <= 0,
                    'down' => $downHere,
                    'orders' => $isPast ? ($past[$id][$d]['orders'] ?? []) : array_filter($this->detail[$id][$d] ?? [], fn ($k) => $k !== '', ARRAY_FILTER_USE_KEY),
                ];
            }
            $rows[$id] = ['center' => $center, 'cells' => $cells];
        }

        return $rows;
    }

    /** ⓘ আদেশ শুরু: পরিকল্পিত তারিখ, তবে আজের আগে নয় */
    private function startOf(?CarbonInterface $planned): CarbonImmutable
    {
        $start = $planned === null ? $this->today : CarbonImmutable::parse($planned->toDateString());

        return $start->lessThan($this->today) ? $this->today : $start;
    }

    /**
     * @return list<array{center: int, minutes: string}> ধাপের বাকি মিনিট, ক্রমে — নিজেদের জায়গার ধাপই
     */
    private function remainingSteps(ProductionOrder $order): array
    {
        $frozen = is_array($order->standard) ? ($order->standard['steps'] ?? null) : null;
        $steps = is_array($frozen)
            ? array_map(fn (array $s) => ['center' => (int) $s['work_center_id'], 'minutes' => bcadd((string) $s['minutes'], '0', 2)], $frozen)
            : ($order->bom === null ? [] : $this->stepsFromBom($order->bom, (string) $order->planned_qty));

        // ⓘ লেখা সময় জায়গা ধরে — একই জায়গায় দুই ধাপ থাকলে আগের ধাপ থেকে কাটা
        $logged = [];
        foreach ($order->times as $time) {
            $logged[(int) $time->work_center_id] = bcadd($logged[(int) $time->work_center_id] ?? '0', (string) $time->minutes, 2);
        }

        $out = [];
        foreach ($steps as $step) {
            if (! isset($this->centers[$step['center']])) {
                continue;
            }
            $done = $logged[$step['center']] ?? '0';
            $cut = bccomp($done, $step['minutes'], 2) >= 0 ? $step['minutes'] : $done;
            $logged[$step['center']] = bcsub($done, $cut, 2);
            $left = bcsub($step['minutes'], $cut, 2);
            if (bccomp($left, '0', 2) > 0) {
                $out[] = ['center' => $step['center'], 'minutes' => $left];
            }
        }

        return $out;
    }

    /** @return list<array{center: int, minutes: string}> */
    private function stepsFromBom(Bom $bom, string $qty): array
    {
        $yield = (string) $bom->yield_qty;
        $factor = bccomp($yield, '0', 4) > 0 ? bcdiv($qty, $yield, 8) : '1';
        $out = [];
        foreach ($bom->steps as $step) {
            if (! isset($this->centers[(int) $step->work_center_id])) {
                continue;
            }
            $minutes = bcadd(bcmul((string) $step->minutes, $factor, 4), (string) $step->setup_minutes, 2);
            if (bccomp($minutes, '0', 2) > 0) {
                $out[] = ['center' => (int) $step->work_center_id, 'minutes' => $minutes];
            }
        }

        return $out;
    }

    /**
     * @param  list<array{center: int, minutes: string}>  $steps
     * @param  list<array{center: int, code: string, from: string|null, to: string|null, minutes: string}>  $spans
     * @return string|null শেষের দিন; ধাপ না থাকলে শুরুর দিনই
     */
    private function place(array $steps, CarbonImmutable $start, string $no, array &$spans = []): ?string
    {
        $cursor = $start;
        $finish = $start->toDateString();
        foreach ($steps as $step) {
            [$first, $end] = $this->placeStep($step['center'], $step['minutes'], $cursor, $no);
            $spans[] = ['center' => $step['center'], 'code' => (string) $this->centers[$step['center']]->code, 'from' => $first, 'to' => $end, 'minutes' => $step['minutes']];
            if ($end === null) {
                return null;
            }
            $cursor = CarbonImmutable::parse($end);
            $finish = $end;
        }

        return $finish;
    }

    /**
     * ⓘ এক ধাপ — শুরুর দিন থেকে প্রতিটা দিনের ফাঁকা মিনিটে ভরে; ফেরত [প্রথম দিন, শেষ দিন], না ধরলে শেষ null।
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function placeStep(int $center, string $minutes, CarbonImmutable $from, string $no): array
    {
        $left = $minutes;
        $first = null;
        $day = $from;
        $limit = $this->today->addDays(self::HORIZON);

        while (bccomp($left, '0', 2) > 0) {
            if ($day->greaterThan($limit)) {
                return [$first, null];
            }
            $d = $day->toDateString();
            $free = bcsub($this->capacity($center, $day), $this->used[$center][$d] ?? '0', 2);
            if (bccomp($free, '0', 2) > 0) {
                $take = bccomp($free, $left, 2) >= 0 ? $left : $free;
                $this->take($center, $d, $take, $no);
                $left = bcsub($left, $take, 2);
                $first ??= $d;
                if (bccomp($left, '0', 2) <= 0) {
                    return [$first, $d];
                }
            }
            $day = $day->addDay();
        }

        return [$first ?? $from->toDateString(), $from->toDateString()];
    }

    private function capacity(int $center, CarbonImmutable $day): string
    {
        $d = $day->toDateString();
        if (isset($this->closed['0|'.$d]) || isset($this->closed[$center.'|'.$d])) {
            return '0';
        }

        return $this->centers[$center]->minutesAfterDown($day, (int) array_sum($this->down[$center][$d] ?? []));
    }

    private function take(int $center, string $day, string $minutes, string $no): void
    {
        $this->used[$center][$day] = bcadd($this->used[$center][$day] ?? '0', $minutes, 2);
        $this->detail[$center][$day][$no] = bcadd($this->detail[$center][$day][$no] ?? '0', $minutes, 2);
    }

    /** @return Collection<int, WorkCenter> ক্যালেন্ডারের জায়গাগুলো ([[build()]]-এর পরে) */
    public function centers(): Collection
    {
        return collect($this->centers);
    }
}
