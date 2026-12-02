<?php

declare(strict_types=1);

namespace App\Modules\Sales\Reports;

use App\Core\Engines\Report\PeriodBuckets;
use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\DocumentStatus;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Sales\Metrics\SalesMetrics;
use App\Modules\Sales\Models\Collection;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * মাসওয়ারি বিক্রয় — মালিকের নির্দেশ, ১ অক্টোবর ২০২৬ (*"ekhoni lagbe"*)।
 *
 * ── এক সারি = এক মাস ─────────────────────────────────────────────────────
 *   বিল        পাকা বিলের সংখ্যা
 *   মোট বিক্রি   ছাড়ের আগে (`subtotal` — দর × পরিমাণ)
 *   ছাড়        লাইনের ছাড় + বিলের ছাড়
 *   ফেরত       পাকা ফেরত, ভ্যাট বাদে ([[SalesMetrics::returnNetSql()]]; পণ্য ধরলে সারির `amount`)
 *   নিট বিক্রি   বিলের নিট ([[SalesMetrics::billNetSql()]] — মোট − ভ্যাট − বিলে যোগ করা ভাড়া; পণ্য ধরলে [[LineNetSale]]) − ফেরত,
 *              ভ্যাট ও ফেরত বাদে (IFRS 15.47/15.51; fe, ২১ অক্টোবর ২০২৬ — হোম, ফোন আর বাকি রিপোর্টের একই ভিত্তি)
 *   আদায়       গ্রাহকের নামে টাকা আসা — আদায় আর রসিদ ভাউচার (কাউন্টারের জমাও), খাতা থেকে,
 *              ([[SalesCustomerTrade::lastPayment()]]-এর একই উৎস); পরে উল্টালে নিজের মাসে থাকে, উল্টানোর মাসে বিয়োগ
 *              (১৩ অক্টোবর ২০২৬) — বাতিল ফেরতও তাই
 *   বাকি যোগ    বিলের মোট − ফেরতের মোট − আদায়, **ভ্যাটসহ** — পাওনা ভ্যাট আর ভাড়াসহই (ঋণাত্মক মানে সেই মাসে পুরনো বাকি কমেছে)
 *              ⓘ তাই ভিতরে দুই জোড়া ঘর: `sold`/`returned` ভ্যাটসহ (বাকির জন্য), `sold_net`/`returned_net` ভ্যাট বাদে (বিক্রির জন্য)
 *   মোট লাভ     (মোট − ভ্যাট − বিলের ভাড়া − বিক্রিত মালের খরচ) বিলে, ফেরতে উল্টো — `sales.cost.view`-এর পেছনে
 *
 * ── ⛔ খাতার সাথে এক কথা — পুরো-ERP অডিট, ৬ অক্টোবর ২০২৬ (বিক্রয় ⚠️১০; [[TheMonthlySalesAgreeWithTheBooksTest]]) ─────
 * ⓘ লাভে বিলে যোগ করা ভাড়াও ঢুকত (খাতায় সেটা ভাড়ার আয়, বিক্রি নয়); পণ্য ধরলে ফেরতের সারির অঙ্ক আগেই ভ্যাট-বাদ, তবু আবার ভ্যাট
 * বাদ যেত, আর "ফেরত" ভ্যাট-বাদ অথচ "বিক্রি" ভ্যাট-সহ; আর বাতিল বিল নিজের মাস থেকেই উধাও হত — অথচ খাতায় আয় সেই মাসেই থাকে,
 * উল্টো দাখিলা বসে বাতিলের মাসে। এখন: লাভ থেকে ভাড়া বাদ; ফেরত ভ্যাট-সহ, ভ্যাট একবার বাদ; খাতায় বসা বিল বাতিল হলেও নিজের মাসে
 * থাকে, আর বাতিলের মাসে একটা উল্টো সারি ([[cancellations()]]) — খাতার মতোই।
 *
 * ── ⚠️ পণ্য/ব্র্যান্ড/ক্যাটাগরি বাছলে ────────────────────────────────────────
 * হিসাব লাইন থেকে, বিলের মাথা থেকে নয় — নাহলে একটা পণ্য বাছলেও গোটা বিলের অঙ্ক আসত।
 * ⓘ বিলের ছাড় তখন লাইনে ভাগ হয় না (কোন লাইনের ভাগ কত, কাগজে লেখা নেই), আর আদায় পণ্যে ভাগ হয়
 * না — তাই আদায় ও বাকি-যোগ তখন খালি। ⛔ অনুমানে ভাগ করা হয় না।
 *
 * ⓘ "সব শাখা"-য় ইঞ্জিন নিজেই শাখা ধরে পাশাপাশি ভাগ করে ([[ReportEngine::branchPlan()]])।
 */
