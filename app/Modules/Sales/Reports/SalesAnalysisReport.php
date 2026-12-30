<?php

declare(strict_types=1);

namespace App\Modules\Sales\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Location;
use App\Modules\Sales\Reports\Filters\SalesFilters;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিক্রয় বিশ্লেষণ — রিপোর্ট সেন্টার ধাপ ৩ (মালিক, ১ অক্টোবর ২০২৬): *"কাস্টমার/পণ্য/ব্র্যান্ড/ক্যাটাগরি/
 * বিক্রয়কর্মী/এরিয়া/রুট/শাখা × দিন/সপ্তাহ/মাস/বছর × পরিমাণ/টাকা/ছাড়/ফেরত/লাভ"*।
 *
 * ⛔ দ্বিতীয় কোনো গণনা নয় — সারি পণ্যভিত্তিক মুনাফার রিপোর্টেরই ([[SalesReports::lineUnion()]]): ভ্যাট বাদ, বিলের ছাড়ের
 *   ভাগসহ, ফেরত নিজের তারিখে, একই দুই দেয়াল। এখানে কেবল কোন ভাগে সাজানো হবে সেটা বদলায়, তাই যে ভাগেই দেখা হোক মোট একই।
 * ⓘ বিক্রয়কর্মী = কাগজে লেখা দায়িত্বপ্রাপ্ত জন, [[SalespersonReports]]-এর মতো — বিল যিনি লিখেছেন তিনি নন।
 * ⓘ ভাগ বসানো নেই এমন সারি (ব্র্যান্ডহীন পণ্য, এরিয়াহীন গ্রাহক) "বসানো নেই" নামে থাকে; বাদ দিলে মোট মিলত না।
 * ⓘ বৃদ্ধি আর সেরা ১০ ইঞ্জিনের নিজের (`compare`, `top` — [[ReportEngine]])।
 */
final class SalesAnalysisReport
{
    public const KEY = 'sales.analysis';

    public const DIMENSIONS = ['customer', 'product', 'brand', 'category', 'salesperson', 'area', 'territory', 'point', 'branch', 'paper'];

    public const PERIODS = ['day', 'week', 'month', 'year'];

