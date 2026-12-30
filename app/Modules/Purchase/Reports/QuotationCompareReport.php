<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\DocumentStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ দর চাওয়া ও কোটেশন — কাকে চাওয়া হয়েছিল, কে কত দিলেন, কে জবাব দেননি (রিপোর্ট সেন্টারের "পরে" তালিকা, ৩০ ডিসেম্বর ২০২৬)।
 *
 * প্রতি দরপত্রে প্রতি সরবরাহকারীর একটা সারি। ⓘ জবাব না দেওয়া জনও থাকেন: "তিনজনের কাছে চাওয়া হয়েছিল" কথাটার প্রমাণ ওটাই।
 *
 * ⛔ "সবচেয়ে কম" আর মোটের সংজ্ঞা দরপত্রের নিজের পাতার ([[RfqService::compare()]]): পণ্য − ছাড় + কর + ভাড়া + অন্যান্য; দাগ কেবল সব
 *   পণ্যের দর দেওয়া আর মেয়াদ থাকা দরের একজনের।
 * ⓘ "কারটা নেওয়া হলো" আলাদা রিপোর্টে ([[QuotationAwardReport]]) — কেবল কাগজে লেখা বাছাই, পরের আদেশ দেখে আন্দাজ নয়।
 * ⓘ টাকার যোগফল নেই: একই মালের কয়েকটা দর যোগ করলে কোনো কিছুরই অঙ্ক হয় না।
 */