final class MonthlySalesReport
{
    /**
     * ⭐ দিন / সপ্তাহ / মাস / বছর ধরে বিক্রয়ের সারাংশ — মাসওয়ারির হুবহু একই হিসাব, কেবল ভাগটা বাছা যায় (মালিক, ২ ডিসেম্বর
     * ২০২৬: "সামারি, মান্থ ওয়াইজ সেলস রিপোর্ট, ডে ওয়াইজ সেলস রিপোর্ট, ইয়ার ওয়াইজ সেলস রিপোর্ট")। ⓘ বাড়তি: গড় বিল, আর প্রতিটা
     * অঙ্কে চাপলে সেই ভাগের দিনগুলোর বিলের রেজিস্টার।
     */
    public const PERIOD_SUMMARY = 'sales.period_summary';

    public static function definition(): ReportDefinition
    {
        return self::build('sales.monthly', 'sales::monthly.title', false);
    }

    public static function periodSummary(): ReportDefinition
    {
        return self::build(self::PERIOD_SUMMARY, 'sales::period.summary_title', true);
    }

    private static function build(string $key, string $title, bool $choosePeriod): ReportDefinition
    {
        // ⓘ মাসওয়ারি আগের মতোই (একই কলাম); সারাংশে উৎসে নামা — সেই ভাগে যে দিনগুলোয় কাগজ আছে, তার রেজিস্টার
        $drill = $choosePeriod
            ? ['route' => 'sales.report.show', 'params' => ['slug' => '=register', 'from' => 'period_from', 'to' => 'period_to', 'branch_id' => '@branch_id']]
            : null;
        $money = fn (string $k, string $label, array $extra = []) => ['key' => $k, 'label' => $label, 'type' => ReportColumn::MONEY]
            + ($drill === null ? [] : ['drill' => $drill]) + $extra;

        return new ReportDefinition(
            key: $key,
            // ⭐ মাসওয়ারি হিসাব এক মাসে অর্থহীন — শুরু না দিলে চলতি অর্থবছর, দুই দরজায় একই ([[ReportDefinition::$defaultPeriod]])
            defaultPeriod: ReportDefinition::PERIOD_FISCAL_YEAR,
            permission: 'sales.report',
            title: $title,
            filters: ['date_range', 'branch', 'customer_id', 'salesman_id', 'location_id', 'product_id', 'brand_id', 'category_id',
                ...($choosePeriod ? ['period'] : [])],
            choices: $choosePeriod ? ['period' => self::periodChoices()] : [],
            groupBy: 'month',
            query: function (array $f) use ($choosePeriod) {
                $byLine = self::byLine($f);

                $rows = $byLine
                    ? self::sales($f, true)
                    : self::sales($f, false)->unionAll(self::payments($f))->unionAll(self::paymentReversals($f));

                return DB::query()->fromSub($rows, 'x')
                    ->groupBy('x.month')
                    ->orderBy('x.month')
                    ->selectRaw('x.month')
                    ->selectRaw('COUNT(DISTINCT x.invoice_id) as bills')
                    ->when($choosePeriod, fn ($q) => $q
                        ->selectRaw('CASE WHEN COUNT(DISTINCT x.invoice_id) > 0 THEN (SUM(x.sold_net) - SUM(x.returned_net)) / COUNT(DISTINCT x.invoice_id) END as average_bill')
                        ->selectRaw('MIN(x.on_date) as period_from, MAX(x.on_date) as period_to'))
                    ->selectRaw('SUM(x.gross) as gross')
                    ->selectRaw('SUM(x.discount) as discount')
                    // ⭐ ফেরত আর নিট বিক্রি ভ্যাট বাদে; বাকি-যোগ নিচে ভ্যাটসহ (২১ অক্টোবর ২০২৬)
                    ->selectRaw('SUM(x.returned_net) as returned')
                    ->selectRaw('SUM(x.sold_net) - SUM(x.returned_net) as net_sales')
                    ->selectRaw($byLine ? 'NULL as collected' : 'SUM(x.collected) as collected')
                    ->selectRaw($byLine ? 'NULL as due_added' : 'SUM(x.sold) - SUM(x.returned) - SUM(x.collected) as due_added')
                    ->selectRaw('SUM(x.profit) as gross_profit');
            },
            columns: [
                ['key' => 'month', 'label' => $choosePeriod ? 'sales::period.period' : 'sales::monthly.month', 'width' => '7rem'],
                ['key' => 'bills', 'label' => 'sales::monthly.bills'],
                ...($choosePeriod ? [$money('average_bill', 'sales::period.average_bill', ['total' => false])] : []),
                $money('gross', 'sales::monthly.gross'),
                $money('discount', 'sales::monthly.discount'),
                $money('returned', 'sales::monthly.returned'),
                $money('net_sales', 'sales::monthly.net_sales'),
                $money('collected', 'sales::monthly.collected'),
                $money('due_added', 'sales::monthly.due_added'),
                $money('gross_profit', 'sales::monthly.gross_profit', ['permission' => 'sales.cost.view']),
            ],
        );
    }

