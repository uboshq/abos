<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\DealLines;
use App\Core\Contracts\PipelineFacts;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Crm\Models\StageMove;
use App\Modules\MasterData\Models\OpportunityStage;
use Carbon\CarbonImmutable;

/**
 * ⭐ CRM চতুর্থ ফাঁক ২১ — পাইপলাইন পরিদর্শন (SF Pipeline Inspection, HubSpot deal-stage duration, Dynamics pipeline phase)।
 *
 * - সময়ের মধ্যে কোন সুযোগে কী বদলাল: মূল্য (আগে → পরে), শেষ-তারিখ (পিছোল না এগোল), ধাপের পথ।
 * - ধাপের গতি: কতগুলো ঢুকল, কতগুলো বেরোল, বেরোনোর আগে গড় দিন, জয়/হার, পরের ধাপে যাওয়ার হার।
 * - ঝুঁকি: শেষ-তারিখ পেরিয়ে যাওয়া খোলা সুযোগ, আর ৯০ দিনে দু'বার বা বেশি পিছোনো শেষ-তারিখ।
 *
 * ⓘ সুযোগের তথ্য বিক্রয় থেকে, Core contract দিয়ে ([[PipelineFacts]], [[DealLines]]); ধাপ-বদল CRM-এর নিজের ([[StageMove]])।
 * ⛔ কেবল যে সুযোগ মানুষটি দেখেন। টাকা bcmath-এ, float নয়।
 */
final class PipelineInspection
{
    public const RISK_DAYS = 90;

    public function __construct(
        private readonly PipelineFacts $facts,
        private readonly DealLines $deals,
    ) {}

    /**
     * @return array{deals: list<array<string, mixed>>, velocity: list<array<string, mixed>>, age: array{rows: list<array<string, mixed>>, count: int, value: string}, overdue: list<array<string, mixed>>, pushed: list<array<string, mixed>>, totals: array<string, int|string>}
     */
    public function inspect(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $ownerId = null): array
    {
        $open = $this->facts->openDeals($user, $ownerId);
        $changes = $this->facts->changes($user, $from->toDateString(), $to->toDateString(), $ownerId);
        $moves = $this->moves($user, $from, $to, $ownerId, $open, $changes);
        $stages = $this->stages();

        $deals = [];
        foreach (array_reverse($changes) as $c) {
            $d = &$deals[$c['id']];
            $d ??= ['id' => $c['id'], 'document_no' => $c['document_no'], 'title' => $c['title'], 'value' => null, 'close' => null, 'path' => [], 'last' => $c['at']];
            /* ⓘ পুরনো থেকে নতুনে — প্রথম "আগে" আর শেষ "পরে" রাখা */
            $d[$c['field'] === 'value' ? 'value' : 'close'] = [($d[$c['field'] === 'value' ? 'value' : 'close'][0] ?? $c['old']), $c['new']];
            $d['last'] = max($d['last'], $c['at']);
            unset($d);
        }
        foreach ($moves['rows'] as $m) {
            $d = &$deals[$m['id']];
            $d ??= ['id' => $m['id'], 'document_no' => $m['document_no'], 'title' => $m['title'], 'value' => null, 'close' => null, 'path' => [], 'last' => $m['at']];
            $d['path'][] = [$stages[$m['from']]['name'] ?? null, $stages[$m['to']]['name'] ?? null, $m['won'], $m['lost']];
            $d['last'] = max($d['last'], $m['at']);
            unset($d);
        }

        $net = '0';
        $pushed = 0;
        $down = 0;
        foreach (array_keys($deals) as $k) {
            $d = &$deals[$k];
            $d['value_change'] = null;
            if ($d['value'] !== null) {
                $d['value_change'] = bcsub(Money::of($d['value'][1] ?? '0'), Money::of($d['value'][0] ?? '0'), 2);
                $net = bcadd($net, $d['value_change'], 2);
                $down += bccomp($d['value_change'], '0', 2) < 0 ? 1 : 0;
            }
            $d['close_way'] = null;
            if ($d['close'] !== null && $d['close'][0] !== null && $d['close'][1] !== null && $d['close'][0] !== $d['close'][1]) {
                $d['close_way'] = $d['close'][1] > $d['close'][0] ? 'pushed' : 'pulled';
                $pushed += $d['close_way'] === 'pushed' ? 1 : 0;
            }
            unset($d);
        }
        $deals = array_values($deals);
        usort($deals, fn ($a, $b) => strcmp((string) $b['last'], (string) $a['last']));

        $today = CarbonImmutable::today()->toDateString();
        $overdue = array_values(array_filter($open, fn ($o) => $o['close_on'] !== null && $o['close_on'] < $today));

        return [
            'deals' => $deals,
            'velocity' => $this->velocity($stages, $moves['rows']),
            'age' => $this->stageAge($stages, $open, CarbonImmutable::now()),
            'overdue' => $overdue,
            'pushed' => $this->pushedOften($user, $ownerId),
            'totals' => [
                'open' => count($open),
                'open_value' => Money::sumOf($open, fn ($o) => $o['value']),
                'changed' => count($deals),
                'net' => $net,
                'pushed' => $pushed,
                'down' => $down,
                'moves' => count($moves['rows']),
                'overdue' => count($overdue),
            ],
        ];
    }

