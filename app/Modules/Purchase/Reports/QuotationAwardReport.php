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
 * ⭐ কার দর নেওয়া হলো — দরপত্র ধরে, সবচেয়ে কম দরের পাশে (৩০ ডিসেম্বর ২০২৬; [[RfqService::award()]])।
 *
 * ⓘ সারি কেবল কাগজে লেখা বাছাইয়ের; তারিখের ছাঁকনি বাছাইয়ের দিন ধরে।
 * ⛔ "সবচেয়ে কম" মানে সেই দিনের: সব পণ্যের দর দেওয়া, আর বাছাইয়ের দিনে মেয়াদ থাকা দর — আজকের মেয়াদ ধরলে পুরনো সিদ্ধান্তের অঙ্ক রোজ বদলাত।
 */
final class QuotationAwardReport
{
    public const KEY = 'purchase.quotation_awards';

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::definition());
    }

    public static function definition(): ReportDefinition
    {
        $open = ['route' => 'purchase.rfq.show', 'params' => ['rfq' => 'rfq_id']];
        $money = fn (string $key, string $label, bool $total): array => ['key' => $key, 'label' => $label, 'type' => ReportColumn::MONEY, 'total' => $total, 'drill' => $open];

        return new ReportDefinition(
            key: self::KEY,
            permission: 'purchase.report',
            title: 'purchase::quotes.awards_title',
            filters: ['date_range', 'branch', 'supplier_id'],
            query: fn (array $f) => self::query($f),
            columns: [
                ['key' => 'awarded_on', 'label' => 'purchase::quotes.awarded_on', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'rfq_no', 'label' => 'purchase::quotes.rfq', 'type' => ReportColumn::TEXT, 'drill' => $open],
                ['key' => 'supplier_name', 'label' => 'purchase::quotes.taken'],
                $money('total', 'purchase::field.total', true),
                $money('lowest', 'purchase::quotes.lowest', true),
                $money('above_lowest', 'purchase::quotes.above_lowest', true),
                ['key' => 'reason', 'label' => 'purchase::quotes.award_reason'],
                ['key' => 'awarded_by', 'label' => 'purchase::quotes.awarded_by'],
            ],
        );
    }

    /** @param  array<string, mixed>  $f */
    private static function query(array $f): Builder
    {
        $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(s.name_bn, ''), s.name_en)" : 's.name_en';

        // ⓘ সারির টাকা [[QuotationLine::netAmount()]]-এর মতোই — [[QuotationCompareReport]]-এর একই হিসাব
        $totals = fn (): Builder => DB::table('pur_quotations as q')
            ->joinSub(DB::table('pur_quotation_lines')->where('company_id', $f['company_id'])->groupBy('quotation_id')
                ->selectRaw('quotation_id, SUM(TRUNCATE(qty * rate, 4) - discount + tax) as goods'), 'g', 'g.quotation_id', '=', 'q.id')
            ->where('q.company_id', $f['company_id'])->whereNull('q.deleted_at')->where('q.status', '<>', DocumentStatus::CANCELLED)
            ->selectRaw('q.id, q.rfq_id, q.supplier_id, q.valid_until, g.goods + q.freight + q.other_charges as total');

        $lowest = DB::query()->fromSub($totals(), 't')
            ->join('pur_rfqs as rr', 'rr.id', '=', 't.rfq_id')
            ->where('rr.company_id', $f['company_id'])
            ->whereNotNull('rr.awarded_at')
            ->whereRaw('(t.valid_until IS NULL OR t.valid_until >= DATE(rr.awarded_at))')
            ->whereRaw('NOT EXISTS (SELECT 1 FROM pur_rfq_lines rl WHERE rl.rfq_id = rr.id AND NOT EXISTS (SELECT 1 FROM pur_quotation_lines ql '
                .'WHERE ql.quotation_id = t.id AND ql.product_id = rl.product_id))')
            ->groupBy('t.rfq_id')->selectRaw('t.rfq_id, MIN(t.total) as lowest');

        return DB::table('pur_rfqs as r')
            ->joinSub($totals(), 'w', 'w.id', '=', 'r.awarded_quotation_id')
            ->join('suppliers as s', 's.id', '=', 'w.supplier_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.awarded_by')
            ->leftJoinSub($lowest, 'l', 'l.rfq_id', '=', 'r.id')
            ->where('r.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'r.branch_id'))
            ->whereNull('r.deleted_at')
            ->where('r.status', '<>', DocumentStatus::CANCELLED)
            ->whereBetween('r.awarded_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])
            ->when($f['supplier_id'] ?? null, fn ($q, $id) => $q->where('w.supplier_id', (int) $id))
            ->orderBy('r.awarded_at')->orderBy('r.id')
            ->selectRaw("r.id as rfq_id, DATE(r.awarded_at) as awarded_on, r.document_no as rfq_no, {$name} as supplier_name, w.total, l.lowest")
            // ⓘ সব পণ্যের দর দেননি এমন একজনকে নিলে তাঁর মোট "সবচেয়ে কম"-এর নিচেও হয় — তুলনার মানে নেই, তাই শূন্যের নিচে নামে না
            ->selectRaw('CASE WHEN l.lowest IS NULL THEN NULL ELSE GREATEST(w.total - l.lowest, 0) END as above_lowest, r.award_reason as reason, u.name as awarded_by');
    }
}
