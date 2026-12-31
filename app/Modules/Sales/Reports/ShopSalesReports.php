<?php

declare(strict_types=1);

namespace App\Modules\Sales\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\TradeIn;
use App\Modules\Sales\Reports\Filters\SalesFilters;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ দোকানের বিক্রির রিপোর্ট — রিটেইলের তালিকায় যেগুলো "আসছে" লেখা ছিল (মালিক, ৩১ ডিসেম্বর ২০২৬: *"লাইভে কোনো পর্দা এখনো কামিং সুন কিনা"*)।
 *
 * ⛔ দ্বিতীয় কোনো গণনা নয়: বিক্রি, ফেরত আর খরচ সবসময় [[SalesReports::lineUnion()]]-এর সারি থেকে — ভ্যাট বাদ, বিলের ছাড় ভাগসহ, ফেরত
 *   নিজের তারিখে, শাখা আর ডিলারের দেয়ালসহ। তাই এখানকার মোট পণ্য ধরে রিপোর্টের মোটের সমান।
 * ⓘ ঘণ্টা আর বার = কাগজটা যখন লেখা হয়েছে (`created_at`); তারিখের ছাঁকনি কাগজের নিজের তারিখে (`trx_date`)।
 * ⓘ ক্যাশিয়ার = কাগজ যিনি লিখেছেন (`created_by`); বিক্রয়কর্মী নন ([[SalespersonReports]])।
 */
final class ShopSalesReports
{
    public const CATEGORY = 'sales.shop_by_category';

    public const HOUR = 'sales.shop_by_hour';

    public const WEEKDAY_HOUR = 'sales.shop_weekday_hour';

    public const BILL_PROFIT = 'sales.shop_bill_profit';

    public const CASHIER_PROFIT = 'sales.shop_cashier_profit';

    public const PRICE_EFFECT = 'sales.shop_price_effect';

    public const EXCHANGE = 'sales.shop_exchange';

    /** বাংলাদেশের সপ্তাহ শনিবারে শুরু — মান MySQL `DAYOFWEEK` (1 = রবিবার) */
    public const WEEK = ['d7', 'd1', 'd2', 'd3', 'd4', 'd5', 'd6'];

    /** দাম বদলের আগে আর পরে কত দিন মাপা হয় */
    public const EFFECT_DAYS = 30;

    private const COST = 'sales.cost.view';

    private const NET = 'SUM(p.sold) - SUM(p.returned)';

    public static function registerAll(ReportEngine $engine): void
    {
        foreach ([self::byCategory(), self::byHour(), self::weekdayHour(), self::billProfit(), self::cashierProfit(), self::priceEffect(), self::exchange()] as $report) {
            $engine->register($report);
        }
    }

    /** @return array<string, string>  h00…h23 => "09:00 – 10:00" */
    private static function hours(): array
    {
        $out = [];
        foreach (range(0, 23) as $h) {
            $out[sprintf('h%02d', $h)] = sprintf('%02d:00 – %02d:00', $h, ($h + 1) % 24);
        }

        return $out;
    }

    /** @return array<string, string> */
    private static function days(): array
    {
        return array_combine(self::WEEK, array_map(fn (string $d): string => 'sales::shop_report.day_'.$d, self::WEEK));
    }

    /**
     * একটা কাগজ একটা সারি — বিল বা ফেরত, কখন আর কে লিখেছেন সহ।
     *
     * @param  array<string, mixed>  $f
     */
    private static function papers(array $f): Builder
    {
        $quote = fn (string $text): string => DB::getPdo()->quote($text);
        $lines = DB::query()->fromSub(SalesReports::lineUnion($f), 'x')
            ->groupBy('x.paper_type', 'x.paper_id')
            ->selectRaw('x.paper_type, x.paper_id, MAX(x.document_no) as document_no, MAX(x.trx_date) as trx_date, MAX(x.customer_id) as customer_id, '
                .'SUM(x.revenue) as sold, SUM(x.returned) as returned, SUM(x.cost) as cost');
        $named = DB::query()->fromSub($lines, 'g')
            ->leftJoin('sal_invoices as bi', fn ($j) => $j->on('bi.id', '=', 'g.paper_id')->whereRaw('g.paper_type = '.$quote(SalesInvoice::drillSourceType())))
            ->leftJoin('sal_returns as br', fn ($j) => $j->on('br.id', '=', 'g.paper_id')->whereRaw('g.paper_type = '.$quote(SalesReturn::drillSourceType())))
            ->selectRaw('g.*, CASE WHEN bi.id IS NULL THEN 0 ELSE 1 END as is_bill, COALESCE(bi.created_at, br.created_at) as made_at, '
                .'COALESCE(bi.created_by, br.created_by) as biller_id, HOUR(COALESCE(bi.created_at, br.created_at)) as at_hour, '
                .'DAYOFWEEK(COALESCE(bi.created_at, br.created_at)) as at_day');

        $hour = array_key_exists((string) ($f['hour'] ?? ''), self::hours()) ? (int) substr((string) $f['hour'], 1) : null;
        $day = in_array($f['weekday'] ?? null, self::WEEK, true) ? (int) substr((string) $f['weekday'], 1) : null;

        return DB::query()->fromSub($named, 'p')
            ->when($hour !== null, fn (Builder $q) => $q->where('p.at_hour', $hour))
            ->when($day !== null, fn (Builder $q) => $q->where('p.at_day', $day))
            ->when(! empty($f['biller_id']), fn (Builder $q) => $q->where('p.biller_id', (int) $f['biller_id']));
    }