    /** @return array<string, string> দিন / সপ্তাহ / মাস / বছর — ছাঁকনির বাছাই */
    public static function periodChoices(): array
    {
        return array_combine(PeriodBuckets::ALL, array_map(fn (string $p) => 'sales::period.by_'.$p, PeriodBuckets::ALL));
    }

    /** পণ্য, ব্র্যান্ড বা ক্যাটাগরি বাছা — হিসাব তখন বিলের লাইন থেকে */
    public static function byLine(array $f): bool
    {
        return ! empty($f['product_id']) || ! empty($f['brand_id']) || ! empty($f['category_id']);
    }

    /**
     * ⭐ বিক্রি আর ফেরতের সারি, খাতার নিয়মে (বাতিল নিজের ভাগে থাকে, বাতিলের ভাগে উল্টো) — আদায় ছাড়া।
     *
     * ⓘ সারির ঘর: month (ভাগের চাবি), on_date, invoice_id, customer_id, [লাইনে: product_id, qty], gross, discount, sold,
     * returned, collected, profit, sold_net, returned_net। ছক ([[SalesPeriodReports]]) এই একই সারি পড়ে, তাই ছকের যোগ =
     * এই সারাংশের নিট বিক্রি।
     */
    public static function sales(array $f, bool $byLine): Builder
    {
        return $byLine
            ? self::invoiceLines($f)->unionAll(self::returnLines($f))->unionAll(self::cancelledLines($f))->unionAll(self::cancelledReturnLines($f))
            : self::invoices($f)->unionAll(self::returns($f))->unionAll(self::cancellations($f))->unionAll(self::cancelledReturns($f));
    }

    /** ⓘ ভাগের চাবি আর তারিখ — `period` ছাঁকনি না থাকলে মাস (মাসওয়ারি আগের মতো) */
    private static function bucket(array $f, string $date): string
    {
        return PeriodBuckets::sql(PeriodBuckets::of($f['period'] ?? PeriodBuckets::MONTH), $date)." as month, {$date} as on_date";
    }