    private const NET = 'SUM(d.revenue) - SUM(d.returned)';

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::analysis());
    }

    private static function analysis(): ReportDefinition
    {
        // ⓘ অঙ্কে চাপলে সারির নিজের পাতা — গ্রাহক, পণ্য বা কাগজ; বাকি ভাগের নিজের পাতা নেই, তাই লিংকও নেই
        $open = ['source' => ['type' => 'source_type', 'id' => 'source_id']];
        $money = fn (string $key, string $label, array $more = []): array => ['key' => $key, 'label' => $label, 'type' => ReportColumn::MONEY, 'drill' => $open, ...$more];

        return new ReportDefinition(
            key: self::KEY,
            permission: 'sales.report',
            title: 'sales::analysis.title',
            filters: ['date_range', 'branch', ...SalesFilters::WHO, ...SalesFilters::WHAT, 'group_by', 'period'],
            choices: [
                'group_by' => array_combine(self::DIMENSIONS, array_map(fn (string $d): string => 'sales::analysis.by_'.$d, self::DIMENSIONS)),
                'period' => array_combine(self::PERIODS, array_map(fn (string $p): string => 'sales::analysis.period_'.$p, self::PERIODS)),
            ],
            groupBy: 'dim_key',
            rankBy: 'net_sales',
            query: fn (array $f): Builder => DB::query()->fromSub(self::lines($f), 'd')
                ->groupBy('d.dim_key')
                // ⓘ সময়ের ভাগ চাইলে আগে সময় ধরে, তার ভেতরে বড় থেকে ছোট
                ->orderByRaw('MAX(d.bucket)')
                ->orderByRaw(self::NET.' DESC')
                ->orderBy('d.dim_key')
                ->selectRaw('d.dim_key, MAX(d.dim_label) as dim_label, MAX(d.source_type) as source_type, MAX(d.source_id) as source_id, '
                    .'SUM(d.qty) as qty, SUM(d.revenue) as sales, SUM(d.discount) as discount, SUM(d.returned) as returned, '
                    .self::NET.' as net_sales, SUM(d.cost) as cost, '.self::NET.' - SUM(d.cost) as gross_profit, '
                    .'CASE WHEN '.self::NET.' = 0 THEN 0 ELSE ROUND(('.self::NET.' - SUM(d.cost)) * 100 / ('.self::NET.'), 2) END as margin_percent'),
            columns: [
                ['key' => 'dim_label', 'label' => 'sales::analysis.dimension'],
                ['key' => 'qty', 'label' => 'sales::analysis.net_qty', 'type' => ReportColumn::QUANTITY],
                $money('sales', 'sales::analysis.sales'),
                $money('discount', 'sales::field.discount'),
                $money('returned', 'sales::field.returned_net'),
                $money('net_sales', 'sales::field.net_sales'),
                // ⛔ খরচ, লাভ আর মার্জিন একই চাবির পেছনে — একটা খোলা থাকলে বাকি দুইটা এক ভাগেই বেরিয়ে আসে ([[SalesReports::byProduct()]])
                $money('cost', 'sales::field.cost', ['permission' => 'sales.cost.view']),
                $money('gross_profit', 'sales::field.gross_profit', ['permission' => 'sales.cost.view']),
                ['key' => 'margin_percent', 'label' => 'sales::field.margin_percent', 'permission' => 'sales.cost.view'],
            ],
        );
    }

    /**
     * বিল আর ফেরতের সারি, চাওয়া ভাগের চাবি আর নামসহ — ভিতরে সারি, বাইরে যোগ (ONLY_FULL_GROUP_BY-তে নিরাপদ)
     *
     * @param  array<string, mixed>  $f
     */
    private static function lines(array $f): Builder
    {
        $asked = $f['group_by'] ?? null;
        $dimension = in_array($asked, self::DIMENSIONS, true) ? $asked : 'customer';
        $quote = fn (string $text): string => DB::getPdo()->quote($text);

        $q = DB::query()->fromSub(SalesReports::lineUnion($f), 'x');

        match ($dimension) {
            'product' => $q->leftJoin('inv_products as p', 'p.id', '=', 'x.product_id'),
            'brand' => $q->leftJoin('inv_products as p', 'p.id', '=', 'x.product_id')->leftJoin('mdm_brands as g', 'g.id', '=', 'p.brand_id'),
            'category' => $q->leftJoin('inv_products as p', 'p.id', '=', 'x.product_id')->leftJoin('mdm_product_categories as g', 'g.id', '=', 'p.category_id'),
            'salesperson' => $q->leftJoin('users as u', 'u.id', '=', 'x.seller_id'),
            'branch' => $q->leftJoin('branches as g', 'g.id', '=', 'x.branch_id'),
            'area', 'territory', 'point' => SalesPlace::join($q->leftJoin('customers as cu', 'cu.id', '=', 'x.customer_id')),
            'paper' => $q,
            default => $q->leftJoin('customers as cu', 'cu.id', '=', 'x.customer_id'),
        };

        $level = ['area' => Location::AREA, 'territory' => Location::TERRITORY, 'point' => Location::POINT][$dimension] ?? null;

        [$key, $label, $type, $id] = match ($dimension) {
            'product' => ['x.product_id', "CONCAT(p.code, ' - ', ".SalesPlace::named('p').')', $quote(Product::drillSourceType()), 'x.product_id'],
            'brand' => ['p.brand_id', SalesPlace::named('g'), 'NULL', 'NULL'],
            'category' => ['p.category_id', SalesPlace::named('g'), 'NULL', 'NULL'],
            'salesperson' => ['x.seller_id', 'u.name', 'NULL', 'NULL'],
            'branch' => ['x.branch_id', SalesPlace::named('g'), 'NULL', 'NULL'],
            'area', 'territory', 'point' => [SalesPlace::first((string) $level, 'id'), SalesPlace::first((string) $level, 'name'), 'NULL', 'NULL'],
            'paper' => ["CONCAT(x.paper_type, ':', x.paper_id)", 'x.document_no', 'x.paper_type', 'x.paper_id'],
            default => ['x.customer_id', SalesPlace::named('cu'), $quote(Customer::drillSourceType()), 'x.customer_id'],
        };

        $bucket = match ($f['period'] ?? null) {
            'day' => "DATE_FORMAT(x.trx_date, '%Y-%m-%d')",
            'week' => "DATE_FORMAT(x.trx_date, '%x-W%v')",
            'month' => "DATE_FORMAT(x.trx_date, '%Y-%m')",
            'year' => "DATE_FORMAT(x.trx_date, '%Y')",
            default => null,
        };

        $named = "COALESCE({$label}, ".$quote((string) __('sales::analysis.not_set')).')';

        return $q->selectRaw('x.qty, x.revenue, x.discount, x.returned, x.cost, '
            .($bucket === null ? "'' as bucket, CAST(COALESCE({$key}, 0) AS CHAR) as dim_key, {$named} as dim_label" : "{$bucket} as bucket, "
                // ⓘ সময়ের ভাগ চাবিতেও — একই গ্রাহকের প্রতি মাস আলাদা সারি
                ."CONCAT(COALESCE({$key}, 0), '|', {$bucket}) as dim_key, CONCAT({$bucket}, ' · ', {$named}) as dim_label")
            .", {$type} as source_type, {$id} as source_id");
    }
}
