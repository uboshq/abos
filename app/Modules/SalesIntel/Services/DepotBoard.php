<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\TargetLine;
use App\Modules\SalesIntel\Models\TeamMember;
use Illuminate\Support\Carbon;

/**
 * ⭐ ডিপো ও SR-এর মাসের চিত্র — নমুনা v6-এর পর্দা ২৮ ("আমার ৫ ডিপো"; ১০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ সংখ্যাগুলো:
 * - ডিপো ধরে সেকেন্ডারি (অনুমোদিত, নিট), সাথে কোন পথে এসেছে (SR-এর ফোন, ডিপোর সফটওয়্যার, অফিস, ABOS) আর মোটের ভাগ %।
 * - শীর্ষ SR: সেকেন্ডারি, কয়টা দোকান, মাসের লক্ষ্য (অনুমোদিত লক্ষ্যের পরিকল্পনা থেকে) আর লক্ষ্যের %।
 * - অপেক্ষার সারি — কোড না মেলায় যে এন্ট্রি আটকে আছে (রিপোর্টে গোনা হয়নি)।
 *
 * ⛔ টাকা সবসময় bcmath লেখা (Money::SCALE) — কখনো float নয়। ভাগ % = অংশ × ১০০ ÷ মোট; মোট শূন্য হলে % নেই (null), শূন্য নয়।
 * ⛔ ডিপোর অঙ্কগুলোর যোগফল = মোট সেকেন্ডারি (একই প্রশ্ন, একই ছাঁকনি) — property test পাহারা দেয়।
 */
final class DepotBoard
{
    public function __construct(private readonly TargetPlans $plans) {}

    /** ভাগ % = অংশ × ১০০ ÷ মোট (Money::SCALE); মোট শূন্য = null */
    public static function share(string $part, string $whole): ?string
    {
        if (bccomp($whole, '0', Money::SCALE) === 0) {
            return null;
        }

        return bcdiv(bcmul($part, '100', Money::SCALE), $whole, Money::SCALE);
    }

    /**
     * টাকার লেখাগুলোর যোগ — bcmath, Money::SCALE
     *
     * @param  iterable<mixed>  $amounts
     */
    public static function sum(iterable $amounts): string
    {
        $total = '0';
        foreach ($amounts as $a) {
            $total = bcadd($total, (string) $a, Money::SCALE);
        }

        return $total;
    }

    /**
     * ডিপো ধরে — বড় থেকে ছোট।
     *
     * @return array{rows: list<array{id: int, name: string, sources: list<string>, total: string, share: ?string}>, total: string}
     */
    public function depots(Carbon $from, Carbon $to): array
    {
        $raw = Entry::query()->where('si_entries.status', 'approved')->where('si_entries.kind', 'secondary')
            ->whereBetween('si_entries.entry_date', [$from->toDateString(), $to->toDateString()])
            ->join('si_distributors', 'si_distributors.id', '=', 'si_entries.distributor_id')
            ->selectRaw('si_entries.distributor_id as id, si_distributors.name as name, si_entries.source as source, COALESCE(SUM(si_entries.net_amount), 0) as total')
            ->groupBy('si_entries.distributor_id', 'si_distributors.name', 'si_entries.source')
            ->toBase()->get();

        $by = [];
        foreach ($raw as $r) {
            $id = (int) $r->id;
            $by[$id] ??= ['id' => $id, 'name' => (string) $r->name, 'sources' => [], 'total' => '0', 'share' => null];
            $by[$id]['total'] = bcadd($by[$id]['total'], (string) $r->total, Money::SCALE);
            if (bccomp((string) $r->total, '0', Money::SCALE) !== 0 && ! in_array((string) $r->source, $by[$id]['sources'], true)) {
                $by[$id]['sources'][] = (string) $r->source;
            }
        }
        $total = self::sum(array_column($by, 'total'));
        foreach ($by as &$row) {
            sort($row['sources']);
            $row['share'] = self::share($row['total'], $total);
        }
        unset($row);
        $rows = array_values($by);
        usort($rows, fn (array $a, array $b) => bccomp($b['total'], $a['total'], Money::SCALE) ?: strcmp($a['name'], $b['name']));

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * শীর্ষ SR — সেকেন্ডারি বড় থেকে ছোট; লক্ষ্য কেবল এক মাসের পুরো সময় হলে (মাসের লক্ষ্যের সাথে মাসের অর্জন)।
     *
     * @return list<array{id: int, code: string, name: string, outlets: int, total: string, target: ?string, achieved: ?string}>
     */
    public function topSrs(Carbon $from, Carbon $to, int $limit = 10): array
    {
        $rows = Entry::query()->where('si_entries.status', 'approved')->where('si_entries.kind', 'secondary')
            ->whereBetween('si_entries.entry_date', [$from->toDateString(), $to->toDateString()])
            ->whereNotNull('si_entries.sr_member_id')
            ->selectRaw('si_entries.sr_member_id as id, COALESCE(SUM(si_entries.net_amount), 0) as total, COUNT(DISTINCT si_entries.outlet_id) as outlets')
            ->groupBy('si_entries.sr_member_id')
            ->orderByDesc('total')->orderBy('si_entries.sr_member_id')->limit($limit)->toBase()->get();

        $members = TeamMember::query()->whereKey($rows->pluck('id')->all())->get(['id', 'code', 'name'])->keyBy('id');
        $targets = $this->srTargets($from, $rows->pluck('id')->map(fn ($id) => (int) $id)->all());

        return $rows->map(function ($r) use ($members, $targets): array {
            $id = (int) $r->id;
            $target = $targets[$id] ?? null;

            return [
                'id' => $id,
                'code' => (string) ($members[$id]->code ?? ''),
                'name' => (string) ($members[$id]->name ?? '#'.$id),
                'outlets' => (int) $r->outlets,
                'total' => bcadd((string) $r->total, '0', Money::SCALE),
                'target' => $target,
                'achieved' => $target === null ? null : TargetPace::achievement((string) $r->total, $target),
            ];
        })->values()->all();
    }

    /** মাসের SR-লক্ষ্যের মোট (অনুমোদিত পরিকল্পনা) — না থাকলে null */
    public function monthTarget(Carbon $month): ?string
    {
        $plan = $this->plans->approved((int) $month->year);
        if ($plan === null) {
            return null;
        }
        $lines = TargetLine::query()->where('plan_id', $plan->id)->where('month', (int) $month->month)->where('kind', 'secondary')->pluck('amount');

        return $lines->isEmpty() ? null : self::sum($lines);
    }

    /** কোড না মেলায় আটকে থাকা এন্ট্রি */
    public function waiting(): int
    {
        return WaitingEntry::query()->where('status', 'waiting')->count();
    }

    /**
     * @param  list<int>  $srIds
     * @return array<int, string>
     */
    private function srTargets(Carbon $month, array $srIds): array
    {
        $plan = $srIds === [] ? null : $this->plans->approved((int) $month->year);
        if ($plan === null) {
            return [];
        }

        return TargetLine::query()->where('plan_id', $plan->id)->where('month', (int) $month->month)->where('kind', 'secondary')
            ->whereIn('sr_member_id', $srIds)->get(['sr_member_id', 'amount'])
            ->groupBy('sr_member_id')->map(fn ($lines) => self::sum($lines->pluck('amount')))->mapWithKeys(fn ($v, $k) => [(int) $k => $v])->all();
    }
}
