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
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * পথ ধরে বিক্রয় — NEXUS §২৮।
 *
 * ── কোন প্রশ্নের উত্তর ───────────────────────────────────────────────
 * *"কাউন্টারে কত, ডিলারের হাতে কত, অনলাইনে কত — আর কোন পথে ফেরত
 * বেশি?"* ⓘ ৩.৮২% মার্জিনে একটা পথের ছাড় বা ফেরত তার পুরো লাভ খেয়ে
 * ফেলতে পারে, আর গ্রাহক-ভিত্তিক তালিকায় সেটা ছড়িয়ে থাকে, চোখে পড়ে না।
 *
 * ── ⭐ পথটা কাগজের নিজের ঘর থেকে, গ্রাহকের ঘর থেকে নয় ─────────────────
 * গ্রাহকের পথ পরে বদলালে পুরনো মাসের সংখ্যা যেন না বদলায়
 * ([[CarriesTheSalesChannel]])।
 *
 * ── হিসাবের নিয়ম — [[SalesReports::byCustomer()]]-এর সাথে এক ─────────
 *   · খাতায় বসা বিল (`POSTED`) — খসড়া নয়, বাতিল নয়
 *   · বিল = [[SalesMetrics::billNetSql()]] — মোট − ভ্যাট − বিলে যোগ করা গাড়িভাড়া (ভ্যাট সরকারের টাকা, ভাড়া ৪৩৬০-এর আয়)
 *   · ফেরত — খাতায় বসা ফেরত, **নিজের তারিখে** (যে মাসে মাল ফিরল সে মাসেই
 *     বিক্রি কমে), আর পথ ফেরতের নিজের ঘর থেকে (যেটা বিলের পথই বয়)
 *
 * ⓘ ফেরত আলাদা কলামে, বিক্রি থেকে কেটে নয় — "কত বেচলাম" আর "কত ফিরল"
 * দুইটা আলাদা প্রশ্ন; শেষ কলামে নিট।
 *
 * ── ⭐ ক্রম নিট বিক্রিতে (fe, ২১ অক্টোবর ২০২৬; IFRS 15.51) ──────────────
 * "সবচেয়ে বড় পথ", অবদান % আর Top N — সব `net_after_returns` ("নিট বিক্রি (ভ্যাট ও ফেরত বাদে)") ধরে। আগে ফেরতের আগের বিল
 * ধরে সাজানো হত, তাই বেশি ফেরতের পথ উপরে বসত — ঠিক যে পথটা এই রিপোর্ট ধরতে চায়। ফেরতের আগের ঘরের চাবি `billed`
 * ("বিল (ভ্যাট বাদে, ফেরতের আগে)") — আগে তার নাম ছিল `net_sales`, অথচ অঙ্কটা নিট নয়।
 * ⓘ `gross` ("দাম (ছাড়ের আগে)") থাকে: ওটা ভ্যাটসহ মোট বিল নয়, দর × পরিমাণ — দাম − ছাড় দেখায় কোন পথের ছাড় লাভ খায়,
 * এই রিপোর্টের প্রশ্নটাই তাই।
 *
 * ⛔ পথহীন কাগজ বাদ পড়ে না — এক সারিতে জড়ো হয়। বাদ দিলে এই রিপোর্টের
 * যোগফল আর গ্রাহক-রিপোর্টের যোগফল আলাদা হত, আর মেলাতে গিয়ে কেউ ভাবত
 * হিসাব ভুল।
 */
final class SalesChannelReports
{
    public const KEY = 'sales.by_channel';

