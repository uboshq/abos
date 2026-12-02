<?php

declare(strict_types=1);

namespace App\Modules\Sales\Reports;

use App\Core\Engines\Report\PeriodBuckets;
use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিক্রয়ের ছক — পণ্য / গ্রাহক / ব্র্যান্ড / ক্যাটাগরি × দিন / সপ্তাহ / মাস / বছর (মালিক, ২ ডিসেম্বর ২০২৬: *"প্রোডাক্ট ওয়াইজ
 * সেলস, মান্থ ওয়াইজ, ইয়ার ওয়াইজ, ডে ওয়াইজ … কাস্টমার ওয়াইজ সেলস, ইয়ার ওয়াইজ, মান্থ ওয়াইজ, ডে ওয়াইজ"*; নমুনা
 * `বিক্রয়-ক্রয়-মজুদ-সময়-ধরে-রিপোর্ট-নমুনা-২-ডিসেম্বর.html`, মালিকের "ok")।
 *
 * ── এক সারি = একটা পণ্য (বা গ্রাহক …), এক কলাম = একটা ভাগ, শেষে সারির মোট ─────────────────────────────
 * ⓘ সারির উৎস মাসওয়ারি বিক্রয়ের হুবহু একই ([[MonthlySalesReport::sales()]]): পাকা বিল আর ফেরত, খাতায় বসার পরে বাতিল হলে
 * নিজের ভাগে থাকে আর বাতিলের ভাগে উল্টো — খাতার মতো। ⭐ তাই ছকের সর্বমোট = দিন/মাস/বছর ধরে সারাংশের নিট বিক্রি।
 *   টাকা   নিট বিক্রি = সারির নিট (ভ্যাট বাদে, বিলের মাথার ছাড়ের ভাগসহ — [[LineNetSale]]) − ফেরত; গ্রাহক ধরলে বিলের নিট
 *          ([[SalesMetrics::billNetSql()]]) − ফেরতের নিট
 *   পরিমাণ কেবল পণ্য ধরে — বিক্রি − ফেরত (বাতিলে উল্টো), পণ্যের নিজের এককে
 * ⛔ আলাদা পণ্যের পরিমাণ যোগ হয় না (পিস + বোতল অর্থহীন): পরিমাণের ছকে নিচের মোট কেবল একটা পণ্য বাছলে।
 * ⓘ ঘরে চাপলে সেই ভাগের সারাংশ, সেই পণ্য/গ্রাহকে ছাঁকা ([[MonthlySalesReport::periodSummary()]]) — সেখান থেকে বিলের রেজিস্টার।
 * ⓘ ভাগ ৬২-র বেশি হলে ([[PeriodBuckets::MAX_COLUMNS]]) পাতা বলে "সপ্তাহ বা মাস বাছুন"। ⛔ কেবল পড়া।
 */
final class SalesPeriodReports
{
    public const PIVOT = 'sales.period_pivot';

    public const DIMENSIONS = ['product', 'customer', 'brand', 'category'];

    public const MEASURES = ['amount', 'qty'];

