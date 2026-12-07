<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\EntryLine;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TargetLine;
use App\Modules\SalesIntel\Models\TeamMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * আজকের কাজ — নমুনা v4-এর পর্দা ১৩ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * SR হিসেবে: আজকের দিনের রুট (সপ্তাহের দিন ISO 1–7), আজ রোজ যা লিখতে হয় (সেকেন্ডারি আর আদায়) তার কোনটা বাকি,
 *   সংশোধনে ফেরত আসা এন্ট্রি (কারণসহ), আজকের বাকি এন্ট্রির অবস্থা, আর এ মাসের অনুমোদিত সেকেন্ডারি বনাম লক্ষ্য।
 * Area Manager হিসেবে: আমার নিচের SR-রা — কে আজ সেকেন্ডারি দেয়নি, কার কী যাচাইয়ের অপেক্ষায়।
 *
 * ⛔ এ মাসের অঙ্কে কেবল অনুমোদিত সেকেন্ডারি (পরিকল্পনা §১); লক্ষ্য অনুমোদিত সংস্করণ থেকে ([[TargetPlans::approved()]])।
 * ⓘ "বাকি" মানে আজ সেই ধরনের এমন এন্ট্রি নেই যা বাতিল হয়নি — খসড়াও "লেখা শুরু" ধরা হয়, তবে জমা নয় বলে আলাদা দেখায়।
 */
final class TodayBoard
{
    /** রোজ যা লিখতে হয় — নমুনার "আজকের এন্ট্রি বাকি (IMS, আদায়)" */
    public const DAILY = ['secondary', 'collection'];

    public function __construct(private readonly TargetPlans $plans) {}

    /** আমার নিজের SR ঘর — `user_id` ধরে, চালু */
    public function memberOf(int $userId): ?TeamMember
    {
        return TeamMember::query()->where('user_id', $userId)->where('is_active', true)->first();
    }

    /** এই SR-এর আজকের রুট — সপ্তাহের দিন মেলে এমন চালু রুট, কোড ধরে প্রথমটা */
    public function routeFor(TeamMember $sr, Carbon $today): ?SalesRoute
    {
        return SalesRoute::query()->with('distributor')->withCount(['outlets' => fn ($q) => $q->where('is_active', true)])
            ->where('sr_member_id', $sr->id)->where('weekday', $today->isoWeekday())->where('is_active', true)
            ->orderBy('code')->first();
    }

    /**
     * আজকের কাজের তালিকা — রোজের ধরনগুলো (লেখা হয়নি / খসড়া / জমা / অনুমোদিত), তারপর আজকের অন্য এন্ট্রি।
     *
     * @return list<array{kind: string, entry: Entry|null}>
     */
    public function tasks(TeamMember $sr, ?SalesRoute $route, Carbon $today): array
    {
        $todays = Entry::query()->where('sr_member_id', $sr->id)->whereDate('entry_date', $today->toDateString())
            ->where('status', '!=', 'rejected')->orderBy('id')->get();

        $out = [];
        foreach (self::DAILY as $kind) {
            $mine = $todays->where('kind', $kind)->when($route, fn ($c) => $c->where('distributor_id', $route->distributor_id));
            // ⓘ একই ধরনের কয়েকটা থাকলে সবচেয়ে পিছিয়ে থাকাটাই দেখায় (খসড়া > ফেরত > অপেক্ষায় > অনুমোদিত)
            $out[] = ['kind' => $kind, 'entry' => $mine->sortBy(fn (Entry $e) => array_search($e->status, ['draft', 'returned', 'submitted', 'approved'], true))->first()];
            $todays = $todays->reject(fn (Entry $e) => $mine->contains('id', $e->id));
        }
        foreach ($todays as $e) {
            $out[] = ['kind' => $e->kind, 'entry' => $e];
        }

        return $out;
    }

    /** সংশোধনে ফেরত আসা আমার এন্ট্রি — যেকোনো দিনের, পুরোনোটা আগে */
    public function returned(TeamMember $sr, int $userId): Builder
    {
        return Entry::query()->with('distributor')->where('status', 'returned')
            ->where(fn ($q) => $q->where('sr_member_id', $sr->id)->orWhere('created_by', $userId))
            ->orderBy('entry_date')->orderBy('id');
    }

    /** আজকের রুটের দোকান, ক্রম ধরে (পাতায় ভাগ হয় controller-এ) */
    public function outlets(SalesRoute $route): Builder
    {
        return Outlet::query()->where('route_id', $route->id)->where('is_active', true)
            ->orderByRaw('route_sequence is null')->orderBy('route_sequence')->orderBy('name');
    }

    /**
     * আজ দোকানপ্রতি সেকেন্ডারি বিক্রি — এই SR-এর বাতিল নয় এমন এন্ট্রি থেকে।
     * ⓘ পণ্য ধরে লেখা হলে সারির টাকা; মোট টাকায় লেখা এন্ট্রি দোকান বসানো থাকলে তার মোট।
     *
     * @param  list<int>  $outletIds
     * @return array<int, string>
     */
    public function salesToday(TeamMember $sr, array $outletIds, Carbon $today): array
    {
        if ($outletIds === []) {
            return [];
        }
        $entries = Entry::query()->where('kind', 'secondary')->where('sr_member_id', $sr->id)
            ->whereDate('entry_date', $today->toDateString())->where('status', '!=', 'rejected');

        $out = [];
        $lines = EntryLine::query()->whereIn('entry_id', (clone $entries)->select('id'))->whereIn('outlet_id', $outletIds)
            ->get(['outlet_id', 'amount']);
        foreach ($lines as $l) {
            $out[$l->outlet_id] = Money::round(bcadd($out[$l->outlet_id] ?? '0', (string) $l->amount, Money::SCALE), Money::SCALE);
        }
        foreach ((clone $entries)->where('mode', 'value')->whereIn('outlet_id', $outletIds)->get(['outlet_id', 'net_amount']) as $e) {
            $out[$e->outlet_id] = Money::round(bcadd($out[$e->outlet_id] ?? '0', (string) $e->net_amount, Money::SCALE), Money::SCALE);
        }

        return $out;
    }

