<?php

declare(strict_types=1);

namespace App\Modules\Sales\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\DocumentStatus;
use App\Modules\Sales\Metrics\SalesMetrics;
use App\Modules\Sales\Models\InvoiceExtra;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ খুচরা বনাম পাইকারি — বিক্রি আর মুনাফা আলাদা (গভীর অডিট, ২১ ডিসেম্বর ২০২৬: একই আয়ের খাতে দুটো মিশে থাকত, পাইকারির পাতলা
 *   মার্জিন খুচরার লাভে ঢাকা পড়ত)।
 *
 * ⓘ বিলের ধরন কাউন্টারের নিজের দাগ থেকে (`sal_invoice_extras.sale_kind`, [[InvoiceExtra::WHOLESALE]]); দাগ না থাকলে খুচরা।
 * ⓘ হিসাবের নিয়ম [[SalesReports::byCustomer()]]-এর একই — খাতায় বসা বিল, নিট (ভ্যাট আর বিলে যোগ করা ভাড়া বাদ), ফেরত নিজের তারিখে
 *   আর মূল বিলের ধরনে; মুনাফা = নিট − মালের খরচ, ফেরতে উল্টো। মুনাফার ঘর খরচ দেখার চাবির পেছনে।
 */
final class SaleKindReports
{
    public const KEY = 'sales.by_sale_kind';

    /** ⓘ অঙ্কে চাপলে সেই ধরনের বিলগুলো, একই দিনের পরিসরে — কাউন্টারের রসিদের খাতা ([[RetailBooksController::receipts()]]) */
    private const BILLS = ['route' => 'pos.receipts', 'params' => ['kind' => 'sale_kind', 'from' => '@from', 'to' => '@to']];

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::bySaleKind());
    }

    public static function bySaleKind(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::KEY,
            title: 'sales::sale_kind.report_title',
            filters: ['date_range', 'branch'],
            groupBy: 'sale_kind',
            rankBy: 'net_sales',
            permission: 'sales.report',
            query: fn (array $f) => DB::query()->fromSub(self::bills($f)->unionAll(self::returns($f)), 'x')
                ->groupBy('x.sale_kind')
                ->orderByRaw('SUM(x.sold) - SUM(x.returned) desc')
                ->select([
                    'x.sale_kind',
                    self::kindName(),
                    DB::raw('SUM(x.n) as invoice_count'),
                    DB::raw('SUM(x.sold) as sold'),
                    DB::raw('SUM(x.returned) as returned'),
                    DB::raw('SUM(x.sold) - SUM(x.returned) as net_sales'),
                    DB::raw('SUM(x.profit) as gross_profit'),
                ]),
            columns: [
                ['key' => 'kind_name', 'label' => 'sales::sale_kind.kind'],
                ['key' => 'invoice_count', 'label' => 'sales::field.invoice_count'],
                ['key' => 'sold', 'label' => 'sales::sale_kind.sold', 'type' => ReportColumn::MONEY, 'drill' => self::BILLS],
                ['key' => 'returned', 'label' => 'sales::field.returned_net', 'type' => ReportColumn::MONEY, 'drill' => self::BILLS],
                ['key' => 'net_sales', 'label' => 'sales::field.net_sales', 'type' => ReportColumn::MONEY, 'drill' => self::BILLS],
                ['key' => 'gross_profit', 'label' => 'sales::field.gross_profit', 'type' => ReportColumn::MONEY, 'permission' => 'sales.cost.view', 'drill' => self::BILLS],
            ],
        );
    }

    /** ধরনের নাম — ড্রাইভারকে দিয়ে উদ্ধৃতি ([[SalesChannelReports::channelName()]]-এর একই কারণ) */
    private static function kindName(): \Illuminate\Database\Query\Expression
    {
        $pdo = DB::getPdo();
        $wholesale = $pdo->quote(__('sales::sale_kind.kinds.wholesale'));
        $retail = $pdo->quote(__('sales::sale_kind.kinds.retail'));

        return DB::raw("CASE WHEN x.sale_kind = '".InvoiceExtra::WHOLESALE."' THEN {$wholesale} ELSE {$retail} END as kind_name");
    }

    /** ⓘ ধরন — দাগ থাকলে সেটা, নইলে খুচরা */
    private static function kindSql(string $extras): string
    {
        return "COALESCE({$extras}.sale_kind, 'retail')";
    }

    /** @param  array<string, mixed>  $f */
    private static function bills(array $f): Builder
    {
        return DB::table('sal_invoices as i')
            ->leftJoin('sal_invoice_extras as e', 'e.invoice_id', '=', 'i.id')
            ->where('i.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'i.branch_id'))
            ->tap(ReportEngine::dealerWall($f, 'i.customer_id'))
            ->whereBetween('i.trx_date', [$f['from'], $f['to']])
            ->whereNull('i.deleted_at')
            ->whereIn('i.status', DocumentStatus::POSTED)
            ->selectRaw(self::kindSql('e').' as sale_kind, 1 as n, '.SalesMetrics::billNetSql('i').' as sold, 0 as returned, '
                .'('.SalesMetrics::billNetSql('i').' - i.cost_of_goods) as profit');
    }

    /** @param  array<string, mixed>  $f */
    private static function returns(array $f): Builder
    {
        return DB::table('sal_returns as r')
            ->leftJoin('sal_invoice_extras as e', 'e.invoice_id', '=', 'r.sales_invoice_id')
            ->where('r.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'r.branch_id'))
            ->tap(ReportEngine::dealerWall($f, 'r.customer_id'))
            ->whereBetween('r.trx_date', [$f['from'], $f['to']])
            ->whereNull('r.deleted_at')
            ->whereIn('r.status', DocumentStatus::POSTED)
            ->selectRaw(self::kindSql('e').' as sale_kind, 0 as n, 0 as sold, '.SalesMetrics::returnNetSql('r').' as returned, '
                .'(r.cost_of_goods - '.SalesMetrics::returnNetSql('r').') as profit');
    }
}
