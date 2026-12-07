<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\GeoUnit;
use App\Modules\SalesIntel\Models\TargetLine;
use App\Modules\SalesIntel\Models\TeamMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * পূর্বাভাস — নমুনা v4-এর পর্দা ১৭ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)।
 *
 * অনুমান নয়, দুটো সোজা হিসাব, লক্ষ্যের পাশে:
 *   (১) দিনের গতিতে মাস শেষে = এ মাসের অনুমোদিত ÷ পেরোনো দিন × মাসের দিন    ([[TargetPace::monthEnd()]])
 *   (২) গত ৩ মাসের গড়       = আগের তিন পুরো মাসের অনুমোদিত যোগ ÷ ৩
 *   গতিতে লক্ষ্যের %         = (১) ÷ লক্ষ্য                                   ([[TargetPace::achievement()]])
 *
 * ⓘ তিন ধরন: সেকেন্ডারি (লক্ষ্য SR ধরে), প্রাইমারি (লক্ষ্য ডিস্ট্রিবিউটর ধরে, "লিফটিং"), আদায় (কেবল ব্যাংকে মেলা; লক্ষ্য নেই)।
 * ⓘ দল বাঁধা এলাকার গাছের এক তলায় (বিভাগ/অঞ্চল/এলাকা/টেরিটরি): ডিস্ট্রিবিউটরের টেরিটরি থেকে উপরে উঠে, SR-এর লক্ষ্য তাঁর নিজের ঘর থেকে।
 *   গাছের ঘর না মিললে "এলাকা ছাড়া" সারি — অঙ্ক হারায় না, তাই সারির যোগ আর উপরের মোট সবসময় এক।
 * ⓘ সব bcmath-এ; দেখানোর সময় গোল।
 */
final class ForecastBoard
{
    public const KINDS = ['secondary', 'primary', 'collection'];

    public const LEVELS = ['division', 'region', 'area', 'territory'];

    /** ⓘ এলাকা ছাড়া সারির চাবি */
    public const NOWHERE = 0;

    public function __construct(private readonly TargetPlans $plans) {}

    /**
     * @return array{rows: list<array{geo_id: int, name: string, so_far: string, pace: string, average: string, target: string|null, percent: string|null}>,
     *               total: array{so_far: string, pace: string, average: string, target: string|null, percent: string|null, short: string|null},
     *               days_passed: int, days_in_month: int}
     */
    public function build(string $kind, string $level, ?int $under = null, ?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $daysPassed = $today->day;
        $daysInMonth = $today->daysInMonth;

        $units = GeoUnit::query()->withTrashed()->get(['id', 'parent_id', 'level', 'code', 'name_bn', 'name_en'])->keyBy('id');
        $atLevel = fn (?int $geo) => $this->ancestor($units, $geo, $level);
        $inside = $under === null ? null : $this->inside($units, $under);

        $territoryOf = Distributor::query()->withTrashed()->pluck('territory_id', 'id');
        $soFar = $this->byDistributor($kind, $monthStart, $today);
        $before = $this->byDistributor($kind, $monthStart->copy()->subMonthsNoOverflow(3), $monthStart->copy()->subDay());

        $groups = [];
        $add = function (int $geo, string $key, string $amount) use (&$groups) {
            $groups[$geo][$key] = bcadd($groups[$geo][$key] ?? '0', $amount, Money::SCALE);
        };
        $keep = fn (?int $territory) => $inside === null || ($territory !== null && in_array($territory, $inside, true));

        foreach ([['so_far', $soFar], ['before', $before]] as [$key, $sums]) {
            foreach ($sums as $distributor => $amount) {
                $territory = $territoryOf[$distributor] ?? null;
                if ($keep($territory)) {
                    $add($atLevel($territory) ?? self::NOWHERE, $key, (string) $amount);
                }
            }
        }

        $hasTarget = $kind !== 'collection';
        if ($hasTarget) {
            foreach ($this->targets($kind, $today) as [$geo, $amount]) {
                if ($keep($geo === null ? null : $this->territoryOrSelf($units, $geo))) {
                    $add($atLevel($geo) ?? self::NOWHERE, 'target', $amount);
                }
            }
        }

        $rows = [];
        $total = ['so_far' => '0', 'pace' => '0', 'average' => '0', 'target' => $hasTarget ? '0' : null];
        foreach ($groups as $geo => $g) {
            $done = $g['so_far'] ?? '0';
            $row = [
                'geo_id' => (int) $geo,
                'name' => $geo === self::NOWHERE ? (string) __('sales_intel::forecast.nowhere') : (string) ($units[$geo]->name_bn ?: $units[$geo]->name_en ?: $units[$geo]->code),
                'so_far' => $done,
                'pace' => TargetPace::monthEnd($done, $daysPassed, $daysInMonth),
                'average' => bcdiv($g['before'] ?? '0', '3', Money::SCALE),
                'target' => $hasTarget ? ($g['target'] ?? '0') : null,
            ];
            $row['percent'] = $row['target'] === null ? null : TargetPace::achievement($row['pace'], $row['target']);
            $rows[] = $row;

            foreach (['so_far', 'pace', 'average'] as $k) {
                $total[$k] = bcadd($total[$k], $row[$k], Money::SCALE);
            }
            if ($hasTarget) {
                $total['target'] = bcadd((string) $total['target'], (string) $row['target'], Money::SCALE);
            }
        }

        // ⓘ মোটের গতি সারিগুলোর গতির যোগ নয়, মোট এ পর্যন্ত থেকে আবার — দুটো একই হয় (গুণ-ভাগ রৈখিক), তবু গোলের এক ধাপ কম
        $total['pace'] = TargetPace::monthEnd($total['so_far'], $daysPassed, $daysInMonth);
        $total['percent'] = $total['target'] === null ? null : TargetPace::achievement($total['pace'], $total['target']);
        $total['short'] = $total['target'] === null ? null : bcsub($total['target'], $total['pace'], Money::SCALE);

        usort($rows, fn ($a, $b) => [$a['geo_id'] === self::NOWHERE, $a['name']] <=> [$b['geo_id'] === self::NOWHERE, $b['name']]);

        return ['rows' => $rows, 'total' => $total, 'days_passed' => $daysPassed, 'days_in_month' => $daysInMonth];
    }

