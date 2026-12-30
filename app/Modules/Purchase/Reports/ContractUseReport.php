<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\DocumentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ ক্রয় চুক্তি বনাম আসল কেনা — চুক্তিতে কত দর আর কত মাল, বিলে কত দরে কত (রিপোর্ট সেন্টারের "পরে" তালিকা, ৩০ ডিসেম্বর ২০২৬)।
 *
 * প্রতি চুক্তির প্রতি পণ্যে একটা সারি। তারিখের ছাঁকনি চুক্তি বাছে (ওই সময়ে যেগুলো চালু ছিল); কেনার অঙ্ক চুক্তির নিজের পুরো মেয়াদের,
 *   কারণ পরিমাণ আর টাকার সীমাও পুরো মেয়াদের।
 *
 * ⓘ কেনার দর = বিলের সারির টাকা থেকে VAT বাদ, ছাড়ের পরে — [[PurchaseAnalysisReports]]-এর গড় দরের মতোই।
 * ⛔ "চুক্তির চেয়ে বেশি" সারি ধরে: এক বিলে কম দরে কেনা অন্য বিলের বেশি দর ঢাকে না।
 * ⓘ একই পণ্যে দুই চুক্তি একসাথে চালু থাকলে কেনাটা পরেরটার — [[PurchaseContractService::rateFor()]]-এর নিয়ম।
 */