    /**
     * সময়ের ধাপ-বদল — কেবল দেখা সুযোগের; মালিক বাছা থাকলে কেবল তাঁর খোলা বা বদলানো সুযোগের
     *
     * @param  list<array<string, mixed>>  $open
     * @param  list<array<string, mixed>>  $changes
     * @return array{rows: list<array{id: int, document_no: string, title: string, from: ?int, to: ?int, days: ?int, at: string, won: bool, lost: bool}>}
     */
    private function moves(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $ownerId, array $open, array $changes): array
    {
        $rows = StageMove::query()->where('company_id', CompanyContext::id())
            ->whereBetween('moved_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($ownerId !== null, fn ($q) => $q->whereIn('opportunity_id', array_unique([...array_column($open, 'id'), ...array_column($changes, 'id')])))
            ->orderBy('moved_at')->limit(PipelineFacts::MOST)
            ->get(['opportunity_id', 'from_stage_id', 'to_stage_id', 'days_in_from', 'moved_at']);
        $seen = $rows->isEmpty() ? [] : $this->deals->deals($user, $rows->pluck('opportunity_id')->map(fn ($v) => (int) $v)->unique()->values()->all());
        $stages = $this->stages();

        return ['rows' => $rows->filter(fn (StageMove $m) => isset($seen[(int) $m->opportunity_id]))->map(fn (StageMove $m) => [
            'id' => (int) $m->opportunity_id,
            'document_no' => $seen[(int) $m->opportunity_id]['document_no'],
            'title' => $seen[(int) $m->opportunity_id]['title'],
            'from' => $m->from_stage_id !== null ? (int) $m->from_stage_id : null,
            'to' => $m->to_stage_id !== null ? (int) $m->to_stage_id : null,
            'days' => $m->days_in_from,
            'at' => (string) $m->moved_at,
            'won' => (bool) ($stages[(int) $m->to_stage_id]['won'] ?? false),
            'lost' => (bool) ($stages[(int) $m->to_stage_id]['lost'] ?? false),
        ])->values()->all()];
    }

    /**
     * প্রতিটা ধাপ: ঢুকল, বেরোল, গড় দিন, পরের ধাপে (জেতা সহ) বনাম হারা
     *
     * @param  array<int, array{name: string, order: int, won: bool, lost: bool}>  $stages
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    /** বয়সের ঘর — দিনের ঊর্ধ্বসীমা => নাম (শেষটা খোলা) */
    public const AGE_BANDS = ['d7' => 7, 'd30' => 30, 'd60' => 60, 'older' => null];

    /**
     * ⭐ CRM সপ্তম তালিকা ৬ — ধাপের বয়স: এখন প্রতিটা খোলা ধাপে কতগুলো সুযোগ বসে আছে, কত মূল্যের, গড়ে আর সবচেয়ে
     * বেশি কত দিন, আর বয়সের ঘরে (০–৭, ৮–৩০, ৩১–৬০, ৬০-এর বেশি)।
     *
     * ⓘ "ধাপে ঢোকা" মানে শেষ ধাপ-বদল ([[StageMove]]); বদল না থাকলে সুযোগ তৈরির দিন — আটকে থাকা ডিলের একই নিয়ম
     * ([[DealAlerts::stuck()]])। সুযোগগুলো খোলা-সুযোগের একই তালিকা থেকে (দেয়াল আর মালিক-ছাঁকনি সমেত)।
     *
     * @param  array<int, array{name: string, order: int, won: bool, lost: bool}>  $stages
     * @param  list<array<string, mixed>>  $open
     * @return array{rows: list<array{stage: string, count: int, value: string, avg_days: ?int, oldest: ?int, bands: array<string, int>}>, count: int, value: string}
     */
    private function stageAge(array $stages, array $open, CarbonImmutable $now): array
    {
        $ids = array_column($open, 'id');
        $entered = $ids === [] ? collect() : StageMove::query()->where('company_id', CompanyContext::id())->whereIn('opportunity_id', $ids)
            ->groupBy('opportunity_id')->selectRaw('opportunity_id, MAX(moved_at) as at')->pluck('at', 'opportunity_id');
        $made = $ids === [] ? collect() : \App\Modules\Sales\Models\Opportunity::query()->whereIn('id', $ids)->pluck('created_at', 'id');

        $rows = [];
        foreach ($stages as $id => $s) {
            if ($s['won'] || $s['lost']) {
                continue;
            }
            $rows[$id] = ['stage' => $s['name'], 'count' => 0, 'value' => '0', 'days' => [], 'bands' => array_fill_keys(array_keys(self::AGE_BANDS), 0)];
        }

        foreach ($open as $deal) {
            if (! isset($rows[$deal['stage_id']])) {
                continue;
            }
            $since = $entered[$deal['id']] ?? $made[$deal['id']] ?? null;
            $days = $since === null ? 0 : max(0, (int) CarbonImmutable::parse($since)->startOfDay()->diffInDays($now->startOfDay()));
            $row = &$rows[$deal['stage_id']];
            $row['count']++;
            $row['value'] = bcadd($row['value'], (string) $deal['value'], 4);
            $row['days'][] = $days;
            foreach (self::AGE_BANDS as $band => $upTo) {
                if ($upTo === null || $days <= $upTo) {
                    $row['bands'][$band]++;
                    break;
                }
            }
            unset($row);
        }

        $out = [];
        foreach ($rows as $row) {
            $n = count($row['days']);
            $out[] = [
                'stage' => $row['stage'], 'count' => $row['count'], 'value' => $row['value'],
                'avg_days' => $n === 0 ? null : intdiv(array_sum($row['days']) + intdiv($n, 2), $n),
                'oldest' => $n === 0 ? null : max($row['days']),
                'bands' => $row['bands'],
            ];
        }

        return [
            'rows' => $out,
            'count' => array_sum(array_column($out, 'count')),
            'value' => array_reduce($out, fn (string $t, array $r) => bcadd($t, $r['value'], 4), '0'),
        ];
    }

    private function velocity(array $stages, array $rows): array
    {
        $out = [];
        foreach ($stages as $id => $s) {
            if ($s['won'] || $s['lost']) {
                continue;
            }
            $leaving = array_values(array_filter($rows, fn ($r) => $r['from'] === $id));
            $days = array_values(array_filter(array_column($leaving, 'days'), fn ($v) => $v !== null));
            $lost = count(array_filter($leaving, fn ($r) => $r['lost']));
            $forward = count(array_filter($leaving, fn ($r) => ! $r['lost'] && ($r['won'] || ($stages[$r['to']]['order'] ?? -1) > $s['order'])));
            $out[] = [
                'stage' => $s['name'],
                'entered' => count(array_filter($rows, fn ($r) => $r['to'] === $id)),
                'left' => count($leaving),
                'avg_days' => $days === [] ? null : intdiv(array_sum($days) + intdiv(count($days), 2), count($days)),
                'forward' => $forward,
                'lost' => $lost,
                'rate' => count($leaving) === 0 ? null : intdiv(100 * $forward + intdiv(count($leaving), 2), count($leaving)),
            ];
        }

        return $out;
    }

    /**
     * RISK_DAYS-এ দু'বার বা বেশি শেষ-তারিখ পিছোনো খোলা সুযোগ
     *
     * @return list<array{id: int, document_no: string, title: string, times: int}>
     */
    private function pushedOften(User $user, ?int $ownerId): array
    {
        $today = CarbonImmutable::today();
        $count = [];
        foreach ($this->facts->changes($user, $today->subDays(self::RISK_DAYS)->toDateString(), $today->toDateString(), $ownerId) as $c) {
            if ($c['field'] === 'close_on' && $c['old'] !== null && $c['new'] !== null && $c['new'] > $c['old']) {
                $count[$c['id']] ??= ['id' => $c['id'], 'document_no' => $c['document_no'], 'title' => $c['title'], 'times' => 0];
                $count[$c['id']]['times']++;
            }
        }
        $openIds = array_flip(array_column($this->facts->openDeals($user, $ownerId), 'id'));

        return array_values(array_filter($count, fn ($c) => $c['times'] >= 2 && isset($openIds[$c['id']])));
    }

    /** @var array<int, array{name: string, order: int, won: bool, lost: bool}>|null */
    private ?array $stageList = null;

    /** @return array<int, array{name: string, order: int, won: bool, lost: bool}> */
    private function stages(): array
    {
        return $this->stageList ??= OpportunityStage::query()->withTrashed()->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'name_en', 'name_bn', 'sort_order', 'is_won', 'is_lost'])
            ->mapWithKeys(fn (OpportunityStage $s) => [(int) $s->id => [
                'name' => (string) (app()->getLocale() === 'bn' && filled($s->name_bn) ? $s->name_bn : ($s->name_en ?: $s->name_bn)),
                'order' => (int) $s->sort_order, 'won' => (bool) $s->is_won, 'lost' => (bool) $s->is_lost,
            ]])->all();
    }
}