    /** @return array<int, string> ডিস্ট্রিবিউটর → অনুমোদিত টাকা */
    private function byDistributor(string $kind, Carbon $from, Carbon $to): array
    {
        return DB::table('si_entries')
            ->where('company_id', \App\Core\Support\CompanyContext::id())->whereNull('deleted_at')
            ->where('status', 'approved')->where('kind', $kind)
            ->when($kind === 'collection', fn ($q) => $q->where('match_status', 'matched'))
            ->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('distributor_id')
            ->selectRaw('distributor_id, SUM(net_amount) as amount')
            ->pluck('amount', 'distributor_id')->map(fn ($v) => (string) $v)->all();
    }

    /**
     * এ মাসের লক্ষ্য, অনুমোদিত সংস্করণ থেকে — সারিপ্রতি [এলাকার ঘর, টাকা]।
     *
     * @return list<array{0: int|null, 1: string}>
     */
    private function targets(string $kind, Carbon $today): array
    {
        $plan = $this->plans->approved($today->year);
        if ($plan === null) {
            return [];
        }

        $lines = TargetLine::query()->where('plan_id', $plan->id)->where('month', $today->month)
            ->where('kind', $kind === 'primary' ? 'lifting' : 'secondary')->get(['distributor_id', 'sr_member_id', 'amount']);
        $territories = Distributor::query()->withTrashed()->pluck('territory_id', 'id');
        $srGeo = TeamMember::query()->withTrashed()->pluck('geo_unit_id', 'id');

        return $lines->map(fn (TargetLine $l) => [
            $kind === 'primary' ? ($territories[$l->distributor_id] ?? null) : ($srGeo[$l->sr_member_id] ?? null),
            (string) $l->amount,
        ])->all();
    }

    /** গাছ বেয়ে উপরে — ঘরটা নিজে বা তার পূর্বপুরুষ যেটা এই তলার; না থাকলে null (এলাকা ছাড়া) */
    private function ancestor(\Illuminate\Support\Collection $units, ?int $geo, string $level): ?int
    {
        for ($id = $geo, $guard = 0; $id !== null && $guard < 10; $guard++) {
            $u = $units[$id] ?? null;
            if ($u === null) {
                return null;
            }
            if ($u->level === $level) {
                return (int) $u->id;
            }
            $id = $u->parent_id === null ? null : (int) $u->parent_id;
        }

        return null;
    }

    /** একটা ঘরের নিচের সব ঘর (নিজেসহ) — "বিভাগ: ঢাকা"-র ছাঁকনি */
    private function inside(\Illuminate\Support\Collection $units, int $root): array
    {
        $children = [];
        foreach ($units as $u) {
            $children[(int) $u->parent_id][] = (int) $u->id;
        }
        $out = [];
        $stack = [$root];
        while ($stack !== []) {
            $id = array_pop($stack);
            $out[] = $id;
            array_push($stack, ...($children[$id] ?? []));
        }

        return $out;
    }

    /** SR-এর ঘর ছাঁকনির জন্য — ঘরটা নিজেই (টেরিটরি বা উপরের তলা); গাছে না থাকলে null */
    private function territoryOrSelf(\Illuminate\Support\Collection $units, int $geo): ?int
    {
        return isset($units[$geo]) ? $geo : null;
    }
}