final class ContractUseReport
{
    public const KEY = 'purchase.contract_use';

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::definition());
    }

    public static function definition(): ReportDefinition
    {
        $contract = ['route' => 'purchase.contract.show', 'params' => ['contract' => 'contract_id']];
        // ⓘ কেনার অঙ্কে চাপলে ওই সরবরাহকারীর চুক্তির মেয়াদের কাগজগুলো
        $papers = ['route' => 'purchase.report.show',
            'params' => ['slug' => '=register', 'supplier_id' => 'supplier_id', 'from' => 'starts_on', 'to' => 'ends_on']];
        $money = fn (string $key, string $label, array $drill, bool $total = false): array => ['key' => $key, 'label' => $label,
            'type' => ReportColumn::MONEY, 'total' => $total, 'drill' => $drill];

        return new ReportDefinition(
            key: self::KEY,
            permission: 'purchase.report',
            title: 'purchase::contract_use.title',
            filters: ['date_range', 'branch', 'supplier_id', 'product_id'],
            query: fn (array $f) => self::query($f),
            columns: [
                ['key' => 'contract_no', 'label' => 'purchase::contract_use.contract', 'type' => ReportColumn::TEXT, 'drill' => $contract],
                ['key' => 'starts_on', 'label' => 'purchase::field.starts_on', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'ends_on', 'label' => 'purchase::field.ends_on', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'supplier_name', 'label' => 'purchase::field.supplier'],
                ['key' => 'product_name', 'label' => 'purchase::field.product'],
                $money('agreed_rate', 'purchase::field.agreed_rate', $contract),
                $money('avg_rate', 'purchase::analysis.avg_rate', $papers),
                $money('above_agreed', 'purchase::contract_use.above_agreed', $papers, true),
                ['key' => 'bought_qty', 'label' => 'purchase::analysis.bought_qty', 'type' => ReportColumn::QUANTITY],
                ['key' => 'qty_limit', 'label' => 'purchase::field.qty_limit', 'type' => ReportColumn::QUANTITY, 'total' => false],
                $money('bought_value', 'purchase::analysis.bought_value', $papers, true),
                $money('value_limit', 'purchase::field.value_limit', $contract),
                ['key' => 'used_pct', 'label' => 'purchase::contract_use.used_pct', 'type' => ReportColumn::PERCENT, 'total' => false],
            ],
        );
    }

    /** @param  array<string, mixed>  $f */
    private static function query(array $f): Builder
    {
        $bn = app()->getLocale() === 'bn';
        $name = fn (string $t): string => $bn ? "COALESCE(NULLIF({$t}.name_bn, ''), {$t}.name_en)" : "{$t}.name_en";
        $live = "'".implode("','", DocumentStatus::POSTED)."'";

        $lines = DB::table('pur_contract_lines as cl')
            ->join('pur_contracts as c', 'c.id', '=', 'cl.contract_id')
            ->where('c.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'c.branch_id'))
            ->whereNull('c.deleted_at')
            ->whereIn('c.status', DocumentStatus::POSTED)
            ->where('c.starts_on', '<=', $f['to'])
            ->where('c.ends_on', '>=', $f['from'])
            ->when($f['supplier_id'] ?? null, fn ($q, $id) => $q->where('c.supplier_id', (int) $id))
            ->when($f['product_id'] ?? null, fn ($q, $id) => $q->where('cl.product_id', (int) $id));

        $bought = (clone $lines)
            ->join('pur_bills as b', fn ($j) => $j->on('b.supplier_id', '=', 'c.supplier_id')->on('b.company_id', '=', 'c.company_id')
                ->on('b.trx_date', '>=', 'c.starts_on')->on('b.trx_date', '<=', 'c.ends_on'))
            ->join('pur_bill_lines as bl', fn ($j) => $j->on('bl.purchase_bill_id', '=', 'b.id')->on('bl.product_id', '=', 'cl.product_id'))
            ->tap(ReportEngine::branchWall($f, 'b.branch_id'))
            ->whereIn('b.status', DocumentStatus::POSTED)
            ->whereNull('b.deleted_at')
            ->where('bl.qty', '>', 0)
            ->whereRaw("NOT EXISTS (SELECT 1 FROM pur_contracts AS c2 JOIN pur_contract_lines AS cl2 ON cl2.contract_id = c2.id AND cl2.product_id = cl.product_id
                WHERE c2.company_id = c.company_id AND c2.supplier_id = c.supplier_id AND c2.deleted_at IS NULL AND c2.status IN ({$live})
                AND c2.starts_on <= b.trx_date AND c2.ends_on >= b.trx_date
                AND (c2.starts_on > c.starts_on OR (c2.starts_on = c.starts_on AND c2.id > c.id)))")
            ->groupBy('cl.id')
            ->selectRaw('cl.id as line_id, SUM(bl.qty) as qty, SUM(bl.amount - bl.tax) as value, '
                .'SUM(GREATEST(bl.amount - bl.tax - bl.qty * cl.agreed_rate, 0)) as above');

        return $lines
            ->join('suppliers as s', 's.id', '=', 'c.supplier_id')
            ->join('inv_products as p', 'p.id', '=', 'cl.product_id')
            ->leftJoinSub($bought, 'u', 'u.line_id', '=', 'cl.id')
            ->orderBy('c.ends_on')->orderBy('c.id')->orderBy('cl.line_no')
            ->selectRaw('c.id as contract_id, c.document_no as contract_no, c.starts_on, c.ends_on, c.supplier_id')
            ->selectRaw($name('s').' as supplier_name')
            ->selectRaw("CONCAT(p.code, ' - ', ".$name('p').') as product_name')
            ->selectRaw('cl.agreed_rate, u.value / NULLIF(u.qty, 0) as avg_rate, COALESCE(u.above, 0) as above_agreed')
            ->selectRaw('COALESCE(u.qty, 0) as bought_qty, cl.qty_limit, COALESCE(u.value, 0) as bought_value, cl.value_limit')
            // ⓘ দুই সীমাই থাকলে যেটা আগে ফুরোচ্ছে; কোনো সীমা না থাকলে ফাঁকা
            ->selectRaw('CASE WHEN COALESCE(cl.qty_limit, 0) <= 0 AND COALESCE(cl.value_limit, 0) <= 0 THEN NULL ELSE ROUND(GREATEST('
                .'COALESCE(u.qty * 100 / NULLIF(cl.qty_limit, 0), 0), COALESCE(u.value * 100 / NULLIF(cl.value_limit, 0), 0)), 2) END as used_pct');
    }
}