    /** পাকা বিল, মাথা থেকে — পরে বাতিল হলেও, খাতায় বসে থাকলে নিজের মাসে ([[cancellations()]] বাতিলের মাসে উল্টায়) */
    private static function invoices(array $f): Builder
    {
        return self::walled(DB::table('sal_invoices as d'), $f)
            ->tap(fn ($q) => self::postedOrBookedThenCancelled($q, $f))
            ->selectRaw(self::bucket($f, 'd.trx_date').", d.id as invoice_id, d.customer_id as customer_id")
            ->selectRaw('d.subtotal as gross, d.discount + d.bill_discount as discount')
            ->selectRaw('d.total as sold, 0 as returned, 0 as collected')
            // ⓘ বিলে যোগ করা ভাড়া খাতায় ভাড়ার আয়, বিক্রি নয় ([[SalesInvoiceService::postToLedger()]]) — লাভে নয়
            ->selectRaw('d.total - d.tax - d.freight_charge - d.cost_of_goods as profit')
            ->selectRaw(SalesMetrics::billNetSql('d').' as sold_net, 0 as returned_net');
    }

    /**
     * ⭐ বাতিলের মাসে উল্টো — খাতার মতো (বিক্রয় ⚠️১০)। ⓘ তারিখ বাতিল-কাগজের (CXL), না থাকলে বাতিলের দিন; বিলের সংখ্যায় গোনা নয়।
     */
    private static function cancellations(array $f): Builder
    {
        return self::cancelledInRange(DB::table('sal_invoices as d'), $f)
            ->selectRaw(self::bucket($f, 'COALESCE(cx.on_date, DATE(d.cancelled_at))').", NULL as invoice_id, d.customer_id as customer_id")
            ->selectRaw('-d.subtotal as gross, -(d.discount + d.bill_discount) as discount')
            ->selectRaw('-d.total as sold, 0 as returned, 0 as collected')
            ->selectRaw('-(d.total - d.tax - d.freight_charge - d.cost_of_goods) as profit')
            ->selectRaw('-'.SalesMetrics::billNetSql('d').' as sold_net, 0 as returned_net');
    }

    /** পণ্য ধরে — বাতিলের মাসে বিলের লাইনগুলো উল্টো */
    private static function cancelledLines(array $f): Builder
    {
        return self::cancelledInRange(DB::table('sal_invoices as d')->join('sal_invoice_lines as l', 'l.sales_invoice_id', '=', 'd.id'), $f)
            // ⓘ বিলটা পরিসরের আগের হতে পারে (বাতিলটা ভেতরে) — তাই ভাগের ভিত শেষ দিন পর্যন্ত সব বিলের
            ->tap(fn ($q) => LineNetSale::joinBasis($q, (int) $f['company_id'], '1000-01-01', (string) $f['to'], 'd'))
            ->tap(fn ($q) => self::productFilters($q, $f))
            ->selectRaw(self::bucket($f, 'COALESCE(cx.on_date, DATE(d.cancelled_at))').", NULL as invoice_id, d.customer_id as customer_id, l.product_id as product_id, -l.qty as qty")
            ->selectRaw('-(l.qty * l.rate) as gross, -l.discount as discount')
            ->selectRaw('-l.amount as sold, 0 as returned, 0 as collected')
            ->selectRaw('-(l.amount - l.tax - l.qty * l.unit_cost) as profit')
            ->selectRaw('-'.LineNetSale::sql('l', 'd').' as sold_net, 0 as returned_net');
    }

    /** পাকা, বা খাতায় বসার পরে বাতিল — বাতিলের আগে আয়টা খাতায় ছিল */
    private static function postedOrBookedThenCancelled(Builder $q, array $f): void
    {
        $q->where(fn ($w) => $w->whereIn('d.status', DocumentStatus::POSTED)
            ->orWhere(fn ($c) => $c->where('d.status', DocumentStatus::CANCELLED)->whereExists(self::booked($f))));
    }

