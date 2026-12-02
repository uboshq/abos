<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Reports;

use App\Core\Engines\Report\PeriodBuckets;
use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ মজুদ — পণ্য ধরে দিন/সপ্তাহ/মাস/বছর, আর সারাংশ (মালিক, ২ ডিসেম্বর ২০২৬: *"স্টকের মধ্যে যে রিপোর্টটা লাগে প্রোডাক্ট ওয়াইজ"*;
 * নমুনা সংস্করণ ২, মালিকের "ok")।
 *
 * ── ছক (`inventory.period_pivot`) — এক সারি = এক পণ্য ──────────────────────────────────────────────
 *   শেষে   প্রতিটা ভাগের শেষ দিনে হাতে কত (প্রথম কলাম "শুরুতে" = পরিসরের আগের দিন); ডানের কলাম = পরিসরের শেষে, যোগফল নয়
 *   এল/গেল প্রতিটা ভাগে যত ঢুকল / বেরোল; ডানে পরিসরের যোগ
 * ⓘ পরিমাণ "হাতে"-র মাপে (তাকে + বসানো বাকি) — মাসওয়ারি আসা-যাওয়া আর চলাচলের সারাংশের একই ভিত
 * ([[InventoryAnalysisReports::movements()]], একই দুই দেয়াল: শাখা, গুদাম)। ⛔ আলাদা পণ্যের পরিমাণ যোগ হয় না — নিচের মোট কেবল
 * একটা পণ্য বাছলে। ঘরে চাপলে সেই পণ্যের মজুদ খাতা, সেই ভাগের তারিখে।
 *
 * ── সারাংশ (`inventory.period_summary`) — এক সারি = একটা ভাগ ───────────────────────────────────────
 * মাসওয়ারি আসা-যাওয়ার ([[InventoryAnalysisReports::monthly()]]) একই হিসাব, ভাগটা বাছা যায়: পরিমাণে শুরু/এল/গেল/শেষ, টাকায় শুরু
 * আর শেষ মজুদ খাতের (১১২০) জের, এল/গেল খরচের স্তর থেকে (স্তরে শাখা নেই — গোটা কোম্পানি; পণ্য-স্তরের ছাঁকনিতে খাতার জের খালি)।
 * ⛔ কেবল পড়া।
 */
final class InventoryPeriodReports
{
    public const PIVOT = 'inventory.period_pivot';

    public const PERIOD_SUMMARY = 'inventory.period_summary';

    public const MEASURES = ['close', 'in', 'out'];