final class QuotationCompareReport
{
    public const KEY = 'purchase.quotation_compare';

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::definition());
    }

    public static function definition(): ReportDefinition
    {
        $open = ['route' => 'purchase.rfq.show', 'params' => ['rfq' => 'rfq_id']];
        $money = fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'type' => ReportColumn::MONEY, 'total' => false, 'drill' => $open];

        return new ReportDefinition(
            key: self::KEY,
            permission: 'purchase.report',
            title: 'purchase::quotes.title',
            filters: ['date_range', 'branch', 'supplier_id'],
            query: fn (array $f) => self::query($f),
            columns: [
                ['key' => 'trx_date', 'label' => 'core.print.date', 'type' => ReportColumn::DATE, 'width' => '7rem'],
                ['key' => 'rfq_no', 'label' => 'purchase::quotes.rfq', 'type' => ReportColumn::TEXT, 'drill' => $open],
                ['key' => 'supplier_name', 'label' => 'purchase::field.supplier'],
                ['key' => 'result', 'label' => 'purchase::quotes.result'],
                $money('goods', 'purchase::field.goods_total'),
                $money('extra', 'purchase::quotes.extra'),
                $money('total', 'purchase::field.total'),
                $money('above_lowest', 'purchase::quotes.above_lowest'),
                ['key' => 'delivery_days', 'label' => 'purchase::field.delivery_days'],
                ['key' => 'payment_terms', 'label' => 'purchase::field.payment_terms'],
                ['key' => 'valid_until', 'label' => 'purchase::field.valid_until', 'type' => ReportColumn::DATE, 'width' => '7rem'],
            ],
        );
    }

    /** @param  array<string, mixed>  $f */
    private static function query(array $f): Builder
    {
        $quote = fn (string $text): string => DB::getPdo()->quote($text);
        $say = fn (string $key): string => $quote((string) __('purchase::quotes.'.$key));
        $today = $quote(Carbon::today()->toDateString());
        $name = app()->getLocale() === 'bn' ? "COALESCE(NULLIF(s.name_bn, ''), s.name_en)" : 's.name_en';

        // ⓘ দর দিয়েছেন অথচ ডাকা জনের তালিকায় নেই (১৩ অক্টোবরের আগের কাগজ) — তিনিও থাকেন
        $asked = DB::table('pur_rfq_suppliers')->where('company_id', $f['company_id'])->select('rfq_id', 'supplier_id')
            ->union(DB::table('pur_quotations')->where('company_id', $f['company_id'])->whereNotNull('rfq_id')->whereNull('deleted_at')
                ->where('status', '<>', DocumentStatus::CANCELLED)->select('rfq_id', 'supplier_id'));

        // ⓘ সারির টাকা [[QuotationLine::netAmount()]]-এর মতোই: গুণফল চার ঘরে কাটা, ছাড় বাদ, তারপর কর
        $goods = DB::table('pur_quotation_lines')->where('company_id', $f['company_id'])->groupBy('quotation_id')
            ->selectRaw('quotation_id, SUM(TRUNCATE(qty * rate, 4) - discount + tax) as goods');

        $rows = DB::query()->fromSub($asked, 'a')
            ->join('pur_rfqs as r', 'r.id', '=', 'a.rfq_id')
            ->join('suppliers as s', 's.id', '=', 'a.supplier_id')
            ->leftJoin('pur_quotations as q', fn ($j) => $j->on('q.rfq_id', '=', 'a.rfq_id')->on('q.supplier_id', '=', 'a.supplier_id')
                ->whereNull('q.deleted_at')->where('q.status', '<>', DocumentStatus::CANCELLED))
            ->leftJoinSub($goods, 'g', 'g.quotation_id', '=', 'q.id')
            ->where('r.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'r.branch_id'))
            ->whereNull('r.deleted_at')
            ->where('r.status', '<>', DocumentStatus::CANCELLED)
            // ⓘ খসড়া দরপত্র কাউকে পাঠানো হয়নি, তাই "জবাব দেননি" বলা যায় না; দর এসে থাকলে সারিটা থাকে
            ->where(fn ($w) => $w->where('r.status', '<>', DocumentStatus::DRAFT)->orWhereNotNull('q.id'))
            ->whereBetween('r.trx_date', [$f['from'], $f['to']])
            ->selectRaw("r.id as rfq_id, r.trx_date, r.document_no as rfq_no, a.supplier_id, {$name} as supplier_name, q.id as quote_id")
            ->selectRaw('CASE WHEN q.id IS NULL THEN NULL ELSE COALESCE(g.goods, 0) END as goods, q.freight + q.other_charges as extra')
            ->selectRaw('CASE WHEN q.id IS NULL THEN NULL ELSE COALESCE(g.goods, 0) + q.freight + q.other_charges END as total')
            ->selectRaw('q.delivery_days, q.payment_terms, q.valid_until')
            ->selectRaw("CASE WHEN q.id IS NULL THEN 'silent' WHEN q.valid_until IS NOT NULL AND q.valid_until < {$today} THEN 'expired' "
                .'WHEN EXISTS (SELECT 1 FROM pur_rfq_lines rl WHERE rl.rfq_id = r.id AND NOT EXISTS (SELECT 1 FROM pur_quotation_lines ql '
                ."WHERE ql.quotation_id = q.id AND ql.product_id = rl.product_id)) THEN 'partial' ELSE 'good' END as state");

        // ⛔ সবচেয়ে কমটা পুরো দরপত্রের মধ্যে — তাই সরবরাহকারীর ছাঁকনি এর পরে, নইলে বাছা জনই সবসময় "সবচেয়ে কম" হতেন
        $ranked = DB::query()->fromSub($rows, 'x')->selectRaw("x.*, MIN(CASE WHEN x.state = 'good' THEN x.total END) OVER (PARTITION BY x.rfq_id) as lowest, "
            .'ROW_NUMBER() OVER (PARTITION BY x.rfq_id, x.state ORDER BY x.total, x.quote_id) as place');

        return DB::query()->fromSub($ranked, 'y')
            ->when($f['supplier_id'] ?? null, fn ($w, $id) => $w->where('y.supplier_id', (int) $id))
            ->orderBy('y.trx_date')->orderBy('y.rfq_id')
            ->orderByRaw('y.total IS NULL')->orderBy('y.total')->orderBy('y.supplier_id')
            ->selectRaw('y.rfq_id, y.trx_date, y.rfq_no, y.supplier_name, y.goods, y.extra, y.total, y.delivery_days, y.payment_terms, y.valid_until')
            ->selectRaw("CASE WHEN y.state = 'silent' THEN {$say('silent')} WHEN y.state = 'expired' THEN {$say('expired')} "
                ."WHEN y.state = 'partial' THEN {$say('partial')} WHEN y.place = 1 THEN {$say('lowest')} ELSE {$say('quoted')} END as result")
            ->selectRaw("CASE WHEN y.state = 'good' THEN y.total - y.lowest END as above_lowest");
    }
}