    public static function pivot(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::PIVOT,
            permission: 'sales.report',
            title: 'sales::period.pivot_title',
            filters: ['date_range', 'branch', 'customer_id', 'salesman_id', 'location_id', 'product_id', 'brand_id', 'category_id',
                'group_by', 'period', 'measure'],
            choices: [
                'group_by' => array_combine(self::DIMENSIONS, array_map(fn (string $d) => 'sales::period.group_'.$d, self::DIMENSIONS)),
                'period' => MonthlySalesReport::periodChoices(),
                'measure' => array_combine(self::MEASURES, array_map(fn (string $m) => 'sales::period.measure_'.$m, self::MEASURES)),
            ],
            groupBy: 'dim_key',
            query: fn (array $f) => self::query($f),
            columns: [
                ['key' => 'dim_label', 'label' => 'sales::period.row'],
            ],
            filterColumns: fn (array $f) => self::periodColumns($f),
        );
    }

    /** ছাঁকনি থেকে — কী ধরে */
    public static function dimension(array $f): string
    {
        return in_array($f['group_by'] ?? null, self::DIMENSIONS, true) ? $f['group_by'] : 'product';
    }

    /** পরিমাণ কেবল পণ্য ধরে; বাকিগুলোয় টাকা */
    public static function countsQuantity(array $f): bool
    {
        return self::dimension($f) === 'product' && ($f['measure'] ?? null) === 'qty';
    }

    private static function query(array $f): Builder
    {
        $dimension = self::dimension($f);
        $byLine = $dimension !== 'customer' || MonthlySalesReport::byLine($f);
        $measure = self::countsQuantity($f) ? 'x.qty' : '(x.sold_net - x.returned_net)';

        [$key, $label] = match ($dimension) {
            'customer' => ['x.customer_id', "CONCAT(cu.code, ' - ', ".self::name('cu').')'],
            'brand' => ['COALESCE(p.brand_id, 0)', 'COALESCE('.self::name('br').', '.DB::getPdo()->quote(__('sales::message.no_brand')).')'],
            'category' => ['COALESCE(p.category_id, 0)', 'COALESCE('.self::name('pc').', '.DB::getPdo()->quote(__('sales::period.no_category')).')'],
            default => ['x.product_id', "CONCAT(p.code, ' - ', ".self::name('p').')'],
        };

        $q = DB::query()->fromSub(MonthlySalesReport::sales($f, $byLine), 'x')
            ->when($dimension === 'customer', fn ($q) => $q->join('customers as cu', 'cu.id', '=', 'x.customer_id'))
            ->when($dimension !== 'customer', fn ($q) => $q->join('inv_products as p', 'p.id', '=', 'x.product_id'))
            ->when($dimension === 'brand', fn ($q) => $q->leftJoin('mdm_brands as br', 'br.id', '=', 'p.brand_id'))
            ->when($dimension === 'category', fn ($q) => $q->leftJoin('mdm_product_categories as pc', 'pc.id', '=', 'p.category_id'))
            ->groupByRaw($key)
            ->selectRaw("{$key} as dim_key")
            ->selectRaw("MAX(NULLIF({$key}, 0)) as dim_id")
            ->selectRaw("MAX({$label}) as dim_label");

        foreach (PeriodBuckets::list(PeriodBuckets::of($f['period'] ?? null), $f['from'], $f['to']) as $bucket) {
            $q->selectRaw('SUM(CASE WHEN x.month = '.DB::getPdo()->quote($bucket['key'])." THEN {$measure} ELSE 0 END) as ".PeriodBuckets::column($bucket['key']));
        }

        // ⓘ যে সারিতে কিছুই নেই (যেমন বিনা-দামের মাল টাকার ছকে) বাদ; বিল আর তার বাতিল দুই ভাগে থাকলে দুই ঘরেই দেখা যায়
        return $q->selectRaw("SUM({$measure}) as row_total")
            ->havingRaw("SUM(ABS({$measure})) <> 0")
            ->orderByDesc('row_total')
            ->orderBy('dim_label');
    }

    /**
     * প্রতিটা ভাগের কলাম, তারপর সারির মোট — ঘরে চাপলে সেই ভাগের সারাংশ, সেই সারিতে ছাঁকা।
     *
     * @return list<array<string, mixed>>
     */
    private static function periodColumns(array $f): array
    {
        $period = PeriodBuckets::of($f['period'] ?? null);
        $quantity = self::countsQuantity($f);
        // ⛔ আলাদা পণ্যের পরিমাণ যোগ নয় — একটা পণ্য বাছা থাকলে তবেই নিচের মোট
        $total = ! $quantity || ! empty($f['product_id']);
        $type = $quantity ? ReportColumn::QUANTITY : ReportColumn::MONEY;
        $own = ['product' => 'product_id', 'customer' => 'customer_id', 'brand' => 'brand_id', 'category' => 'category_id'][self::dimension($f)];

        $carry = ['branch_id' => '@branch_id', 'salesman_id' => '@salesman_id', 'location_id' => '@location_id'];

        foreach (['customer_id', 'product_id', 'brand_id', 'category_id'] as $filter) {
            $carry[$filter] = $filter === $own ? 'dim_id' : '@'.$filter;
        }

        $drill = fn (string $from, string $to, string $as) => [
            'route' => 'sales.report.show',
            'params' => ['slug' => '=period-summary', 'period' => '='.$as, 'from' => '='.$from, 'to' => '='.$to, ...$carry],
        ];

        $columns = [];

        foreach (PeriodBuckets::list($period, $f['from'], $f['to']) as $bucket) {
            $columns[] = [
                'key' => PeriodBuckets::column($bucket['key']),
                'label' => $bucket['label'],
                'type' => $type,
                'total' => $total,
                'drill' => $drill($bucket['from'], $bucket['to'], PeriodBuckets::DAY),
            ];
        }

        $columns[] = [
            'key' => 'row_total',
            'label' => 'core.report.row_total',
            'type' => $type,
            'total' => $total,
            'drill' => $drill($f['from'], $f['to'], $period),
        ];

        return $columns;
    }

    private static function name(string $alias): string
    {
        return app()->getLocale() === 'bn'
            ? "COALESCE(NULLIF({$alias}.name_bn, ''), {$alias}.name_en)"
            : "{$alias}.name_en";
    }
}
