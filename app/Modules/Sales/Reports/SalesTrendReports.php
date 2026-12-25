<?php

declare(strict_types=1);

namespace App\Modules\Sales\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\DocumentStatus;
use App\Modules\Sales\Metrics\SalesMetrics;
use App\Modules\Sales\Reports\Filters\SalesFilters;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিক্রির ধারা — মাস ধরে আর তিন মাস ধরে, গত বছরের একই সময়ের পাশে (মালিক, ২৩ নভেম্বর ২০২৬; রোডম্যাপ §৩, রিপোর্ট ৫;
 * অনুমোদিত নমুনা claude.ai artifact 37BW47dwWD88uuYN9AryA9 সংস্করণ ২)।
 *
 * প্রতি মাসের (বা তিন মাসের) এক সারি: বিক্রি, ফেরত, নিট বিক্রি, গত বছরের একই মাসের নিট আর তার চেয়ে কত %, আসা টাকা আর নিট বিক্রির
 * কত ভাগ আদায়। ⓘ কেবল যে মাসে কিছু আছে সে মাসের সারি — লাইভে তথ্য অক্টোবর ২০২৬ থেকে, তাই আগের মাস আর গত বছরের ঘর খালি।
 *
 * ⛔ দ্বিতীয় কোনো গণনা নয়: বিক্রি আর ফেরত এলাকা ধরে বিক্রয়ের একই সংজ্ঞায় ([[SalesMetrics::billNetSql()]], ফেরত ফেরতের দিনে); আসা
 * টাকা "টাকা আসা" রিপোর্টের একই সারি ([[MoneyInReports::rows()]]) — তাই সময় মিলিয়ে দিলে মোট ওই রিপোর্টগুলোর সমান।
 * ⓘ মাসওয়ারি বিক্রয় ([[MonthlySalesReport]]) আগের মতোই আছে — সেটা বিলের খাতা (ভ্যাট, ছাড়, বাতিলসহ); এটা তুলনার পাতা।
 */
final class SalesTrendReports
{
    public const MONTHLY = 'sales.trend_monthly';

    public const QUARTERLY = 'sales.trend_quarterly';

    /** ⭐ ডিলার ধরে মাসে — প্রতিটা ডিলারের প্রতিটা মাসের নিট বিক্রি আর আসা টাকা (মালিক, ২৪ ডিসেম্বর ২০২৬) */
    public const DEALER = 'sales.trend_dealer';