    /** সারাংশে সর্বোচ্চ কতটা সারি — এক বছরের দিন আরামে, তার বেশি হলে সপ্তাহ/মাস */
    private const MAX_ROWS = 400;

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::pivot());
        $engine->register(self::periodSummary());
    }

    public static function pivot(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::PIVOT,
            permission: 'inventory.report',
            title: 'inventory::period.pivot_title',
            filters: ['date_range', 'branch', 'warehouse_id', 'product_id', 'brand_id', 'category_id', 'period', 'measure'],
            choices: [
                'period' => array_combine(PeriodBuckets::ALL, array_map(fn (string $p) => 'inventory::period.by_'.$p, PeriodBuckets::ALL)),
                'measure' => array_combine(self::MEASURES, array_map(fn (string $m) => 'inventory::period.measure_'.$m, self::MEASURES)),
            ],
            groupBy: 'dim_key',
            query: fn (array $f) => self::pivotQuery($f),
            columns: [
                ['key' => 'dim_label', 'label' => 'inventory::field.product'],
            ],
            filterColumns: fn (array $f) => self::pivotColumns($f),
        );
    }

    public static function periodSummary(): ReportDefinition
    {
        $drill = ['route' => 'inventory.report.show', 'params' => ['slug' => '=stock-vs-ledger', 'to' => 'period_to']];

        return new ReportDefinition(
            key: self::PERIOD_SUMMARY,
            defaultPeriod: ReportDefinition::PERIOD_FISCAL_YEAR,
            permission: 'inventory.report',
            title: 'inventory::period.summary_title',
            filters: ['date_range', 'branch', 'warehouse_id', 'product_id', 'brand_id', 'category_id', 'period'],
            choices: ['period' => array_combine(PeriodBuckets::ALL, array_map(fn (string $p) => 'inventory::period.by_'.$p, PeriodBuckets::ALL))],
            query: fn (array $f) => self::summaryQuery($f),
            columns: [
                ['key' => 'period_label', 'label' => 'inventory::period.period', 'width' => '8rem'],
                ['key' => 'opening_qty', 'label' => 'inventory::stockview.opening', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'in_qty', 'label' => 'inventory::stockview.came_in', 'type' => ReportColumn::QUANTITY],
                ['key' => 'out_qty', 'label' => 'inventory::stockview.went_out', 'type' => ReportColumn::QUANTITY],
                ['key' => 'closing_qty', 'label' => 'inventory::stockview.closing', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'opening_value', 'label' => 'inventory::stockview.opening_value', 'type' => ReportColumn::MONEY, 'total' => false,
                    'permission' => 'inventory.cost.view', 'drill' => ['route' => 'inventory.report.show', 'params' => ['slug' => '=stock-vs-ledger', 'to' => 'day_before']]],
                ['key' => 'in_value', 'label' => 'inventory::stockview.in_value', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => $drill],
                ['key' => 'out_value', 'label' => 'inventory::stockview.out_value', 'type' => ReportColumn::MONEY, 'permission' => 'inventory.cost.view', 'drill' => $drill],
                ['key' => 'closing_value', 'label' => 'inventory::stockview.closing_value', 'type' => ReportColumn::MONEY, 'total' => false,
                    'permission' => 'inventory.cost.view', 'drill' => $drill],
            ],
        );
    }

    /** ছাঁকনি থেকে মাপ */
    public static function measure(array $f): string
    {
        return in_array($f['measure'] ?? null, self::MEASURES, true) ? $f['measure'] : 'close';
    }

    private static function pivotQuery(array $f): Builder
    {
        $qty = '(m.floor_change + m.unplaced_change)';
        $measure = self::measure($f);
        $from = DB::getPdo()->quote((string) $f['from']);
        $q = InventoryAnalysisReports::movements($f)
            ->where('m.trx_date', '<=', $f['to'])
            ->groupBy('p.id')
            ->selectRaw('p.id as dim_key, p.id as dim_id')
            ->selectRaw("MAX(CONCAT(p.code, ' - ', ".self::name('p').')) as dim_label');

        if ($measure === 'close') {
            $q->selectRaw("SUM(CASE WHEN m.trx_date < {$from} THEN {$qty} ELSE 0 END) as opening");
        }

        foreach (PeriodBuckets::list(PeriodBuckets::of($f['period'] ?? null), $f['from'], $f['to']) as $bucket) {
            $a = DB::getPdo()->quote($bucket['from']);
            $b = DB::getPdo()->quote($bucket['to']);
            $sum = match ($measure) {
                'in' => "SUM(CASE WHEN m.trx_date BETWEEN {$a} AND {$b} AND {$qty} > 0 THEN {$qty} ELSE 0 END)",
                'out' => "SUM(CASE WHEN m.trx_date BETWEEN {$a} AND {$b} AND {$qty} < 0 THEN -{$qty} ELSE 0 END)",
                default => "SUM(CASE WHEN m.trx_date <= {$b} THEN {$qty} ELSE 0 END)",
            };
            $q->selectRaw("{$sum} as ".PeriodBuckets::column($bucket['key']));
        }

        $total = match ($measure) {
            'in' => "SUM(CASE WHEN m.trx_date >= {$from} AND {$qty} > 0 THEN {$qty} ELSE 0 END)",
            'out' => "SUM(CASE WHEN m.trx_date >= {$from} AND {$qty} < 0 THEN -{$qty} ELSE 0 END)",
            default => "SUM({$qty})",
        };

        // ⓘ যে পণ্য হাতেও নেই আর এই সময়ে নড়েওনি, তার সারি নয়
        return $q->selectRaw("{$total} as row_total")
            ->havingRaw("SUM({$qty}) <> 0 OR SUM(CASE WHEN m.trx_date >= {$from} THEN ABS({$qty}) ELSE 0 END) <> 0")
            ->orderBy('dim_label');
    }

    /** @return list<array<string, mixed>> */
    private static function pivotColumns(array $f): array
    {
        $measure = self::measure($f);
        $total = ! empty($f['product_id']);
        $ledger = fn (string $a, string $b) => ['route' => 'inventory.report.show',
            'params' => ['slug' => '=stock-ledger', 'product_id' => 'dim_id', 'from' => '='.$a, 'to' => '='.$b, 'branch_id' => '@branch_id', 'warehouse_id' => '@warehouse_id']];

        $columns = [];

        if ($measure === 'close') {
            $columns[] = ['key' => 'opening', 'label' => 'inventory::stockview.opening', 'type' => ReportColumn::QUANTITY, 'total' => $total,
                'drill' => $ledger(ReportEngine::BEGINNING, Carbon::parse($f['from'])->subDay()->toDateString())];
        }

        foreach (PeriodBuckets::list(PeriodBuckets::of($f['period'] ?? null), $f['from'], $f['to']) as $bucket) {
            $columns[] = ['key' => PeriodBuckets::column($bucket['key']), 'label' => $bucket['label'], 'type' => ReportColumn::QUANTITY,
                'total' => $total, 'drill' => $ledger($bucket['from'], $bucket['to'])];
        }

        $columns[] = ['key' => 'row_total', 'label' => $measure === 'close' ? 'inventory::period.at_the_end' : 'core.report.row_total',
            'type' => ReportColumn::QUANTITY, 'total' => $total, 'drill' => $ledger($f['from'], $f['to'])];

        return $columns;
    }

    private static function summaryQuery(array $f): Builder
    {
        $qty = '(m.floor_change + m.unplaced_change)';

        // ⓘ প্রথম চলাচলের আগের ভাগগুলো বাদ — মাসওয়ারির একই কারণে (অডিট ম২৬)
        $from = Carbon::parse($f['from']);
        $first = DB::table('inv_stock_movements')->where('company_id', $f['company_id'])->min('trx_date');

        if ($first !== null && Carbon::parse($first)->gt($from)) {
            $from = Carbon::parse($first)->min(Carbon::parse($f['to']));
        }

        $buckets = PeriodBuckets::list(PeriodBuckets::of($f['period'] ?? null), $from->toDateString(), $f['to'], self::MAX_ROWS);

        $calendar = array_reduce(
            array_slice($buckets, 1),
            fn ($q, array $b) => $q->unionAll(DB::query()->selectRaw('? as k, ? as label, ? as d_from, ? as d_to', [$b['key'], $b['label'], $b['from'], $b['to']])),
            DB::query()->selectRaw('? as k, ? as label, ? as d_from, ? as d_to', [$buckets[0]['key'], $buckets[0]['label'], $buckets[0]['from'], $buckets[0]['to']]),
        );

        $byGoods = ! empty($f['warehouse_id']) || ! empty($f['product_id']) || ! empty($f['brand_id']) || ! empty($f['category_id']);
        $moves = fn () => InventoryAnalysisReports::movements($f);
        $ledger = fn (string $op, string $edge) => DB::table('ledger_entries as le')
            ->join('accounts as a', 'a.id', '=', 'le.account_id')
            ->where('le.company_id', $f['company_id'])
            ->where('a.code', StandardChart::INVENTORY)
            ->tap(ReportEngine::branchWall($f, 'le.branch_id'))
            ->whereColumn('le.trx_date', $op, $edge)
            ->selectRaw('COALESCE(SUM(le.debit - le.credit), 0)');
        $layers = fn (string $table, string $sum) => DB::table($table.' as c')
            ->join('inv_products as p', 'p.id', '=', 'c.product_id')
            ->where('c.company_id', $f['company_id'])
            ->whereColumn('c.trx_date', '>=', 'cal.d_from')
            ->whereColumn('c.trx_date', '<=', 'cal.d_to')
            ->when(! empty($f['product_id']), fn ($q) => $q->where('c.product_id', (int) $f['product_id']))
            ->when(! empty($f['brand_id']), fn ($q) => $q->where('p.brand_id', (int) $f['brand_id']))
            ->when(! empty($f['category_id']), fn ($q) => $q->where('p.category_id', (int) $f['category_id']))
            ->selectRaw("COALESCE(SUM({$sum}), 0)");

        $rows = DB::query()->fromSub($calendar, 'cal')
            ->select('cal.k', 'cal.label as period_label', 'cal.d_to as period_to')
            ->selectRaw('DATE_SUB(cal.d_from, INTERVAL 1 DAY) as day_before')
            ->selectSub($moves()->whereColumn('m.trx_date', '<', 'cal.d_from')->selectRaw("COALESCE(SUM({$qty}), 0)"), 'opening_qty')
            ->selectSub($moves()->whereColumn('m.trx_date', '>=', 'cal.d_from')->whereColumn('m.trx_date', '<=', 'cal.d_to')
                ->selectRaw("COALESCE(SUM(CASE WHEN {$qty} > 0 THEN {$qty} ELSE 0 END), 0)"), 'in_qty')
            ->selectSub($moves()->whereColumn('m.trx_date', '>=', 'cal.d_from')->whereColumn('m.trx_date', '<=', 'cal.d_to')
                ->selectRaw("COALESCE(SUM(CASE WHEN {$qty} < 0 THEN -{$qty} ELSE 0 END), 0)"), 'out_qty')
            ->when(! $byGoods, fn ($q) => $q
                ->selectSub($ledger('<', 'cal.d_from'), 'opening_value')
                ->selectSub($ledger('<=', 'cal.d_to'), 'closing_value'))
            ->when($byGoods, fn ($q) => $q->selectRaw('NULL as opening_value, NULL as closing_value'))
            ->selectSub($layers('inv_cost_layers', 'c.qty_in * c.unit_cost'), 'in_value')
            ->selectSub($layers('inv_cost_layer_uses', 'c.amount'), 'out_value');

        return DB::query()->fromSub($rows, 'r')
            ->orderBy('r.k')
            ->select('r.k', 'r.period_label', 'r.period_to', 'r.day_before', 'r.opening_qty', 'r.in_qty', 'r.out_qty')
            ->selectRaw('r.opening_qty + r.in_qty - r.out_qty as closing_qty')
            ->addSelect('r.opening_value', 'r.in_value', 'r.out_value', 'r.closing_value');
    }

    private static function name(string $alias): string
    {
        return app()->getLocale() === 'bn'
            ? "COALESCE(NULLIF({$alias}.name_bn, ''), {$alias}.name_en)"
            : "{$alias}.name_en";
    }
}
