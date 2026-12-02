<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\YearEndService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * মাস ধরে লাভ-ক্ষতি — বাকি রিপোর্টের তালিকা ১.৩ (মালিক, ২ ডিসেম্বর ২০২৬: "আন্তর্জাতিক মানের আর কি রিপোর্ট বাকি")।
 *
 * প্রতিটা মাস এক সারি: বিক্রয়, বিক্রীত পণ্যের ব্যয়, মোট মুনাফা ও তার হার, অন্যান্য আয়, খরচ, নিট লাভ ও তার হার।
 * ⭐ ভাগগুলো লাভ-ক্ষতির পাতার হুবহু একই ([[CoreReports::plSections()]]) — তাই বছরের সব মাসের যোগ = সেই বছরের লাভ-ক্ষতি,
 * দুই পাতা কখনো দুই কথা বলে না। বছর বন্ধের দাখিলা বাদ, লাভ-ক্ষতির একই কারণে ([[YearEndService::closingSources()]])।
 * ⓘ চিহ্ন: আয় ধনাত্মক (ক্রেডিট − ডেবিট), ব্যয় আর খরচ ধনাত্মক (ডেবিট − ক্রেডিট); মুনাফা = আয় − ব্যয়।
 * ⓘ চাবি লাভ-ক্ষতির — `accounts.report.final`: এই অঙ্কগুলোর যোগই মুনাফা।
 * ⛔ কেবল পড়া — খাতায় কিছু লেখে না।
 */
final class MonthlyProfitLossReport
{
    public const KEY = 'accounts.monthly_profit_loss';