    /**
     * বিল ধরে লাভের পাতা — একই সময় আর ছাঁকনিসহ; সারির নিজের ভাগ `$row`-এ।
     *
     * @param  array<string, string>  $row
     * @return array<string, mixed>
     */
    private static function bills(array $row): array
    {
        $asked = ['from' => '@from', 'to' => '@to', 'branch_id' => '@branch_id', 'customer_id' => '@customer_id', 'location_id' => '@location_id',
            'salesman_id' => '@salesman_id', 'hour' => '@hour', 'weekday' => '@weekday', 'biller_id' => '@biller_id'];

        return [
            'route' => 'sales.report.show',
            'params' => ['slug' => '=bill-profit', ...$asked, ...$row],
            'total' => ['slug' => '=bill-profit', ...$asked],
            'label' => 'sales::shop_report.drill_bills',
        ];
    }

    /**
     * বিক্রি, ফেরত, নিট, খরচ, লাভ আর মার্জিন — শেষ তিনটা এক চাবির পেছনে, নইলে একটা থেকে বাকিটা বেরোয়।
     *
     * @param  array<string, mixed>  $drill
     * @return list<array<string, mixed>>
     */
    private static function figures(array $drill): array
    {
        $money = fn (string $key, string $label, array $more = []): array => ['key' => $key, 'label' => $label, 'type' => ReportColumn::MONEY, 'drill' => $drill, ...$more];

        return [
            $money('sold', 'sales::shop_report.sold'),
            $money('returned', 'sales::field.returned_net'),
            $money('net_sales', 'sales::field.net_sales'),
            $money('cost', 'sales::field.cost', ['permission' => self::COST]),
            $money('gross_profit', 'sales::field.gross_profit', ['permission' => self::COST]),
            ['key' => 'margin_percent', 'label' => 'sales::field.margin_percent', 'permission' => self::COST],
        ];
    }

    /** SQL: [[figures()]]-এর ঘরগুলো — `p`-এর উপর যোগ */
    private static function sums(string $sold = 'p.sold', string $returned = 'p.returned', string $cost = 'p.cost'): string
    {
        $net = "SUM({$sold}) - SUM({$returned})";

        return "SUM({$sold}) as sold, SUM({$returned}) as returned, {$net} as net_sales, SUM({$cost}) as cost, {$net} - SUM({$cost}) as gross_profit, "
            ."CASE WHEN {$net} = 0 THEN 0 ELSE ROUND(({$net} - SUM({$cost})) * 100 / ({$net}), 2) END as margin_percent";
    }

