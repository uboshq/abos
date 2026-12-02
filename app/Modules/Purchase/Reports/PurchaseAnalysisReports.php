<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Reports;

use App\Core\Engines\Report\PeriodBuckets;
use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\DocumentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ক্রয় বিশ্লেষণ — রিপোর্ট সেন্টার ধাপ ৩ (মালিক, ১ অক্টোবর ২০২৬):
 * *"ক্রয় বিশ্লেষণ: সরবরাহকারী/পণ্য/ব্র্যান্ড/ক্যাটাগরি/গুদাম/শাখা × সময়; দামের বিশ্লেষণ (শেষ/গড়/কম/বেশি দাম, বৃদ্ধি)"*।
 *
 * ── দুইটা রিপোর্ট ──────────────────────────────────────────────────────
 *   purchase.analysis        কী ধরে (`group_by`), কোন সময়ের ভাগে (`period`) — কত কেনা, কত ফেরত, নিট; বৃদ্ধি আর
 *                            সেরা ১০ ইঞ্জিনের নিজের (`compare`, `top` — [[ReportEngine]])
 *   purchase.price_analysis  পণ্য প্রতি দর: শেষ, গড়, কম, বেশি, আর আগের সমান-দৈর্ঘ্যের সময়ের গড় থেকে কত বদলাল
 *
 * ⓘ সংখ্যা বিলের লাইন থেকে (পাকা বিল), ফেরত পাকা ফেরতের লাইন থেকে, ঋণাত্মক। মালের দাম = লাইনের টাকা − কর —
 * [[PurchaseBillService]] স্তরে যা বসায় তাই (ভ্যাট ফেরতযোগ্য, মালের দাম নয়)।
 * ⓘ ছাঁকনির নাম রিপোর্ট সেন্টারের ভাগ করা নাম (`supplier_id`, `product_id`, `brand_id`, `category_id`, `warehouse_id`)।
 */
final class PurchaseAnalysisReports
{
    public const DIMENSIONS = ['supplier', 'product', 'brand', 'category', 'warehouse', 'branch'];