    public static function definition(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::KEY,
            defaultPeriod: ReportDefinition::PERIOD_FISCAL_YEAR,
            permission: 'accounts.report.final',
            title: 'accounts::menu.monthly_profit_loss',
            filters: ['date_range', 'branch'],
            summary: function (array $totals): array {
                $net = bcadd((string) ($totals['net_profit'] ?? '0') ?: '0', '0', 4);
                $good = bccomp($net, '0', 4) >= 0;

                return [
                    'label' => $good ? __('accounts::message.net_profit') : __('accounts::message.net_loss'),
                    'value' => $good ? $net : bcmul($net, '-1', 4),
                    'good' => $good,
                ];
            },
            query: fn (array $f) => self::query($f),
            columns: [
                ['key' => 'month_name', 'label' => 'accounts::field.month', 'type' => ReportColumn::TEXT, 'width' => '9rem'],
                ['key' => 'revenue', 'label' => 'accounts::message.pl_revenue', 'type' => ReportColumn::MONEY, 'drill' => self::drill()],
                ['key' => 'cost_of_sales', 'label' => 'accounts::message.pl_cost_of_sales', 'type' => ReportColumn::MONEY, 'drill' => self::drill()],
                ['key' => 'gross_profit', 'label' => 'accounts::message.gross_profit', 'type' => ReportColumn::MONEY, 'drill' => self::drill()],
                ['key' => 'gross_margin', 'label' => 'accounts::field.gross_margin', 'type' => ReportColumn::PERCENT],
                ['key' => 'other_income', 'label' => 'accounts::message.pl_other_income', 'type' => ReportColumn::MONEY, 'drill' => self::drill()],
                ['key' => 'expenses', 'label' => 'accounts::message.pl_expenses', 'type' => ReportColumn::MONEY, 'drill' => self::drill()],
                ['key' => 'net_profit', 'label' => 'accounts::message.net_profit', 'type' => ReportColumn::MONEY, 'drill' => self::drill()],
                ['key' => 'net_margin', 'label' => 'accounts::field.net_margin', 'type' => ReportColumn::PERCENT],
            ],
        );
    }

    /**
     * ⭐ অঙ্কে চাপলে সেই মাসের লাভ-ক্ষতি খোলে — খাত ধরে ভাঙা ([[\Tests\Feature\Architecture\EveryReportFigureOpensItsSourceTest]])।
     *
     * @return array<string, mixed>
     */
    private static function drill(): array
    {
        return ['route' => 'accounts.report.final.profit_loss', 'params' => ['from' => 'month_from', 'to' => 'month_to', 'branch_id' => '@branch_id']];
    }

    /** @param  array<string, mixed>  $f */
    private static function query(array $f): Builder
    {
        $s = CoreReports::plSections((int) $f['company_id']);
        $rank = $s['rank'];

        $perMonth = DB::table('ledger_entries')
            ->join('accounts', 'accounts.id', '=', 'ledger_entries.account_id')
            ->where('ledger_entries.company_id', $f['company_id'])
            ->whereIn('accounts.type', [Account::INCOME, Account::EXPENSE])
            ->tap(ReportEngine::branchWall($f, 'ledger_entries.branch_id'))
            ->whereBetween('ledger_entries.trx_date', [$f['from'], $f['to']])
            ->whereNotIn('ledger_entries.source_type', YearEndService::closingSources())
            ->groupByRaw("DATE_FORMAT(ledger_entries.trx_date, '%Y-%m-01')")
            ->selectRaw("DATE_FORMAT(ledger_entries.trx_date, '%Y-%m-01') as month")
            ->selectRaw("SUM(CASE WHEN ({$rank}) = 1 THEN ledger_entries.credit - ledger_entries.debit ELSE 0 END) as revenue")
            ->selectRaw("SUM(CASE WHEN ({$rank}) = 2 THEN ledger_entries.debit - ledger_entries.credit ELSE 0 END) as cost_of_sales")
            ->selectRaw("SUM(CASE WHEN ({$rank}) = 3 THEN ledger_entries.credit - ledger_entries.debit ELSE 0 END) as other_income")
            ->selectRaw("SUM(CASE WHEN ({$rank}) = 4 THEN ledger_entries.debit - ledger_entries.credit ELSE 0 END) as expenses");

        return DB::query()
            ->fromSub($perMonth, 'r')
            ->select('r.month', 'r.revenue', 'r.cost_of_sales', 'r.other_income', 'r.expenses')
            ->selectRaw('r.revenue - r.cost_of_sales as gross_profit')
            ->selectRaw('r.revenue - r.cost_of_sales + r.other_income - r.expenses as net_profit')
            // ⓘ বিক্রয় শূন্য হলে হার নেই (খালি), শূন্য নয় — [[ReportColumn::PERCENT]]
            ->selectRaw('CASE WHEN r.revenue <> 0 THEN ROUND((r.revenue - r.cost_of_sales) * 100 / r.revenue, 2) END as gross_margin')
            ->selectRaw('CASE WHEN r.revenue <> 0 THEN ROUND((r.revenue - r.cost_of_sales + r.other_income - r.expenses) * 100 / r.revenue, 2) END as net_margin')
            // ⓘ ড্রিলের সময় — মাসের প্রথম আর শেষ দিন, তবে বাছা পরিসরের ভিতরে
            ->selectRaw('GREATEST(r.month, ?) as month_from', [$f['from']])
            ->selectRaw('LEAST(LAST_DAY(r.month), ?) as month_to', [$f['to']])
            ->selectRaw(self::monthName().' as month_name')
            ->orderBy('r.month');
    }

    /** মাসের নাম ব্যবহারকারীর ভাষায় — [[MonthlyCashReport]]-এর একই নিয়ম */
    private static function monthName(): string
    {
        $cases = '';

        foreach (range(1, 12) as $m) {
            $name = Carbon::create(2000, $m, 1)->locale(app()->getLocale())->translatedFormat('F');
            $cases .= ' WHEN '.$m.' THEN '.DB::getPdo()->quote($name);
        }

        return "CONCAT(CASE MONTH(r.month){$cases} END, ' ', YEAR(r.month))";
    }
}