    private static function byCategory(): ReportDefinition
    {
        $products = ['from' => '@from', 'to' => '@to', 'branch_id' => '@branch_id', 'customer_id' => '@customer_id', 'location_id' => '@location_id',
            'salesman_id' => '@salesman_id', 'brand_id' => '@brand_id'];

        return new ReportDefinition(
            key: self::CATEGORY,
            permission: 'sales.report',
            title: 'sales::shop_report.category_title',
            filters: ['date_range', 'branch', ...SalesFilters::WHO, 'brand_id', 'category_id'],
            groupBy: 'category_id',
            rankBy: 'net_sales',
            query: fn (array $f): Builder => DB::query()->fromSub(SalesReports::lineUnion($f), 'x')
                ->leftJoin('inv_products as pr', 'pr.id', '=', 'x.product_id')
                ->leftJoin('mdm_product_categories as c', 'c.id', '=', 'pr.category_id')
                ->groupBy('pr.category_id')
                ->orderByRaw('SUM(x.revenue) - SUM(x.returned) DESC')->orderBy('pr.category_id')
                ->selectRaw('pr.category_id as category_id, MAX(COALESCE('.SalesPlace::named('c').', '
                    .DB::getPdo()->quote((string) __('sales::analysis.not_set')).')) as category, COUNT(DISTINCT x.product_id) as product_count, SUM(x.qty) as qty, '
                    .self::sums('x.revenue', 'x.returned', 'x.cost')),
            columns: [
                ['key' => 'category', 'label' => 'sales::shop_report.category'],
                ['key' => 'product_count', 'label' => 'sales::field.product_count', 'type' => ReportColumn::QUANTITY],
                ['key' => 'qty', 'label' => 'sales::field.quantity', 'type' => ReportColumn::QUANTITY],
                ...self::figures([
                    'route' => 'sales.report.show',
                    'params' => ['slug' => '=by-product', ...$products, 'category_id' => 'category_id'],
                    'total' => ['slug' => '=by-product', ...$products, 'category_id' => '@category_id'],
                    'label' => 'sales::shop_report.drill_products',
                ]),
            ],
            chart: ['type' => 'bars', 'label' => 'category', 'series' => ['net_sales'], 'title' => 'sales::shop_report.category_title'],
        );
    }