    /** বিলটা কখনো খাতায় বসেছিল কি না — খসড়া অবস্থায় বাতিল হলে বসেনি */
    private static function booked(array $f): \Closure
    {
        return fn ($q) => $q->from('ledger_entries as bk')
            ->where('bk.company_id', $f['company_id'])
            ->where('bk.source_type', SalesInvoice::drillSourceType())
            ->whereColumn('bk.source_id', 'd.id');
    }

    /** খাতায় বসার পরে বাতিল, আর বাতিলের দিন পরিসরে — দেয়াল আর কার বিক্রি আগের মতো */
    private static function cancelledInRange(Builder $q, array $f): Builder
    {
        return $q->leftJoinSub(
            DB::table('sal_invoice_cancellations')
                ->where('company_id', $f['company_id'])
                ->where('status', DocumentStatus::CONFIRMED)
                ->whereNull('deleted_at')
                ->groupBy('sales_invoice_id')
                ->selectRaw('sales_invoice_id, MAX(trx_date) as on_date'),
            'cx',
            'cx.sales_invoice_id',
            '=',
            'd.id',
        )
            ->where('d.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'd.branch_id'))
            ->tap(ReportEngine::dealerWall($f, 'd.customer_id'))
            ->whereNull('d.deleted_at')
            ->where('d.status', DocumentStatus::CANCELLED)
            ->whereExists(self::booked($f))
            ->whereRaw('COALESCE(cx.on_date, DATE(d.cancelled_at)) BETWEEN ? AND ?', [$f['from'], $f['to']])
            ->tap(fn ($w) => self::whoFilters($w, $f, 'd.customer_id'));
    }

    /** পাকা ফেরত, মাথা থেকে — লাভ উল্টো; খাতায় বসার পরে বাতিল হলেও নিজের মাসে ([[cancelledReturns()]] বাতিলের মাসে উল্টায়) */
    private static function returns(array $f): Builder
    {
        return self::walled(DB::table('sal_returns as d'), $f)
            ->tap(fn ($q) => self::returnPostedOrBookedThenCancelled($q, $f))
            ->selectRaw(self::bucket($f, 'd.trx_date').", NULL as invoice_id, d.customer_id as customer_id")
            ->selectRaw('0 as gross, 0 as discount, 0 as sold, d.total as returned, 0 as collected')
            ->selectRaw('-(d.total - d.tax - d.cost_of_goods) as profit')
            ->selectRaw('0 as sold_net, '.SalesMetrics::returnNetSql('d').' as returned_net');
    }

    /**
     * ⭐ বাতিল ফেরতের উল্টো — বাতিলের মাসে, খাতার মতো (১৩ অক্টোবর ২০২৬, Sales লাইন-ধরা নিরীক্ষা;
     * [[TheMonthlySalesKeepEveryReversalInItsOwnMonthTest]])। ⓘ আগে বাতিল ফেরত নিজের মাস থেকেই উধাও হত, অথচ খাতায় সেই মাসে
     * ফেরত থাকে আর উল্টো দাখিলা বসে বাতিলের দিনে। তারিখ খাতার উল্টো সারির, না থাকলে বাতিলের দিন।
     */
    private static function cancelledReturns(array $f): Builder
    {
        return self::returnCancelledInRange(DB::table('sal_returns as d'), $f)
            ->selectRaw(self::bucket($f, 'COALESCE(rx.on_date, DATE(d.cancelled_at))').", NULL as invoice_id, d.customer_id as customer_id")
            ->selectRaw('0 as gross, 0 as discount, 0 as sold, -d.total as returned, 0 as collected')
            ->selectRaw('d.total - d.tax - d.cost_of_goods as profit')
            ->selectRaw('0 as sold_net, -'.SalesMetrics::returnNetSql('d').' as returned_net');
    }

    /** পণ্য ধরে — বাতিলের মাসে ফেরতের লাইনগুলো উল্টো */
    private static function cancelledReturnLines(array $f): Builder
    {
        return self::returnCancelledInRange(DB::table('sal_return_lines as l')->join('sal_returns as d', 'd.id', '=', 'l.sales_return_id'), $f)
            ->leftJoin('sal_invoice_lines as il', 'il.id', '=', 'l.sales_invoice_line_id')
            ->tap(fn ($q) => self::productFilters($q, $f))
            ->selectRaw(self::bucket($f, 'COALESCE(rx.on_date, DATE(d.cancelled_at))').", NULL as invoice_id, d.customer_id as customer_id, l.product_id as product_id, l.qty as qty")
            ->selectRaw('0 as gross, 0 as discount, 0 as sold, -(l.amount + l.tax) as returned, 0 as collected')
            ->selectRaw('l.amount - l.qty * COALESCE(il.unit_cost, 0) as profit')
            ->selectRaw('0 as sold_net, -l.amount as returned_net');
    }

    /** পাকা ফেরত, বা খাতায় বসার পরে বাতিল */
    private static function returnPostedOrBookedThenCancelled(Builder $q, array $f): void
    {
        $q->where(fn ($w) => $w->whereIn('d.status', DocumentStatus::POSTED)
            ->orWhere(fn ($c) => $c->where('d.status', DocumentStatus::CANCELLED)->whereExists(self::returnBooked($f))));
    }

    /** ফেরতটা কখনো খাতায় বসেছিল কি না — কেবল ফ্রি মালের ফেরত বা খসড়ায় বাতিল হলে বসেনি */
    private static function returnBooked(array $f): \Closure
    {
        return fn ($q) => $q->from('ledger_entries as bk')
            ->where('bk.company_id', $f['company_id'])
            ->where('bk.source_type', SalesReturn::drillSourceType())
            ->whereColumn('bk.source_id', 'd.id');
    }

    /** খাতায় বসার পরে বাতিল ফেরত, উল্টো দাখিলার দিন পরিসরে — দেয়াল আর কার বিক্রি আগের মতো */
    private static function returnCancelledInRange(Builder $q, array $f): Builder
    {
        return $q->leftJoinSub(
            DB::table('ledger_entries')
                ->where('company_id', $f['company_id'])
                ->where('source_type', SalesReturn::drillSourceType().':reversal')
                ->groupBy('source_id')
                ->selectRaw('source_id, MAX(trx_date) as on_date'),
            'rx',
            'rx.source_id',
            '=',
            'd.id',
        )
            ->where('d.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'd.branch_id'))
            ->tap(ReportEngine::dealerWall($f, 'd.customer_id'))
            ->whereNull('d.deleted_at')
            ->where('d.status', DocumentStatus::CANCELLED)
            ->whereExists(self::returnBooked($f))
            ->whereRaw('COALESCE(rx.on_date, DATE(d.cancelled_at)) BETWEEN ? AND ?', [$f['from'], $f['to']])
            ->tap(fn ($w) => self::whoFilters($w, $f, 'd.customer_id'));
    }

    /** @return list<string> আদায় আর রসিদ ভাউচার — গ্রাহকের নামে টাকা আসার কাগজ */
    private static function paymentSources(): array
    {
        return [Collection::drillSourceType(), Voucher::SOURCE_TYPES[Voucher::RECEIPT]];
    }

    /**
     * গ্রাহকের নামে টাকা আসা — খাতা থেকে, নিজের মাসে।
     *
     * ⛔ আগে পরে উল্টানো আদায় নিজের মাস থেকেই উধাও হত, আর উল্টানোর মাসে কিছুই দেখাত না — আগের মাসের ছাপা রিপোর্ট পরে
     * বদলে যেত (১৩ অক্টোবর ২০২৬, Sales লাইন-ধরা নিরীক্ষা)। ⭐ এখন খাতার মতো: আদায় নিজের মাসে থাকে, উল্টোটা
     * [[paymentReversals()]] উল্টানোর মাসে বিয়োগ করে — বিলের বাতিলের ([[cancellations()]]) একই নিয়ম।
     */
    private static function payments(array $f): Builder
    {
        return self::customerMoney(DB::table('ledger_entries as le'), $f)
            ->whereIn('le.source_type', self::paymentSources())
            ->where('le.credit', '>', 0)
            ->selectRaw(self::bucket($f, 'le.trx_date').", NULL as invoice_id, le.party_id as customer_id")
            ->selectRaw('0 as gross, 0 as discount, 0 as sold, 0 as returned, le.credit as collected, 0 as profit')
            ->selectRaw('0 as sold_net, 0 as returned_net');
    }

    /** ⭐ উল্টানো আদায় — উল্টো দাখিলার দিনে, বিয়োগ হয়ে ([[payments()]]) */
    private static function paymentReversals(array $f): Builder
    {
        $reversals = array_map(fn (string $s) => $s.':reversal', self::paymentSources());

        return self::customerMoney(DB::table('ledger_entries as le'), $f)
            ->whereIn('le.source_type', $reversals)
            ->where('le.debit', '>', 0)
            ->selectRaw(self::bucket($f, 'le.trx_date').", NULL as invoice_id, le.party_id as customer_id")
            ->selectRaw('0 as gross, 0 as discount, 0 as sold, 0 as returned, -le.debit as collected, 0 as profit')
            ->selectRaw('0 as sold_net, 0 as returned_net');
    }

    /** গ্রাহকের খতিয়ানের সারি — কোম্পানি, দুই দেয়াল, তারিখ আর কার বিক্রি */
    private static function customerMoney(Builder $q, array $f): Builder
    {
        return $q->join('customers as cu', 'cu.id', '=', 'le.party_id')
            ->where('le.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'le.branch_id'))
            ->tap(ReportEngine::dealerWall($f, 'le.party_id'))
            ->where('le.party_type', 'customer')
            ->whereBetween('le.trx_date', [$f['from'], $f['to']])
            ->tap(fn ($w) => self::whoFilters($w, $f, 'le.party_id'));
    }

    /** পণ্য ধরে — বিলের লাইন */
    private static function invoiceLines(array $f): Builder
    {
        return self::walled(DB::table('sal_invoice_lines as l')->join('sal_invoices as d', 'd.id', '=', 'l.sales_invoice_id'), $f)
            ->tap(fn ($q) => self::postedOrBookedThenCancelled($q, $f))
            // ⭐ সারির নিট — বিলের মাথার ছাড় আর রাউন্ডিংয়ের ভাগসহ, ভ্যাট বাদে ([[LineNetSale]])
            ->tap(fn ($q) => LineNetSale::joinBasis($q, (int) $f['company_id'], (string) $f['from'], (string) $f['to'], 'd'))
            ->tap(fn ($q) => self::productFilters($q, $f))
            ->selectRaw(self::bucket($f, 'd.trx_date').", d.id as invoice_id, d.customer_id as customer_id, l.product_id as product_id, l.qty as qty")
            ->selectRaw('l.qty * l.rate as gross, l.discount as discount')
            ->selectRaw('l.amount as sold, 0 as returned, 0 as collected')
            ->selectRaw('l.amount - l.tax - l.qty * l.unit_cost as profit')
            ->selectRaw(LineNetSale::sql('l', 'd').' as sold_net, 0 as returned_net');
    }

    /** পণ্য ধরে — ফেরতের লাইন; খরচ মূল বিলের লাইনের */
    private static function returnLines(array $f): Builder
    {
        return self::walled(DB::table('sal_return_lines as l')->join('sal_returns as d', 'd.id', '=', 'l.sales_return_id'), $f)
            ->leftJoin('sal_invoice_lines as il', 'il.id', '=', 'l.sales_invoice_line_id')
            ->tap(fn ($q) => self::returnPostedOrBookedThenCancelled($q, $f))
            ->tap(fn ($q) => self::productFilters($q, $f))
            ->selectRaw(self::bucket($f, 'd.trx_date').", NULL as invoice_id, d.customer_id as customer_id, l.product_id as product_id, -l.qty as qty")
            // ⓘ ফেরতের সারির `amount` ভ্যাট-বাদ ([[SalesReturnService]]) — "ফেরত" ভ্যাট-সহ, বিক্রির মতো; লাভে ভ্যাট আর বাদ নয়
            ->selectRaw('0 as gross, 0 as discount, 0 as sold, l.amount + l.tax as returned, 0 as collected')
            ->selectRaw('-(l.amount - l.qty * COALESCE(il.unit_cost, 0)) as profit')
            // ⓘ সারির `amount` আগেই ভ্যাট বাদে, বিলের ছাড়ের ভাগসহ ([[SalesReturnService::shareOfTheBill()]])
            ->selectRaw('0 as sold_net, l.amount as returned_net');
    }

    /** কোম্পানি, শাখার দেয়াল, তারিখ, মুছে-ফেলা বাদ, আর কার বিক্রি */
    private static function walled(Builder $q, array $f): Builder
    {
        return $q->where('d.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'd.branch_id'))
                ->tap(ReportEngine::dealerWall($f, 'd.customer_id'))
            ->whereNull('d.deleted_at')
            ->whereBetween('d.trx_date', [$f['from'], $f['to']])
            ->tap(fn ($q) => self::whoFilters($q, $f, 'd.customer_id'));
    }

    /**
     * গ্রাহক, এলাকা/পয়েন্ট, বিক্রয়কর্মী — গ্রাহকের এলাকা ধরে।
     *
     * ⓘ বিক্রয়কর্মী মানে এলাকার দায়িত্বে যিনি (`mdm_locations.assigned_to`) — "বিক্রয়কর্মী কেবল নিজের
     * ডিলার" নিয়মের একই উৎস। এলাকা তিন ধাপ পর্যন্ত ওপরে মেলানো হয় (পয়েন্ট → এরিয়া → জেলা)।
     */
    private static function whoFilters(Builder $q, array $f, string $customerColumn): void
    {
        $q->when(! empty($f['customer_id']), fn ($w) => $w->where($customerColumn, (int) $f['customer_id']));

        foreach (['location_id' => 'id', 'salesman_id' => 'assigned_to'] as $filter => $column) {
            if (empty($f[$filter])) {
                continue;
            }

            $want = (int) $f[$filter];

            $q->whereExists(fn ($e) => $e->from('customers as fc')
                ->leftJoin('mdm_locations as l1', 'l1.id', '=', 'fc.location_id')
                ->leftJoin('mdm_locations as l2', 'l2.id', '=', 'l1.parent_id')
                ->leftJoin('mdm_locations as l3', 'l3.id', '=', 'l2.parent_id')
                ->whereColumn('fc.id', $customerColumn)
                ->where(fn ($m) => $m->where("l1.{$column}", $want)
                    ->orWhere("l2.{$column}", $want)
                    ->orWhere("l3.{$column}", $want)));
        }
    }

    private static function productFilters(Builder $q, array $f): void
    {
        $q->join('inv_products as p', 'p.id', '=', 'l.product_id')
            ->when(! empty($f['product_id']), fn ($w) => $w->where('l.product_id', (int) $f['product_id']))
            ->when(! empty($f['brand_id']), fn ($w) => $w->where('p.brand_id', (int) $f['brand_id']))
            ->when(! empty($f['category_id']), fn ($w) => $w->where('p.category_id', (int) $f['category_id']));
    }
}