    /** ⭐ ম্যানেজার ধরে মাসে — দায়িত্বপ্রাপ্ত জনের ([[ResponsibleSql::person()]]) প্রতিটা মাসের নিট বিক্রি আর আসা টাকা */
    public const MANAGER = 'sales.trend_manager';

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::trend(self::MONTHLY, 'sales::sales_trend.title_monthly', 1));
        $engine->register(self::trend(self::QUARTERLY, 'sales::sales_trend.title_quarterly', 3));
        $engine->register(self::byParty(self::DEALER, 'dealer'));
        $engine->register(self::byParty(self::MANAGER, 'manager'));
    }

    /**
     * ⭐ ডিলার × মাস আর ম্যানেজার × মাস — মালিক, ২৪ ডিসেম্বর ২০২৬: *"মান্থ ওয়াইজ ইনফ্লো এবং সেলস রিপোর্ট, ডিলার ওয়াইজ এবং
     * ম্যানেজার ওয়াইজ, এটা কোথায় দেখবে?"*
     *
     * এক সারি = এক ডিলার (বা এক দায়িত্বপ্রাপ্ত জন) × এক মাস: নিট বিক্রি, আসা টাকা আর নিট বিক্রির কত ভাগ এল।
     *
     * ⛔ দ্বিতীয় কোনো গণনা নয়: নিট বিক্রি বিলের নিট − ফেরতের নিট, ভ্যাট বাদে ([[SalesMetrics::billNetSql()]],
     * [[SalesMetrics::returnNetSql()]] — মাস ধরে ধারার একই সংজ্ঞা); আসা টাকা "টাকা আসা"-র একই সারি ([[MoneyInReports::rows()]])।
     * তাই একই সময় আর ছাঁকনিতে সব সারির যোগ = মাস ধরে ধারার যোগ। দায়িত্বপ্রাপ্ত জন কাগজের দিনের — টাকা আসার রিপোর্টের একই নিয়ম।
     * ⓘ যে টাকার গ্রাহক জানা নেই, বা যে ডিলারের দায়িত্বে কেউ নেই — নিজের নামের সারিতে, হারায় না।
     */
    /**
     * অঙ্কের দরজা — সেই ডিলারের (বা দায়িত্বপ্রাপ্তের) সেই মাসের বিক্রি বা টাকার কাগজ; মোটের ঘরে বাছা পুরো সময়।
     *
     * @return array<string, mixed>
     */
    private static function partyDoor(string $slug, string $by): array
    {
        $who = $by === 'dealer' ? ['customer_id' => 'customer_id'] : ['salesman_id' => 'person_id'];

        return [
            'route' => 'sales.report.show',
            'params' => ['slug' => '='.$slug, 'from' => 'period_from', 'to' => 'period_to', 'branch_id' => '@branch_id', ...$who],
            'total' => ['slug' => '='.$slug, 'from' => '@from', 'to' => '@to', 'branch_id' => '@branch_id'],
            'label' => 'sales::sales_trend.drill',
        ];
    }

    private static function byParty(string $key, string $by): ReportDefinition
    {
        return new ReportDefinition(
            key: $key,
            permission: 'sales.report',
            title: 'sales::sales_trend.title_'.$by,
            filters: ['date_range', 'branch', 'customer_id', 'location_id', 'salesman_id'],
            defaultPeriod: ReportDefinition::PERIOD_FISCAL_YEAR,
            query: function (array $f) use ($by): Builder {
                $company = (int) $f['company_id'];
                [$from, $to] = [(string) $f['from'], (string) $f['to']];
                $pdo = DB::getPdo();
                $net = SalesMetrics::billNetSql('i');
                $back = SalesMetrics::returnNetSql('sr');

                $bills = DB::table('sal_invoices as i')
                    ->where('i.company_id', $company)->whereNull('i.deleted_at')
                    ->whereIn('i.status', DocumentStatus::POSTED)->whereBetween('i.trx_date', [$from, $to])
                    ->tap(ReportEngine::branchWall($f, 'i.branch_id'))->tap(ReportEngine::dealerWall($f, 'i.customer_id'))
                    ->selectRaw("i.customer_id as customer_id, i.trx_date as trx_date, {$net} as net");
                $returns = DB::table('sal_returns as sr')
                    ->where('sr.company_id', $company)->whereNull('sr.deleted_at')
                    ->whereIn('sr.status', DocumentStatus::POSTED)->whereBetween('sr.trx_date', [$from, $to])
                    ->tap(ReportEngine::branchWall($f, 'sr.branch_id'))->tap(ReportEngine::dealerWall($f, 'sr.customer_id'))
                    ->selectRaw("sr.customer_id as customer_id, sr.trx_date as trx_date, 0 - {$back} as net");

                // ⓘ বিক্রির সারিতে ডিলারের নাম আর সেদিনের দায়িত্বপ্রাপ্ত — টাকা আসার সারির একই আকারে
                $sold = DB::query()->fromSub($bills->unionAll($returns), 'b')
                    ->leftJoin('customers as cu', 'cu.id', '=', 'b.customer_id')
                    ->tap(fn (Builder $q) => SalesPlace::join($q))
                    ->when(! empty($f['location_id']), fn (Builder $q) => SalesPlace::under($q, (int) $f['location_id']))
                    ->when(! empty($f['customer_id']), fn (Builder $q) => $q->where('cu.id', (int) $f['customer_id']))
                    ->selectRaw('b.customer_id as customer_id, '.SalesPlace::named('cu').' as customer, '
                        .ResponsibleSql::person($company, 'cu.id', 'b.trx_date')." as person_id, DATE_FORMAT(b.trx_date, '%Y-%m') as month, "
                        .'b.net as net, 0 as money');
                $sold = DB::query()->fromSub($sold, 's')
                    ->when(! empty($f['salesman_id']), fn (Builder $q) => $q->where('s.person_id', (int) $f['salesman_id']))
                    ->select('s.customer_id', 's.customer', 's.person_id', 's.month', 's.net', 's.money');

                $money = MoneyInReports::rows($f)
                    ->selectRaw("m.customer_id as customer_id, m.customer as customer, m.person_id as person_id, DATE_FORMAT(m.trx_date, '%Y-%m') as month, "
                        .'0 as net, m.amount as money');

                $query = DB::query()->fromSub($sold->unionAll($money), 'x');
                $netSales = 'SUM(x.net)';
                // ⓘ সারির মাস বাছা সময়ের ভেতরে কাটা — অঙ্কে চাপলে সেই মাসের সেই অংশই খোলে
                $start = "CONCAT(x.month, '-01')";
                $figures = "GREATEST({$start}, ".$pdo->quote($from).") as period_from, LEAST(LAST_DAY({$start}), ".$pdo->quote($to).') as period_to, '
                    ."{$netSales} as net_sales, SUM(x.money) as money_in, "
                    ."CASE WHEN {$netSales} > 0 THEN ROUND(SUM(x.money) * 100 / ({$netSales}), 2) END as money_share";

                if ($by === 'dealer') {
                    $nobody = $pdo->quote((string) __('sales::sales_trend.no_dealer'));

                    return $query->groupBy('x.customer_id', 'x.month')
                        ->selectRaw("x.customer_id as customer_id, COALESCE(MIN(x.customer), {$nobody}) as party, x.month as month, {$figures}")
                        ->orderByRaw('MIN(x.customer) IS NULL, MIN(x.customer)')->orderBy('x.customer_id')->orderBy('x.month');
                }

                $nobody = $pdo->quote((string) __('sales::sales_trend.no_manager'));

                return $query->leftJoin('users as u', 'u.id', '=', 'x.person_id')
                    ->groupBy('x.person_id', 'x.month')
                    ->selectRaw("x.person_id as person_id, COALESCE(MIN(u.name), {$nobody}) as party, x.month as month, {$figures}")
                    ->orderByRaw('MIN(u.name) IS NULL, MIN(u.name)')->orderBy('x.person_id')->orderBy('x.month');
            },
            columns: [
                ['key' => 'party', 'label' => 'sales::sales_trend.'.$by],
                ['key' => 'month', 'label' => 'sales::sales_trend.month', 'width' => '7rem'],
                ['key' => 'net_sales', 'label' => 'sales::area_sales.net_sales', 'type' => ReportColumn::MONEY,
                    'drill' => self::partyDoor('area-sales-customer', $by)],
                ['key' => 'money_in', 'label' => 'sales::sales_trend.money_in', 'type' => ReportColumn::MONEY,
                    'drill' => self::partyDoor(MoneyInReports::SLUG[MoneyInReports::PAPERS], $by)],
                ['key' => 'money_share', 'label' => 'sales::sales_trend.money_share', 'type' => ReportColumn::PERCENT,
                    'ratio' => ['money_in', 'net_sales'], 'width' => '8rem'],
            ],
        );
    }

    /** সময়ের ভাগের প্রথম দিন, `Y-m-01` — মাস, বা তিন মাসের ভাগ (জানুয়ারি, এপ্রিল, জুলাই, অক্টোবর থেকে) */
    private static function start(string $date, int $months): string
    {
        return $months === 1
            ? "DATE_FORMAT({$date}, '%Y-%m-01')"
            : "CONCAT(YEAR({$date}), '-', LPAD((QUARTER({$date}) - 1) * 3 + 1, 2, '0'), '-01')";
    }

    private static function trend(string $key, string $title, int $months): ReportDefinition
    {
        $door = fn (string $slug, string $from, string $to): array => [
            'route' => 'sales.report.show',
            'params' => ['slug' => '='.$slug, 'from' => $from, 'to' => $to, 'branch_id' => '@branch_id'],
            'total' => ['slug' => '='.$slug, 'from' => '@from', 'to' => '@to', 'branch_id' => '@branch_id'],
            'label' => 'sales::sales_trend.drill',
        ];
        $sales = $door(AreaSalesReports::levelSlug('area'), 'period_from', 'period_to');

        return new ReportDefinition(
            key: $key,
            permission: 'sales.report',
            title: $title,
            filters: ['date_range', 'branch', 'customer_id', 'location_id', 'salesman_id'],
            // ⓘ খুললেই চলতি অর্থবছর — "এই মাস"-এ একটাই সারি আসত, ধারা দেখা যেত না
            defaultPeriod: ReportDefinition::PERIOD_FISCAL_YEAR,
            query: function (array $f) use ($months): Builder {
                $company = (int) $f['company_id'];
                [$from, $to] = [(string) $f['from'], (string) $f['to']];
                $lastFrom = Carbon::parse($from)->subYear()->toDateString();
                $lastTo = Carbon::parse($to)->subYear()->toDateString();
                $pdo = DB::getPdo();

                $bills = fn (string $a, string $b): Builder => DB::table('sal_invoices as i')
                    ->where('i.company_id', $company)->whereNull('i.deleted_at')
                    ->whereIn('i.status', DocumentStatus::POSTED)->whereBetween('i.trx_date', [$a, $b])
                    ->tap(ReportEngine::branchWall($f, 'i.branch_id'))->tap(ReportEngine::dealerWall($f, 'i.customer_id'))->tap(fn ($q) => SalesFilters::who($q, $f, 'i.customer_id'));
                $returns = fn (string $a, string $b): Builder => DB::table('sal_returns as sr')
                    ->where('sr.company_id', $company)->whereNull('sr.deleted_at')
                    ->whereIn('sr.status', DocumentStatus::POSTED)->whereBetween('sr.trx_date', [$a, $b])
                    ->tap(ReportEngine::branchWall($f, 'sr.branch_id'))->tap(ReportEngine::dealerWall($f, 'sr.customer_id'))->tap(fn ($q) => SalesFilters::who($q, $f, 'sr.customer_id'));
                $net = SalesMetrics::billNetSql('i');
                $back = SalesMetrics::returnNetSql('sr');
                // ⓘ গত বছরের সারি এক বছর এগিয়ে এ বছরের একই ভাগে বসে
                $nextYear = fn (string $column): string => "DATE_ADD({$column}, INTERVAL 1 YEAR)";

                $union = $bills($from, $to)->selectRaw(self::start('i.trx_date', $months)." as start, {$net} as sold, 0 as returned, 0 as last_year, 0 as money")
                    ->unionAll($returns($from, $to)->selectRaw(self::start('sr.trx_date', $months)." as start, 0 as sold, {$back} as returned, 0 as last_year, 0 as money"))
                    ->unionAll($bills($lastFrom, $lastTo)->selectRaw(self::start($nextYear('i.trx_date'), $months)." as start, 0 as sold, 0 as returned, {$net} as last_year, 0 as money"))
                    ->unionAll($returns($lastFrom, $lastTo)->selectRaw(self::start($nextYear('sr.trx_date'), $months)." as start, 0 as sold, 0 as returned, 0 - {$back} as last_year, 0 as money"))
                    ->unionAll(MoneyInReports::rows($f)->selectRaw(self::start('m.trx_date', $months).' as start, 0 as sold, 0 as returned, 0 as last_year, m.amount as money'));

                $end = 'LAST_DAY(DATE_ADD(x.start, INTERVAL '.($months - 1).' MONTH))';
                $label = $months === 1 ? "DATE_FORMAT(x.start, '%Y-%m')" : "CONCAT(YEAR(x.start), ' Q', QUARTER(x.start))";
                $sold = 'SUM(x.sold) - SUM(x.returned)';

                return DB::query()->fromSub($union, 'x')
                    ->groupBy('x.start')
                    // ⓘ সারির সময় বাছা সময়ের ভেতরে কাটা — আধা মাস বাছলে অঙ্কে চাপলেও সেই আধা মাসই খোলে
                    ->selectRaw("{$label} as period, GREATEST(x.start, ".$pdo->quote($from).") as period_from, LEAST({$end}, ".$pdo->quote($to).') as period_to, '
                        .'SUM(x.sold) as sales, SUM(x.returned) as returns, '.$sold.' as net_sales, SUM(x.last_year) as ly_net, '
                        ."CASE WHEN SUM(x.last_year) > 0 THEN ROUND(({$sold} - SUM(x.last_year)) * 100 / SUM(x.last_year), 2) END as ly_net_change, "
                        ."SUM(x.money) as money_in, CASE WHEN {$sold} > 0 THEN ROUND(SUM(x.money) * 100 / ({$sold}), 2) END as money_share")
                    ->orderBy('x.start');
            },
            columns: [
                ['key' => 'period', 'label' => $months === 1 ? 'sales::sales_trend.month' : 'sales::sales_trend.quarter', 'width' => '8rem'],
                ['key' => 'sales', 'label' => 'sales::area_sales.sales', 'type' => ReportColumn::MONEY, 'drill' => $sales],
                ['key' => 'returns', 'label' => 'sales::area_sales.returns', 'type' => ReportColumn::MONEY, 'drill' => $sales],
                ['key' => 'net_sales', 'label' => 'sales::area_sales.net_sales', 'type' => ReportColumn::MONEY, 'drill' => $sales],
                // ⓘ গত বছরের অঙ্কের উৎস পণ্য বা গ্রাহক ধরে একই পাতায় দেখা যায় না (সারি এক বছর সরানো) — এলাকার পাতা খোলে, সময়টা পাঠক পিছিয়ে নেন
                ['key' => 'ly_net', 'label' => 'sales::area_sales.ly_net', 'type' => ReportColumn::MONEY, 'drill' => $sales],
                ['key' => 'ly_net_change', 'label' => 'sales::area_sales.ly_net_change', 'type' => ReportColumn::PERCENT,
                    'ratio' => ['net_sales', 'ly_net', 'change'], 'width' => '7rem'],
                ['key' => 'money_in', 'label' => 'sales::sales_trend.money_in', 'type' => ReportColumn::MONEY,
                    'drill' => $door(MoneyInReports::SLUG[MoneyInReports::DAY], 'period_from', 'period_to')],
                ['key' => 'money_share', 'label' => 'sales::sales_trend.money_share', 'type' => ReportColumn::PERCENT,
                    'ratio' => ['money_in', 'net_sales'], 'width' => '8rem'],
            ],
            chart: ['type' => 'pair', 'label' => 'period', 'series' => ['net_sales', 'ly_net', 'money_in'], 'title' => 'sales::sales_trend.chart'],
        );
    }
}