    private static function byHour(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::HOUR,
            permission: 'sales.report',
            title: 'sales::shop_report.hour_title',
            filters: ['date_range', 'branch', ...SalesFilters::WHO, 'biller_id', 'weekday'],
            choices: ['weekday' => self::days()],
            groupBy: 'hour_key',
            query: fn (array $f): Builder => self::papers($f)
                ->groupBy('p.at_hour')
                ->orderBy('p.at_hour')
                ->selectRaw("CONCAT('h', LPAD(p.at_hour, 2, '0')) as hour_key, "
                    ."CONCAT(LPAD(p.at_hour, 2, '0'), ':00 – ', LPAD(MOD(p.at_hour + 1, 24), 2, '0'), ':00') as hour_label, "
                    .'SUM(p.is_bill) as bills, '.self::sums()),
            columns: [
                ['key' => 'hour_label', 'label' => 'sales::shop_report.hour'],
                ['key' => 'bills', 'label' => 'sales::shop_report.bills', 'type' => ReportColumn::QUANTITY],
                ...self::figures(self::bills(['hour' => 'hour_key'])),
            ],
            chart: ['type' => 'bars', 'label' => 'hour_label', 'series' => ['net_sales'], 'title' => 'sales::shop_report.hour_title'],
        );
    }

    private static function weekdayHour(): ReportDefinition
    {
        $cells = array_map(fn (string $d): array => ['key' => $d, 'label' => 'sales::shop_report.day_'.$d, 'type' => ReportColumn::MONEY,
            'drill' => self::bills(['hour' => 'hour_key', 'weekday' => '='.$d])], self::WEEK);
        // ⓘ কলামের মোটে ঘণ্টা নেই, কেবল বার
        $cells = array_map(function (array $c): array {
            $c['drill']['total']['weekday'] = '='.$c['key'];

            return $c;
        }, $cells);

        return new ReportDefinition(
            key: self::WEEKDAY_HOUR,
            permission: 'sales.report',
            title: 'sales::shop_report.weekday_title',
            filters: ['date_range', 'branch', ...SalesFilters::WHO, 'biller_id'],
            groupBy: 'hour_key',
            query: fn (array $f): Builder => self::papers($f)
                ->groupBy('p.at_hour')
                ->orderBy('p.at_hour')
                ->selectRaw("CONCAT('h', LPAD(p.at_hour, 2, '0')) as hour_key, "
                    ."CONCAT(LPAD(p.at_hour, 2, '0'), ':00 – ', LPAD(MOD(p.at_hour + 1, 24), 2, '0'), ':00') as hour_label, "
                    .implode(', ', array_map(fn (string $d): string => 'SUM(CASE WHEN p.at_day = '.substr($d, 1)." THEN p.sold - p.returned ELSE 0 END) as {$d}", self::WEEK))
                    .', '.self::NET.' as net_sales'),
            columns: [
                ['key' => 'hour_label', 'label' => 'sales::shop_report.hour'],
                ...$cells,
                ['key' => 'net_sales', 'label' => 'sales::field.net_sales', 'type' => ReportColumn::MONEY, 'drill' => self::bills(['hour' => 'hour_key'])],
            ],
        );
    }

    private static function billProfit(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::BILL_PROFIT,
            permission: 'sales.report',
            title: 'sales::shop_report.bill_title',
            filters: ['date_range', 'branch', ...SalesFilters::WHO, 'biller_id', 'hour', 'weekday'],
            choices: ['hour' => self::hours(), 'weekday' => self::days()],
            rankBy: 'gross_profit',
            query: fn (array $f): Builder => self::papers($f)
                ->leftJoin('customers as cu', 'cu.id', '=', 'p.customer_id')
                ->leftJoin('users as u', 'u.id', '=', 'p.biller_id')
                ->orderByDesc('p.trx_date')->orderByDesc('p.made_at')->orderByDesc('p.paper_id')
                ->selectRaw('p.trx_date, p.document_no, p.paper_type as source_type, p.paper_id as source_id, '.SalesPlace::named('cu').' as customer, '
                    .'COALESCE(u.name, '.DB::getPdo()->quote((string) __('sales::biller_report.unknown')).') as biller, '
                    .'p.sold, p.returned, p.sold - p.returned as net_sales, p.cost, p.sold - p.returned - p.cost as gross_profit, '
                    .'CASE WHEN p.sold - p.returned = 0 THEN 0 ELSE ROUND((p.sold - p.returned - p.cost) * 100 / (p.sold - p.returned), 2) END as margin_percent'),
            columns: [
                ['key' => 'trx_date', 'label' => 'sales::field.date', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'document_no', 'label' => 'sales::field.document_no', 'type' => ReportColumn::DOCUMENT, 'source_type' => 'source_type', 'source_id' => 'source_id'],
                ['key' => 'customer', 'label' => 'sales::field.customer'],
                ['key' => 'biller', 'label' => 'sales::biller_report.biller'],
                ...self::figures(['source' => ['type' => 'source_type', 'id' => 'source_id']]),
            ],
        );
    }

    private static function cashierProfit(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::CASHIER_PROFIT,
            permission: 'sales.report',
            title: 'sales::shop_report.cashier_title',
            filters: ['date_range', 'branch', ...SalesFilters::WHO, 'biller_id'],
            groupBy: 'biller_id',
            rankBy: 'net_sales',
            query: fn (array $f): Builder => self::papers($f)
                ->leftJoin('users as u', 'u.id', '=', 'p.biller_id')
                ->groupBy('p.biller_id')
                ->orderByRaw(self::NET.' DESC')->orderBy('p.biller_id')
                ->selectRaw('p.biller_id as biller_id, MAX(COALESCE(u.name, '.DB::getPdo()->quote((string) __('sales::biller_report.unknown')).')) as biller, '
                    .'SUM(p.is_bill) as bills, '.self::sums()),
            columns: [
                ['key' => 'biller', 'label' => 'sales::shop_report.cashier'],
                ['key' => 'bills', 'label' => 'sales::shop_report.bills', 'type' => ReportColumn::QUANTITY],
                ...self::figures(self::bills(['biller_id' => 'biller_id'])),
            ],
            chart: ['type' => 'bars', 'label' => 'biller', 'series' => ['net_sales'], 'title' => 'sales::shop_report.cashier_title'],
        );
    }

    /**
     * দাম বদলের প্রভাব — বদলের আগের ৩০ দিন আর পরের (সর্বোচ্চ) ৩০ দিন, দিনে গড়ে।
     *
     * ⓘ সারি = দাম বদলের কাগজের একটা পণ্য, যেদিন দামটা সত্যিই বসেছে (`applied_at`); তারিখের ছাঁকনিও ঐ দিনে। পরের দিন আজ পর্যন্ত গোনা।
     */
    private static function priceEffect(): ReportDefinition
    {
        $open = ['source' => ['type' => 'source_type', 'id' => 'source_id']];
        $money = fn (string $key, array $more = []): array => ['key' => $key, 'label' => 'sales::shop_report.'.$key, 'type' => ReportColumn::MONEY, 'total' => false, 'drill' => $open, ...$more];

        return new ReportDefinition(
            key: self::PRICE_EFFECT,
            permission: 'sales.report',
            title: 'sales::shop_report.price_title',
            filters: ['date_range', 'branch', ...SalesFilters::WHO, ...SalesFilters::WHAT],
            splitByBranch: false,
            query: function (array $f): Builder {
                $n = self::EFFECT_DAYS;
                $today = Carbon::today();
                $quote = fn (string $text): string => DB::getPdo()->quote($text);
                $last = Carbon::parse((string) $f['to'])->addDays($n);

                $changes = DB::table('sal_price_change_lines as l')
                    ->join('sal_price_changes as c', 'c.id', '=', 'l.price_change_id')
                    ->where('l.company_id', $f['company_id'])->where('c.company_id', $f['company_id'])
                    ->where('l.status', 'applied')
                    ->whereBetween('c.applied_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])
                    ->tap(fn ($q) => SalesFilters::what($q, $f, 'l.product_id'))
                    ->selectRaw('l.id as line_id, l.product_id, c.document_no, DATE(c.applied_at) as changed_on, l.old_price, l.new_price');

                $sales = DB::query()->fromSub(SalesReports::lineUnion([...$f,
                    'from' => Carbon::parse((string) $f['from'])->subDays($n)->toDateString(),
                    'to' => ($last->greaterThan($today) ? $today : $last)->toDateString()]), 'x')
                    ->groupBy('x.product_id', 'x.trx_date')
                    ->selectRaw('x.product_id, x.trx_date, SUM(x.qty) as qty, SUM(x.revenue) - SUM(x.returned) as net, SUM(x.cost) as cost');

                $sum = fn (string $what, string $side): string => "COALESCE(SUM(CASE WHEN s.trx_date {$side} ch.changed_on THEN {$what} ELSE 0 END), 0)";
                $days = 'GREATEST(LEAST('.$n.', DATEDIFF('.$quote($today->toDateString()).', ch.changed_on) + 1), 1)';

                $measured = DB::query()->fromSub($changes, 'ch')
                    ->leftJoinSub($sales, 's', fn ($j) => $j->on('s.product_id', '=', 'ch.product_id')
                        ->whereRaw("s.trx_date >= DATE_SUB(ch.changed_on, INTERVAL {$n} DAY) AND s.trx_date < DATE_ADD(ch.changed_on, INTERVAL {$n} DAY)"))
                    ->groupBy('ch.line_id', 'ch.product_id', 'ch.document_no', 'ch.changed_on', 'ch.old_price', 'ch.new_price')
                    ->selectRaw("ch.*, {$days} as days_after, "
                        .$sum('s.qty', '<')." / {$n} as qty_before, ".$sum('s.qty', '>=')." / {$days} as qty_after, "
                        .$sum('s.net', '<')." / {$n} as sales_before, ".$sum('s.net', '>=')." / {$days} as sales_after, "
                        .$sum('s.net - s.cost', '<')." / {$n} as profit_before, ".$sum('s.net - s.cost', '>=')." / {$days} as profit_after");

                return DB::query()->fromSub($measured, 'm')
                    ->join('inv_products as p', 'p.id', '=', 'm.product_id')
                    ->orderByDesc('m.changed_on')->orderBy('m.line_id')
                    ->selectRaw('m.changed_on, m.document_no, CONCAT(p.code, \' - \', '.SalesPlace::named('p').') as product, '
                        .$quote(Product::drillSourceType()).' as source_type, m.product_id as source_id, m.old_price, m.new_price, '
                        .'CASE WHEN m.old_price > 0 THEN ROUND((m.new_price - m.old_price) * 100 / m.old_price, 2) END as price_change, m.days_after, '
                        .'ROUND(m.qty_before, 2) as qty_before, ROUND(m.qty_after, 2) as qty_after, '
                        .'CASE WHEN m.qty_before > 0 THEN ROUND((m.qty_after - m.qty_before) * 100 / m.qty_before, 2) END as qty_growth, '
                        .'ROUND(m.sales_before, 2) as sales_before, ROUND(m.sales_after, 2) as sales_after, '
                        .'ROUND(m.profit_before, 2) as profit_before, ROUND(m.profit_after, 2) as profit_after');
            },
            columns: [
                ['key' => 'changed_on', 'label' => 'sales::shop_report.changed_on', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'document_no', 'label' => 'sales::price_change.doc'],
                ['key' => 'product', 'label' => 'sales::field.product', 'type' => ReportColumn::DOCUMENT, 'source_type' => 'source_type', 'source_id' => 'source_id'],
                $money('old_price'),
                $money('new_price'),
                ['key' => 'price_change', 'label' => 'sales::shop_report.price_change', 'type' => ReportColumn::PERCENT],
                ['key' => 'days_after', 'label' => 'sales::shop_report.days_after', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'qty_before', 'label' => 'sales::shop_report.qty_before', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'qty_after', 'label' => 'sales::shop_report.qty_after', 'type' => ReportColumn::QUANTITY, 'total' => false],
                ['key' => 'qty_growth', 'label' => 'sales::shop_report.qty_change', 'type' => ReportColumn::PERCENT],
                $money('sales_before'),
                $money('sales_after'),
                $money('profit_before', ['permission' => self::COST]),
                $money('profit_after', ['permission' => self::COST]),
            ],
        );
    }

    /** এক্সচেঞ্জ (বিলে খরচ) আর বাইব্যাক (টাকা দিয়ে কেনা) — বাতিল আর অনুমোদনের অপেক্ষার কাগজ নয়, ওগুলোয় ফোন হাতবদল হয়নি */
    private static function exchange(): ReportDefinition
    {
        $kinds = [TradeIn::KIND_TRADE_IN => 'sales::shop_report.kind_trade_in', TradeIn::KIND_BUY_BACK => 'sales::shop_report.kind_buy_back'];

        return new ReportDefinition(
            key: self::EXCHANGE,
            permission: 'sales.report',
            title: 'sales::shop_report.exchange_title',
            filters: ['date_range', 'branch', ...SalesFilters::WHO, 'trade_kind'],
            choices: ['trade_kind' => $kinds],
            rankBy: 'price',
            query: function (array $f) use ($kinds): Builder {
                $quote = fn (string $text): string => DB::getPdo()->quote($text);
                $kind = isset($kinds[(string) ($f['trade_kind'] ?? '')]) ? (string) $f['trade_kind'] : null;

                return DB::table('sal_trade_ins as t')
                    ->join('customers as cu', 'cu.id', '=', 't.customer_id')
                    ->join('inv_products as p', 'p.id', '=', 't.model_product_id')
                    ->leftJoin('inv_used_grades as g', 'g.id', '=', 't.grade_id')
                    ->leftJoin('inv_serial_numbers as s', 's.id', '=', 't.serial_number_id')
                    ->leftJoin('sal_invoices as i', 'i.id', '=', 't.sales_invoice_id')
                    ->where('t.company_id', $f['company_id'])
                    ->whereNull('t.deleted_at')
                    ->whereIn('t.status', [TradeIn::SPENT, TradeIn::DONE])
                    ->whereBetween('t.trx_date', [$f['from'], $f['to']])
                    ->tap(ReportEngine::branchWall($f, 't.branch_id'))
                    ->tap(ReportEngine::dealerWall($f, 't.customer_id'))
                    ->tap(fn ($q) => SalesFilters::who($q, $f, 't.customer_id'))
                    ->when($kind !== null, fn ($q) => $q->where('t.kind', $kind))
                    ->orderByDesc('t.trx_date')->orderByDesc('t.id')
                    ->selectRaw('t.trx_date, t.document_no, '.$quote(TradeIn::drillSourceType()).' as source_type, t.id as source_id, '
                        .'CASE WHEN t.kind = '.$quote(TradeIn::KIND_BUY_BACK).' THEN '.$quote((string) __($kinds[TradeIn::KIND_BUY_BACK]))
                        .' ELSE '.$quote((string) __($kinds[TradeIn::KIND_TRADE_IN])).' END as kind_name, '
                        .SalesPlace::named('cu').' as customer, '.SalesPlace::named('p').' as model, s.serial_no as serial_no, '
                        .SalesPlace::named('g').' as grade, i.document_no as bill_no, t.price as price');
            },
            columns: [
                ['key' => 'trx_date', 'label' => 'sales::field.date', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'document_no', 'label' => 'sales::field.document_no', 'type' => ReportColumn::DOCUMENT, 'source_type' => 'source_type', 'source_id' => 'source_id'],
                ['key' => 'kind_name', 'label' => 'core.report.choice.trade_kind'],
                ['key' => 'customer', 'label' => 'sales::field.customer'],
                ['key' => 'model', 'label' => 'sales::shop_report.model'],
                ['key' => 'serial_no', 'label' => 'sales::shop_report.serial'],
                ['key' => 'grade', 'label' => 'sales::shop_report.grade'],
                ['key' => 'bill_no', 'label' => 'sales::shop_report.on_bill'],
                ['key' => 'price', 'label' => 'sales::shop_report.trade_price', 'type' => ReportColumn::MONEY, 'drill' => ['source' => ['type' => 'source_type', 'id' => 'source_id']]],
            ],
        );
    }
}