    /** আজ কয়টা দোকানে গেলেন — আজকের সেকেন্ডারিতে SR যা লিখলেন (ঐচ্ছিক ঘর); না লিখলে null */
    public function visited(TeamMember $sr, Carbon $today): ?int
    {
        $n = Entry::query()->where('kind', 'secondary')->where('sr_member_id', $sr->id)
            ->whereDate('entry_date', $today->toDateString())->where('status', '!=', 'rejected')->whereNotNull('outlet_count')->sum('outlet_count');

        return $n > 0 ? (int) $n : null;
    }

    /**
     * এ মাসের অনুমোদিত সেকেন্ডারি আর লক্ষ্য — ['so_far', 'target' (null = লক্ষ্য নেই), 'percent' (null = লক্ষ্য নেই বা শূন্য)]।
     *
     * @return array{so_far: string, target: string|null, percent: string|null}
     */
    public function month(TeamMember $sr, Carbon $today): array
    {
        $soFar = Money::round((string) Entry::query()->where('kind', 'secondary')->where('status', 'approved')->where('sr_member_id', $sr->id)
            ->whereBetween('entry_date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()])->sum('net_amount'), Money::SCALE);

        $plan = $this->plans->approved($today->year);
        $target = $plan === null ? null : TargetLine::query()->where('plan_id', $plan->id)->where('month', $today->month)
            ->where('kind', 'secondary')->where('sr_member_id', $sr->id)->get(['amount']);
        $target = $target === null || $target->isEmpty() ? null : Money::sumOf($target, fn (TargetLine $l) => (string) $l->amount);

        return ['so_far' => $soFar, 'target' => $target, 'percent' => $target === null ? null : TargetPace::achievement($soFar, $target)];
    }

    /**
     * আমার নিচের SR-রা — রিপোর্ট করার শিকল বেয়ে নিচে যত SR; আমি দলে না থাকলে (মালিক, অফিস) সব চালু SR।
     *
     * @return list<int>
     */
    public function srsUnder(?TeamMember $me): array
    {
        $all = TeamMember::query()->where('is_active', true)->get(['id', 'position', 'reports_to_id']);
        if ($me === null) {
            return $all->where('position', 'sr')->pluck('id')->values()->all();
        }

        $kids = $all->groupBy('reports_to_id');
        $seen = [];
        $stack = [$me->id];
        while ($stack !== []) {
            foreach ($kids->get(array_pop($stack), collect()) as $m) {
                if (! isset($seen[$m->id])) {
                    $seen[$m->id] = $m;
                    $stack[] = $m->id;
                }
            }
        }

        return collect($seen)->where('position', 'sr')->keys()->values()->all();
    }

    /**
     * AM-এর আজকের ছবি, SR ধরে — আজ সেকেন্ডারি জমা দিয়েছেন কি (খসড়া জমা নয়), আদায় লিখেছেন কি, কয়টা অপেক্ষায় আর তার টাকা।
     *
     * @param  list<int>  $srIds
     * @return array<int, array{secondary: bool, collection: bool, waiting: int, waiting_amount: string}>
     */
    public function teamToday(array $srIds, Carbon $today): array
    {
        $out = [];
        foreach ($srIds as $id) {
            $out[$id] = ['secondary' => false, 'collection' => false, 'waiting' => 0, 'waiting_amount' => '0.0000'];
        }
        if ($srIds === []) {
            return [];
        }

        $sent = Entry::query()->whereIn('sr_member_id', $srIds)->whereDate('entry_date', $today->toDateString())
            ->whereIn('kind', self::DAILY)->whereNotIn('status', ['draft', 'rejected'])->get(['sr_member_id', 'kind']);
        foreach ($sent as $e) {
            $out[$e->sr_member_id][$e->kind] = true;
        }

        $waiting = Entry::query()->whereIn('sr_member_id', $srIds)->where('status', 'submitted')->get(['sr_member_id', 'net_amount']);
        foreach ($waiting as $e) {
            $out[$e->sr_member_id]['waiting']++;
            $out[$e->sr_member_id]['waiting_amount'] = Money::round(bcadd($out[$e->sr_member_id]['waiting_amount'], (string) $e->net_amount, Money::SCALE), Money::SCALE);
        }

        return $out;
    }

    /**
     * দলের মোট — SR কয়জন, আজ সেকেন্ডারি দেয়নি কয়জন, অপেক্ষায় কয়টা আর কত টাকা।
     *
     * @param  array<int, array{secondary: bool, collection: bool, waiting: int, waiting_amount: string}>  $team
     * @return array{srs: int, missing: int, waiting: int, waiting_amount: string}
     */
    public static function teamTotals(array $team): array
    {
        $rows = new Collection($team);

        return [
            'srs' => $rows->count(),
            'missing' => $rows->where('secondary', false)->count(),
            'waiting' => (int) $rows->sum('waiting'),
            'waiting_amount' => Money::sumOf($rows->all(), fn (array $r) => $r['waiting_amount']),
        ];
    }
}