    /** অনুমতি — বিক্রয়ের বাকি রিপোর্টগুলোর একই চাবি। */
    public const PERMISSION = 'sales.report';

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::byChannel());
    }

    public static function byChannel(): ReportDefinition
    {
        return new ReportDefinition(
            key: self::KEY,
            title: 'sales::channel.report_title',
            filters: ['date_range', 'branch', 'customer_id', 'location_id', 'salesman_id'],
            groupBy: 'channel_id',
            rankBy: 'net_after_returns',
            permission: self::PERMISSION,
            query: fn (array $f) => DB::query()
                ->fromSub(self::movements($f), 'm')
                ->leftJoin('mdm_sales_channels as ch', 'ch.id', '=', 'm.channel_id')
                // ⚠️ লাইভ ONLY_FULL_GROUP_BY — নির্বাচিত প্রতিটা অ-যোগফল ঘর এখানে
                ->groupBy('m.channel_id', 'ch.name_en', 'ch.name_bn')
                ->orderByRaw('SUM(m.billed) - SUM(m.return_value) desc')
                ->select([
                    'm.channel_id',
                    self::channelName(),
                    DB::raw('SUM(m.invoice_count) as invoice_count'),
                    DB::raw('SUM(m.qty) as qty'),
                    DB::raw('SUM(m.gross) as gross'),
                    DB::raw('SUM(m.discount) as discount'),
                    DB::raw('SUM(m.billed) as billed'),
                    DB::raw('SUM(m.returned_qty) as returned_qty'),
                    DB::raw('SUM(m.return_value) as returns_value'),
                    DB::raw('SUM(m.billed) - SUM(m.return_value) as net_after_returns'),
                ]),
            columns: [
                ['key' => 'channel_name', 'label' => 'sales::channel.channel'],
                ['key' => 'invoice_count', 'label' => 'sales::channel.invoice_count'],
                ['key' => 'qty', 'label' => 'sales::channel.qty', 'type' => ReportColumn::QUANTITY],
                ['key' => 'gross', 'label' => 'sales::channel.gross', 'type' => ReportColumn::MONEY],
                ['key' => 'discount', 'label' => 'sales::channel.discount', 'type' => ReportColumn::MONEY],
                ['key' => 'billed', 'label' => 'sales::channel.billed', 'type' => ReportColumn::MONEY],
                ['key' => 'returned_qty', 'label' => 'sales::channel.returned_qty', 'type' => ReportColumn::QUANTITY],
                ['key' => 'returns_value', 'label' => 'sales::channel.returns', 'type' => ReportColumn::MONEY],
                ['key' => 'net_after_returns', 'label' => 'sales::channel.net_after_returns', 'type' => ReportColumn::MONEY],
            ],
        );
    }

    /**
     * বিল আর ফেরত — একই আকারের সারিতে, পাশাপাশি।
     *
     * ⓘ দুই অংশেই কোম্পানি, শাখা, তারিখ আর অবস্থার ছাঁকনি আলাদা করে বসে —
     * ⛔ বাইরের কোয়েরিতে বসালে ফেরতের সারি বিলের তারিখে ছাঁকা হত।
     *
     * @param  array<string, mixed>  $f
     */
    private static function movements(array $f): Builder
    {
        // ⓘ সাব-কোয়েরিতে প্লেসহোল্ডার নেই — SalesReports-এর মাথায় কারণ লেখা।
        // লাইনের টেবিলে company_id নেই; মাথার সারিটা নিচে কোম্পানি ধরে বাছা।
        $invoiceQty = '(select COALESCE(SUM(il.qty), 0) from sal_invoice_lines il
                where il.sales_invoice_id = i.id)';

        $returnQty = '(select COALESCE(SUM(rl.qty), 0) from sal_return_lines rl
                where rl.sales_return_id = r.id)';

        $invoices = DB::table('sal_invoices as i')
            ->where('i.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'i.branch_id'))
            ->tap(ReportEngine::dealerWall($f, 'i.customer_id'))->tap(fn ($q) => SalesFilters::who($q, $f, 'i.customer_id'))
            ->whereBetween('i.trx_date', [$f['from'], $f['to']])
            ->whereNull('i.deleted_at')
            ->whereIn('i.status', DocumentStatus::POSTED)
            ->select([
                'i.channel_id',
                DB::raw('1 as invoice_count'),
                DB::raw("{$invoiceQty} as qty"),
                DB::raw('i.subtotal as gross'),
                DB::raw('i.discount as discount'),
                DB::raw(SalesMetrics::billNetSql('i').' as billed'),
                DB::raw('0 as returned_qty'),
                DB::raw('0 as return_value'),
            ]);

        $returns = DB::table('sal_returns as r')
            ->where('r.company_id', $f['company_id'])
            ->tap(ReportEngine::branchWall($f, 'r.branch_id'))
            ->tap(ReportEngine::dealerWall($f, 'r.customer_id'))->tap(fn ($q) => SalesFilters::who($q, $f, 'r.customer_id'))
            ->whereBetween('r.trx_date', [$f['from'], $f['to']])
            ->whereNull('r.deleted_at')
            ->whereIn('r.status', DocumentStatus::POSTED)
            ->select([
                'r.channel_id',
                DB::raw('0 as invoice_count'),
                DB::raw('0 as qty'),
                DB::raw('0 as gross'),
                DB::raw('0 as discount'),
                DB::raw('0 as billed'),
                DB::raw("{$returnQty} as returned_qty"),
                DB::raw(SalesMetrics::returnNetSql('r').' as return_value'),
            ]);

        return $invoices->unionAll($returns);
    }

    /** পথের নাম — পথ না থাকলে "পথ বসানো হয়নি"। */
    private static function channelName(): Expression
    {
        $name = app()->getLocale() === 'bn'
            ? "COALESCE(NULLIF(ch.name_bn, ''), ch.name_en)"
            : 'ch.name_en';

        // ড্রাইভারকে দিয়ে উদ্ধৃতি — SELECT-এ `?` বাকি বাইন্ডিং এক ঘর সরিয়ে দেয়
        $none = DB::getPdo()->quote(__('sales::channel.none'));

        return DB::raw("COALESCE({$name}, {$none}) as channel_name");
    }
}