    public const PERIODS = ['day', 'week', 'month', 'year'];

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::analysis());
        $engine->register(self::priceAnalysis());
        // ⭐ দিন/সপ্তাহ/মাস/বছর ধরে — ছক আর সারাংশ (মালিক, ২ ডিসেম্বর ২০২৬: "ঠিক সেম রিপোর্টটা পারচেজে আসবে")
        $engine->register(self::pivot());
        $engine->register(self::periodSummary());
    }

    public const PIVOT = 'purchase.period_pivot';

    public const PERIOD_SUMMARY = 'purchase.period_summary';

    /** ছকের মাপ — টাকা (নিট কেনা) বা পরিমাণ (কেবল পণ্য ধরে) */
    public const MEASURES = ['amount', 'qty'];

    /**
     * ⭐ ক্রয়ের ছক — সরবরাহকারী / পণ্য / ব্র্যান্ড / ক্যাটাগরি / গুদাম / শাখা × দিন / সপ্তাহ / মাস / বছর।
     *
     * ⓘ সারি ক্রয় বিশ্লেষণের হুবহু একই ([[lines()]]: পাকা বিলের লাইন +, পাকা ফেরতের লাইন −, মালের দাম = লাইন − কর), তাই
     * ছকের সারির মোট = বিশ্লেষণের "নিট" আর সর্বমোট = সারাংশের নিট কেনা। ⛔ আলাদা পণ্যের পরিমাণ যোগ হয় না — পরিমাণের ছকে নিচের
     * মোট কেবল একটা পণ্য বাছলে। ঘরে চাপলে সেই ভাগের সারাংশ, সেই সারিতে ছাঁকা। ⛔ কেবল পড়া।
     */
    public static function pivot(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::PIVOT,
            permission: 'purchase.report',
            title: 'purchase::period.pivot_title',
            filters: ['date_range', 'branch', 'supplier_id', 'product_id', 'brand_id', 'category_id', 'warehouse_id', 'group_by', 'period', 'measure'],
            choices: [
                'group_by' => array_combine(self::DIMENSIONS, array_map(fn (string $d) => 'purchase::analysis.by_'.$d, self::DIMENSIONS)),
                'period' => array_combine(self::PERIODS, array_map(fn (string $p) => 'purchase::analysis.period_'.$p, self::PERIODS)),
                'measure' => array_combine(self::MEASURES, array_map(fn (string $m) => 'purchase::period.measure_'.$m, self::MEASURES)),
            ],
            groupBy: 'dim_key',
            query: function (array $f) {
                $measure = self::countsQuantity($f) ? 'x.sign * x.qty' : 'x.sign * x.value';
                $q = DB::query()->fromSub(self::splitLines($f), 'x')
                    ->groupBy('x.raw_key')
                    ->selectRaw('x.raw_key as dim_key')
                    ->selectRaw('MAX(NULLIF(x.raw_key, 0)) as dim_id')
                    ->selectRaw('MAX(x.raw_label) as dim_label');

                foreach (PeriodBuckets::list(PeriodBuckets::of($f['period'] ?? null), $f['from'], $f['to']) as $bucket) {
                    $q->selectRaw('SUM(CASE WHEN x.bucket = '.DB::getPdo()->quote($bucket['key'])." THEN {$measure} ELSE 0 END) as ".PeriodBuckets::column($bucket['key']));
                }

                return $q->selectRaw("SUM({$measure}) as row_total")
                    ->havingRaw("SUM(ABS({$measure})) <> 0")
                    ->orderByDesc('row_total')
                    ->orderBy('dim_label');
            },
            columns: [
                ['key' => 'dim_label', 'label' => 'purchase::analysis.dimension'],
            ],
            filterColumns: fn (array $f) => self::periodColumns($f),
        );
    }

    /**
     * ⭐ ক্রয়ের সারাংশ — এক সারি = এক দিন/সপ্তাহ/মাস/বছর: বিল, কেনা, ছাড়, ফেরত, নিট, গড় বিল।
     * ⓘ একই লাইন ([[lines()]]); অঙ্কে চাপলে সেই দিনগুলোর ক্রয় রেজিস্টার।
     */
    public static function periodSummary(): ReportDefinition
    {
        $drill = ['route' => 'purchase.report.show', 'params' => ['slug' => '=register', 'from' => 'period_from', 'to' => 'period_to', 'branch_id' => '@branch_id']];

        return new ReportDefinition(
            key: self::PERIOD_SUMMARY,
            defaultPeriod: ReportDefinition::PERIOD_FISCAL_YEAR,
            permission: 'purchase.report',
            title: 'purchase::period.summary_title',
            filters: ['date_range', 'branch', 'supplier_id', 'product_id', 'brand_id', 'category_id', 'warehouse_id', 'period'],
            choices: ['period' => array_combine(self::PERIODS, array_map(fn (string $p) => 'purchase::analysis.period_'.$p, self::PERIODS))],
            groupBy: 'bucket',
            query: fn (array $f) => DB::query()->fromSub(self::splitLines($f), 'x')
                ->groupBy('x.bucket')
                ->orderBy('x.bucket')
                ->selectRaw('x.bucket')
                ->selectRaw('MIN(x.on_date) as period_from, MAX(x.on_date) as period_to')
                ->selectRaw('COUNT(DISTINCT x.bill_id) as bills')
                ->selectRaw('SUM(CASE WHEN x.sign > 0 THEN x.value ELSE 0 END) as bought_value')
                ->selectRaw('SUM(CASE WHEN x.sign > 0 THEN x.discount ELSE 0 END) as discount')
                ->selectRaw('SUM(CASE WHEN x.sign < 0 THEN x.value ELSE 0 END) as returned_value')
                ->selectRaw('SUM(x.sign * x.value) as net_value')
                ->selectRaw('CASE WHEN COUNT(DISTINCT x.bill_id) > 0 THEN SUM(CASE WHEN x.sign > 0 THEN x.value ELSE 0 END) / COUNT(DISTINCT x.bill_id) END as average_bill'),
            columns: [
                ['key' => 'bucket', 'label' => 'purchase::period.period', 'width' => '7rem'],
                ['key' => 'bills', 'label' => 'purchase::period.bills'],
                ['key' => 'average_bill', 'label' => 'purchase::period.average_bill', 'type' => ReportColumn::MONEY, 'total' => false, 'drill' => $drill],
                ['key' => 'bought_value', 'label' => 'purchase::analysis.bought_value', 'type' => ReportColumn::MONEY, 'drill' => $drill],
                ['key' => 'discount', 'label' => 'purchase::analysis.discount', 'type' => ReportColumn::MONEY, 'drill' => $drill],
                ['key' => 'returned_value', 'label' => 'purchase::analysis.returned_value', 'type' => ReportColumn::MONEY, 'drill' => $drill],
                ['key' => 'net_value', 'label' => 'purchase::analysis.net_value', 'type' => ReportColumn::MONEY, 'drill' => $drill],
            ],
        );
    }

    /** পরিমাণ কেবল পণ্য ধরে */
    private static function countsQuantity(array $f): bool
    {
        return ($f['group_by'] ?? null) === 'product' && ($f['measure'] ?? null) === 'qty';
    }

    /** বিল আর ফেরতের লাইন, ভাগটা `bucket` ঘরে (চাবিতে নয়) */
    private static function splitLines(array $f): Builder
    {
        $f['__split_in_key'] = false;

        return self::lines($f, 'bill')->unionAll(self::lines($f, 'return'));
    }

    /** @return list<array<string, mixed>> প্রতিটা ভাগের কলাম, তারপর সারির মোট */
    private static function periodColumns(array $f): array
    {
        $period = PeriodBuckets::of($f['period'] ?? null);
        $quantity = self::countsQuantity($f);
        $total = ! $quantity || ! empty($f['product_id']);
        $type = $quantity ? ReportColumn::QUANTITY : ReportColumn::MONEY;
        $dimension = in_array($f['group_by'] ?? null, self::DIMENSIONS, true) ? $f['group_by'] : 'supplier';
        $own = $dimension.'_id';

        $carry = [];

        foreach (['branch_id', 'supplier_id', 'product_id', 'brand_id', 'category_id', 'warehouse_id'] as $filter) {
            $carry[$filter] = $filter === $own ? 'dim_id' : '@'.$filter;
        }

        $drill = fn (string $from, string $to, string $as) => [
            'route' => 'purchase.report.show',
            'params' => ['slug' => '=period-summary', 'period' => '='.$as, 'from' => '='.$from, 'to' => '='.$to, ...$carry],
        ];

        $columns = [];

        foreach (PeriodBuckets::list($period, $f['from'], $f['to']) as $bucket) {
            $columns[] = ['key' => PeriodBuckets::column($bucket['key']), 'label' => $bucket['label'], 'type' => $type, 'total' => $total,
                'drill' => $drill($bucket['from'], $bucket['to'], PeriodBuckets::DAY)];
        }

        $columns[] = ['key' => 'row_total', 'label' => 'core.report.row_total', 'type' => $type, 'total' => $total,
            'drill' => $drill($f['from'], $f['to'], $period)];

        return $columns;
    }

    public static function analysis(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'purchase.analysis',
            permission: 'purchase.report',
            title: 'purchase::analysis.title',
            filters: ['date_range', 'branch', 'supplier_id', 'product_id', 'brand_id', 'category_id', 'warehouse_id', 'group_by', 'period'],
            choices: [
                'group_by' => array_combine(self::DIMENSIONS, array_map(fn (string $d) => 'purchase::analysis.by_'.$d, self::DIMENSIONS)),
                'period' => array_combine(self::PERIODS, array_map(fn (string $p) => 'purchase::analysis.period_'.$p, self::PERIODS)),
            ],
            groupBy: 'dim_key',
            rankBy: 'net_value',
            query: function (array $f) {
                $lines = self::lines($f, 'bill')->unionAll(self::lines($f, 'return'));

                return DB::query()->fromSub($lines, 'x')
                    ->groupBy('x.dim_key')
                    ->orderByDesc('net_value')
                    ->selectRaw('x.dim_key')
                    ->selectRaw('MAX(x.dim_label) as dim_label')
                    ->selectRaw('SUM(CASE WHEN x.sign > 0 THEN x.qty ELSE 0 END) as bought_qty')
                    ->selectRaw('SUM(CASE WHEN x.sign > 0 THEN x.value ELSE 0 END) as bought_value')
                    ->selectRaw('SUM(CASE WHEN x.sign > 0 THEN x.discount ELSE 0 END) as discount')
                    ->selectRaw('SUM(CASE WHEN x.sign < 0 THEN x.qty ELSE 0 END) as returned_qty')
                    ->selectRaw('SUM(CASE WHEN x.sign < 0 THEN x.value ELSE 0 END) as returned_value')
                    ->selectRaw('SUM(x.sign * x.value) as net_value')
                    ->selectRaw('CASE WHEN SUM(CASE WHEN x.sign > 0 THEN x.qty ELSE 0 END) > 0
                        THEN SUM(CASE WHEN x.sign > 0 THEN x.value ELSE 0 END) / SUM(CASE WHEN x.sign > 0 THEN x.qty ELSE 0 END) END as avg_rate');
            },
            columns: [
                ['key' => 'dim_label', 'label' => 'purchase::analysis.dimension'],
                ['key' => 'bought_qty', 'label' => 'purchase::analysis.bought_qty', 'type' => ReportColumn::QUANTITY],
                ['key' => 'bought_value', 'label' => 'purchase::analysis.bought_value', 'type' => ReportColumn::MONEY],
                ['key' => 'discount', 'label' => 'purchase::analysis.discount', 'type' => ReportColumn::MONEY],
                ['key' => 'returned_qty', 'label' => 'purchase::analysis.returned_qty', 'type' => ReportColumn::QUANTITY],
                ['key' => 'returned_value', 'label' => 'purchase::analysis.returned_value', 'type' => ReportColumn::MONEY],
                ['key' => 'net_value', 'label' => 'purchase::analysis.net_value', 'type' => ReportColumn::MONEY],
                ['key' => 'avg_rate', 'label' => 'purchase::analysis.avg_rate', 'type' => ReportColumn::MONEY, 'total' => false],
            ],
        );
    }

    public static function priceAnalysis(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'purchase.price_analysis',
            permission: 'purchase.report',
            title: 'purchase::analysis.price_title',
            filters: ['date_range', 'branch', 'supplier_id', 'product_id', 'brand_id', 'category_id', 'warehouse_id'],
            query: function (array $f) {
                [$prevFrom, $prevTo] = self::previous($f);

                $avg = fn (string $from, string $to) => self::billLines($f, $from, $to)
                    ->whereColumn('bl.product_id', 'outer_l.product_id')
                    ->selectRaw('CASE WHEN SUM(bl.qty) > 0 THEN SUM(bl.amount - bl.tax) / SUM(bl.qty) END');

                $last = self::billLines($f, $f['from'], $f['to'])
                    ->whereColumn('bl.product_id', 'outer_l.product_id')
                    ->orderByDesc('b.trx_date')
                    ->orderByDesc('bl.id')
                    ->limit(1)
                    ->select('bl.rate');

                /*
                 * ⛔ পণ্য ধরে যোগটা ভিতরে, শেষ দর আর আগের গড় বাইরে — লাইভে ৫০০, ৬ অক্টোবর ২০২৬:
                 * *"'outer_l.product_id' isn't in GROUP BY"*। ⓘ আগে বাইরের প্রশ্নটাই GROUP BY করত, আর তার উপ-প্রশ্ন
                 * (শেষ দর, আগের গড়) outer_l.product_id ধরে মেলাত — MariaDB-র ONLY_FULL_GROUP_BY সেটা নেয় না।
                 * এখন বাইরে কোনো GROUP BY নেই: প্রতিটা সারি এক পণ্য, উপ-প্রশ্ন তাকেই ধরে।
                 */
                return DB::query()
                    ->fromSub(self::billLines($f, $f['from'], $f['to'])
                        ->groupBy('bl.product_id')
                        ->selectRaw('bl.product_id, SUM(bl.qty) as qty, SUM(bl.amount - bl.tax) as value, MIN(bl.rate) as min_rate, MAX(bl.rate) as max_rate'), 'outer_l')
                    ->join('inv_products as p', 'p.id', '=', 'outer_l.product_id')
                    ->orderBy('p.code')
                    ->selectRaw("CONCAT(p.code, ' - ', ".self::name('p').') as product_name')
                    ->selectRaw('outer_l.qty as bought_qty')
                    ->selectSub($last, 'last_rate')
                    ->selectRaw('outer_l.value / NULLIF(outer_l.qty, 0) as avg_rate')
                    ->selectRaw('outer_l.min_rate as min_rate')
                    ->selectRaw('outer_l.max_rate as max_rate')
                    ->selectSub($avg($prevFrom, $prevTo), 'previous_avg');
            },
            columns: [
                ['key' => 'product_name', 'label' => 'purchase::field.product'],
                ['key' => 'bought_qty', 'label' => 'purchase::analysis.bought_qty', 'type' => ReportColumn::QUANTITY],
                ['key' => 'last_rate', 'label' => 'purchase::analysis.last_rate', 'type' => ReportColumn::MONEY, 'total' => false],
                ['key' => 'avg_rate', 'label' => 'purchase::analysis.avg_rate', 'type' => ReportColumn::MONEY, 'total' => false],
                ['key' => 'min_rate', 'label' => 'purchase::analysis.min_rate', 'type' => ReportColumn::MONEY, 'total' => false],
                ['key' => 'max_rate', 'label' => 'purchase::analysis.max_rate', 'type' => ReportColumn::MONEY, 'total' => false],
                ['key' => 'previous_avg', 'label' => 'purchase::analysis.previous_avg', 'type' => ReportColumn::MONEY, 'total' => false],
            ],
        );
    }

    /** আগের সমান-দৈর্ঘ্যের সময় — [[ReportEngine::comparisonPeriod()]]-এর "আগের" নিয়মে */
    private static function previous(array $f): array
    {
        $from = Carbon::parse($f['from']);
        $to = Carbon::parse($f['to']);

        return [
            $from->copy()->subDays($from->diffInDays($to) + 1)->toDateString(),
            $from->copy()->subDay()->toDateString(),
        ];
    }

    /** পাকা বিলের লাইন, ছাঁকনিসহ — দর বিশ্লেষণের দুই অংশ একই উৎস পড়ে */
    private static function billLines(array $f, string $from, string $to): Builder
    {
        return DB::table('pur_bill_lines as bl')
            ->join('pur_bills as b', 'b.id', '=', 'bl.purchase_bill_id')
            ->join('inv_products as bp', 'bp.id', '=', 'bl.product_id')
            ->where('b.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'b.branch_id'))
            ->whereIn('b.status', DocumentStatus::POSTED)
            ->whereNull('b.deleted_at')
            ->whereBetween('b.trx_date', [$from, $to])
            ->where('bl.qty', '>', 0)
            ->when(! empty($f['supplier_id']), fn ($q) => $q->where('b.supplier_id', (int) $f['supplier_id']))
            ->when(! empty($f['product_id']), fn ($q) => $q->where('bl.product_id', (int) $f['product_id']))
            ->when(! empty($f['brand_id']), fn ($q) => $q->where('bp.brand_id', (int) $f['brand_id']))
            ->when(! empty($f['category_id']), fn ($q) => $q->where('bp.category_id', (int) $f['category_id']))
            ->when(! empty($f['warehouse_id']), fn ($q) => $q->where('b.warehouse_id', (int) $f['warehouse_id']));
    }

    /**
     * বিল (+) বা ফেরত (−)-এর লাইন, এক মাপে: কী ধরে, কোন সময়ের ভাগে, কত, কত টাকা।
     */
    private static function lines(array $f, string $kind): Builder
    {
        $bill = $kind === 'bill';
        [$doc, $line, $fk] = $bill
            ? ['pur_bills', 'pur_bill_lines', 'purchase_bill_id']
            : ['pur_returns', 'pur_return_lines', 'purchase_return_id'];

        $dimension = in_array($f['group_by'] ?? null, self::DIMENSIONS, true) ? $f['group_by'] : 'supplier';
        $period = in_array($f['period'] ?? null, self::PERIODS, true) ? $f['period'] : null;
        $chosen = PeriodBuckets::of($period);
        // ⓘ ছক আর সারাংশ ভাগটা আলাদা ঘরে নেয় — চাবিতে নয় ([[pivot()]])
        $period = ($f['__split_in_key'] ?? true) ? $period : null;

        [$key, $label] = match ($dimension) {
            'product' => ['p.id', "CONCAT(p.code, ' - ', ".self::name('p').')'],
            'brand' => ['p.brand_id', self::name('br')],
            'category' => ['p.category_id', self::name('pc')],
            'warehouse' => ['d.warehouse_id', self::name('w')],
            'branch' => ['d.branch_id', self::name('bh')],
            default => ['d.supplier_id', self::name('s')],
        };

        $bucket = match ($period) {
            'day' => "DATE_FORMAT(d.trx_date, '%Y-%m-%d')",
            'week' => "DATE_FORMAT(d.trx_date, '%x-W%v')",
            'month' => "DATE_FORMAT(d.trx_date, '%Y-%m')",
            'year' => 'YEAR(d.trx_date)',
            default => null,
        };

        // ⓘ সময়ের ভাগ চাইলে চাবিতেও — একই সরবরাহকারীর প্রতি মাস আলাদা সারি
        $dimKey = $bucket === null ? "COALESCE({$key}, 0)" : "CONCAT(COALESCE({$key}, 0), '|', {$bucket})";
        $dimLabel = $bucket === null
            ? "COALESCE({$label}, '—')"
            : "CONCAT(COALESCE({$label}, '—'), ' · ', {$bucket})";

        return DB::table("{$line} as l")
            ->join("{$doc} as d", 'd.id', '=', "l.{$fk}")
            ->join('inv_products as p', 'p.id', '=', 'l.product_id')
            ->join('suppliers as s', 's.id', '=', 'd.supplier_id')
            ->leftJoin('mdm_brands as br', 'br.id', '=', 'p.brand_id')
            ->leftJoin('mdm_product_categories as pc', 'pc.id', '=', 'p.category_id')
            ->leftJoin('inv_warehouses as w', 'w.id', '=', 'd.warehouse_id')
            ->leftJoin('branches as bh', 'bh.id', '=', 'd.branch_id')
            ->where('d.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'd.branch_id'))
            ->whereIn('d.status', DocumentStatus::POSTED)
            ->whereNull('d.deleted_at')
            ->whereBetween('d.trx_date', [$f['from'], $f['to']])
            ->when(! empty($f['supplier_id']), fn ($q) => $q->where('d.supplier_id', (int) $f['supplier_id']))
            ->when(! empty($f['product_id']), fn ($q) => $q->where('l.product_id', (int) $f['product_id']))
            ->when(! empty($f['brand_id']), fn ($q) => $q->where('p.brand_id', (int) $f['brand_id']))
            ->when(! empty($f['category_id']), fn ($q) => $q->where('p.category_id', (int) $f['category_id']))
            ->when(! empty($f['warehouse_id']), fn ($q) => $q->where('d.warehouse_id', (int) $f['warehouse_id']))
            ->selectRaw("{$dimKey} as dim_key")
            ->selectRaw("{$dimLabel} as dim_label")
            // ⭐ ছক আর সারাংশের জন্য — ভাগের চাবি আলাদা ঘরে, আর কী-ধরার নিজের চাবি ও নাম ([[pivot()]], [[periodSummary()]])
            ->selectRaw(PeriodBuckets::sql($chosen, 'd.trx_date').' as bucket')
            ->selectRaw("COALESCE({$key}, 0) as raw_key")
            ->selectRaw("COALESCE({$label}, '—') as raw_label")
            ->selectRaw(($bill ? 'd.id' : 'NULL').' as bill_id')
            ->selectRaw('d.trx_date as on_date')
            ->selectRaw(($bill ? '1' : '-1').' as sign')
            ->selectRaw('l.qty')
            ->selectRaw('l.amount - l.tax as value')
            ->selectRaw(($bill ? 'l.discount' : '0').' as discount');
    }

    private static function name(string $alias): string
    {
        return app()->getLocale() === 'bn'
            ? "COALESCE(NULLIF({$alias}.name_bn, ''), {$alias}.name_en)"
            : "{$alias}.name_en";
    }
}
