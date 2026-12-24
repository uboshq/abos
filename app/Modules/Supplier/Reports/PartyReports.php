<?php

declare(strict_types=1);

namespace App\Modules\Supplier\Reports;

use App\Core\Engines\Report\ReportColumn;
use App\Core\Engines\Report\ReportDefinition;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\DocumentStatus;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * সরবরাহকারীর বকেয়া তালিকা ও বয়সভিত্তিক বিশ্লেষণ।
 *
 * দুইটাই লেজার থেকে গোনা, সরবরাহকারীর টেবিলের কোনো কলাম থেকে নয় —
 * তাই প্ল্যানের শর্তটা ("Statement-এর ব্যালেন্স Accounts-এর ledger-এর
 * সাথে মিলছে") সংজ্ঞা অনুযায়ীই সত্যি, মিলিয়ে দেখার দরকার পড়ে না।
 */
final class PartyReports
{
    /**
     * বয়সের ধাপগুলো — দিনে।
     *
     * ০–৩০, ৩১–৬০, ৬১–৯০, ৯০+। বাংলাদেশের পরিবেশনে শর্ত সাধারণত ৭ থেকে
     * ৩০ দিন, তাই প্রথম ধাপটাই "সময়মতো", আর ৯০ পেরোনো মানে সম্পর্কে
     * সমস্যা — ওটা আলাদা করে দেখা দরকার।
     *
     * @var list<int>
     */
    public const BUCKETS = [30, 60, 90];

    /** বিল-না-আসা মালের খাতগুলো (২১৬০ পরিবার), SQL-এর `IN`-এর জন্য — ⓘ খাত না থাকলে "0" */
    private static function notBilledIn(): string
    {
        return implode(',', array_map('intval', Supplier::goodsNotBilledAccountIds()));
    }

    public static function registerAll(ReportEngine $engine): void
    {
        $engine->register(self::payableList());
        $engine->register(self::ageing());
        $engine->register(self::paymentSchedule());
    }

    /**
     * কাকে কত দিতে বাকি।
     *
     * শূন্য বকেয়ার সরবরাহকারীরা বাদ: তালিকাটার প্রশ্নই "কাকে দিতে
     * হবে", আর যাদের কিছু দিতে হবে না তাদের সারি শুধু ভিড় বাড়ায়।
     */
    public static function payableList(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'supplier.payable_list',
            // ⛔ ওয়েবের দরজা যে চাবি দেখে, সেটাই — সূচি ও ফোন এখান থেকে পড়ে (২৭ সেপ্টেম্বর ২০২৬)
            permission: 'supplier.report',
            title: 'supplier::menu.payable_list',
            // ⭐ একজন সরবরাহকারী বেছেও (মালিক, ২৪ ডিসেম্বর ২০২৬: "প্রত্যেকটা দেখে ফিল্টারগুলো ঠিক করতে হবে")
            filters: ['date_range', 'branch', 'party_type', 'supplier_id'],
            groupBy: 'party_id',
            query: fn (array $f) => DB::table('ledger_entries')
                ->join('suppliers', 'suppliers.id', '=', 'ledger_entries.party_id')
                ->where('ledger_entries.company_id', $f['company_id'])
                ->where('ledger_entries.party_type', Supplier::drillSourceType())
                ->tap(ReportEngine::branchWall($f, 'ledger_entries.branch_id'))
                ->when($f['supplier_id'] ?? null, fn ($q, $supplier) => $q->where('ledger_entries.party_id', $supplier))
                /*
                 * পক্ষের ধরন ধরে ছাঁকা — "ট্রান্সপোর্টারদের কত দিতে হবে"।
                 *
                 * পরিকল্পনায় ডিপোর ছয়টা বিশেষ খতিয়ান চাওয়া হয়েছিল —
                 * ভাড়া গাড়ি, ট্রান্সপোর্ট ভেন্ডর, শ্রমিক ঠিকাদার, দালাল।
                 * ওরা সবাই **পক্ষ**, আর পক্ষের ধরন আগে থেকেই একটা খোলা
                 * তালিকা। ছয়টা আলাদা পর্দা বানালে সপ্তম ধরনটার দিন আবার
                 * কোড লিখতে হত; ছাঁকনি হলে কোম্পানি নিজে একটা ধরন যোগ
                 * করলেই তার খতিয়ান পেয়ে যায়।
                 */
                // ⭐ ধরন বাছা না থাকলে কেবল পণ্যের সরবরাহকারী — সেবাদাতা আলাদা (মালিক, ২ অক্টোবর ২০২৬); তাঁদের দেখতে ধরন বাছুন
                ->when($f['party_type_id'] ?? null,
                    fn ($q, $type) => $q->where('suppliers.party_type_id', $type),
                    fn ($q) => $q->whereIn('suppliers.id', Supplier::onlySuppliersIds()))
                // শুরুর তারিখ ধরা হয় না: বকেয়া একটা মুহূর্তের অবস্থা,
                // পরিসরের নয় — "কত দিন থেকে বাকি" প্রশ্নটা ageing-এর
                ->where('ledger_entries.trx_date', '<=', $f['to'])
                ->groupBy('ledger_entries.party_id', 'suppliers.code', 'suppliers.name_en', 'suppliers.name_bn')
                // ⛔ সারি থাকে কোনো একটা ঘর শূন্য না হলে — অগ্রিম আর বিল-না-আসা মাল সমান হলে দুটোই হারাত ([[ThePayableListNettedTheAdvancesTest]])
                ->havingRaw('SUM(CASE WHEN ledger_entries.account_id IN ('.self::notBilledIn().') THEN 0 ELSE ledger_entries.credit - ledger_entries.debit END) <> 0'
                    .' OR SUM(CASE WHEN ledger_entries.account_id IN ('.self::notBilledIn().') THEN ledger_entries.credit - ledger_entries.debit ELSE 0 END) <> 0')
                ->orderByRaw('SUM(ledger_entries.credit) - SUM(ledger_entries.debit) DESC')
                ->select([
                    'ledger_entries.party_id',
                    self::supplierName(),
                    // ড্রিল-ডাউনের জন্য source_type — প্রতিটা সারিতে একই,
                    // তাই ধ্রুবক হিসেবেই select করা। engine সারিগুলোকে
                    // সাধারণ অ্যারে হিসেবে দেখে, তাই কলামটা থাকতেই হবে।
                    DB::raw("'".Supplier::drillSourceType()."' as party_type_literal"),
                    /*
                     * ⭐ বিল হওয়া দেনা আর বিল-না-আসা মাল আলাদা ঘরে, দুইয়ের যোগ ঘরের "কোম্পানিকে দিতে হবে" (মালিক, ১৩ অক্টোবর ২০২৬:
                     * "int standard onuzayi koro" — GRNI জমে থাকা দায়, ট্রেড-প্রদেয় নয়; fe-র সিদ্ধান্ত;
                     * [[GoodsNotYetBilledAreAnAccrualNotATradePayableTest]])। ⓘ সারি থাকে দুইয়ের যোগ শূন্য না হলে।
                     */
                    /*
                     * ⛔ দেনা আর অগ্রিম আলাদা ঘরে (IAS 1 ¶৩২) — আগে অগ্রিম দেওয়া সরবরাহকারী ঋণাত্মক দেনা হয়ে মোটে মিশত: ১,০০০ দেনা আর
                     * ৬০০ অগ্রিমে তালিকার মোট ৪০০ (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[ThePayableListNettedTheAdvancesTest]]; গ্রাহকের তালিকার একই নিয়ম)।
                     */
                    DB::raw('GREATEST(SUM(CASE WHEN ledger_entries.account_id IN ('.self::notBilledIn().') THEN 0 ELSE ledger_entries.credit - ledger_entries.debit END), 0) as payable'),
                    DB::raw('GREATEST(SUM(CASE WHEN ledger_entries.account_id IN ('.self::notBilledIn().') THEN 0 ELSE ledger_entries.debit - ledger_entries.credit END), 0) as advance'),
                    DB::raw('SUM(CASE WHEN ledger_entries.account_id IN ('.self::notBilledIn().') THEN ledger_entries.credit - ledger_entries.debit ELSE 0 END) as not_billed'),
                ]),
            columns: [
                [
                    'key' => 'supplier_name',
                    'label' => 'supplier::field.supplier',
                    'type' => ReportColumn::DOCUMENT,
                    // নামটা ক্লিকযোগ্য — নিয়ম ১
                    'source_type' => 'party_type_literal',
                    'source_id' => 'party_id',
                ],
                ['key' => 'payable', 'label' => 'supplier::field.payable', 'type' => ReportColumn::MONEY],
                ['key' => 'not_billed', 'label' => 'supplier::field.goods_not_billed', 'type' => ReportColumn::MONEY],
                ['key' => 'advance', 'label' => 'supplier::field.advance_given', 'type' => ReportColumn::MONEY],
            ],
        );
    }

    /**
     * কত দিন ধরে বাকি।
     *
     * প্রতিটা এন্ট্রির বয়স তার নিজের তারিখ থেকে গোনা হয়, সরবরাহকারীর
     * শেষ লেনদেন থেকে নয়: একজনকে ছয় মাস ধরে বাকি রেখে গতকাল একটা
     * ছোট বিল দিলে পুরো বকেয়াটা "১ দিনের" হয়ে যেত।
     *
     * পরিশোধগুলো (ডেবিট) সবচেয়ে পুরনো ধাপ থেকে কাটা হয় — কাগজে-কলমেও
     * সেটাই নিয়ম, আর নাহলে পুরনো বকেয়া কখনো কমত না।
     */
    /**
     * পরিশোধের সময়সূচি — **"এই সপ্তাহে কার টাকা দিতে হবে"**।
     *
     * ── কেন এটা প্রদেয়ের তালিকা থেকে আলাদা ───────────────────────────
     * [[payableList]] বলে **কার কাছে কত** — পক্ষ ধরে, খতিয়ান থেকে। ⓘ
     * সেটা মাস শেষের প্রশ্ন।
     *
     * ⭐ রোজকার প্রশ্নটা অন্য: *"আজ-কাল কার টাকা দিতে হবে"* — আর তার
     * উত্তর **বিল ধরে, তারিখ ধরে**। মেয়াদের তারিখ খতিয়ানে থাকেই না,
     * থাকে বিলে (`pur_bills.due_on`) — তাই এই রিপোর্টটা বিল থেকে আসে।
     *
     * ── ⚠️ বকেয়ার সংজ্ঞা দুই জায়গায় — আর সেটা পাহারায় বাঁধা ──────────
     * আসল সংজ্ঞা [[PurchaseBill::dueAmount]]: **মোট বাদ শোধ, ঋণাত্মক
     * হলে শূন্য** (অতিরিক্ত শোধ বিলের বাকি নয়, সরবরাহকারীর অগ্রিম)।
     *
     * রিপোর্ট-ইঞ্জিন কলামে কেবল **চাবি** পড়ে, কোনো মেথড ডাকে না — তাই
     * সংখ্যাটা SQL-এ গুনতেই হয়। ⛔ দুইটা সংজ্ঞা রাখা যায় না, তাই
     * [[ThePaymentScheduleAgreesWithTheBillTest]] প্রতিটা বিলে দুইটা
     * মিলিয়ে দেখে — **আলাদা হলে লাল**।
     *
     * ⓘ শোধ গোনার সময় কেবল `DocumentStatus::POSTED` অবস্থার পরিশোধ —
     * হুবহু `Payment::posted()`-এর নিয়ম। বাতিল পরিশোধ বকেয়া কমায় না।
     *
     * ── ⚠️ তারিখহীন বিল লুকানো হয় না ────────────────────────────────
     * `due_on` খালি থাকতে পারে (শর্ত বসানো হয়নি এমন বিল)। নীরবে বাদ
     * দিলে **যোগফল প্রদেয়ের তালিকার সাথে মিলত না**, আর কেউ বুঝত না
     * কেন — সবচেয়ে খারাপ ধরনের অমিল।
     *
     * তাই ওগুলো তালিকায় থাকে, তারিখের ঘর খালি নিয়ে, আর **সবার শেষে**:
     * যার তারিখ নেই সে আজকের কাজ নয়, কিন্তু টাকাটা তো বাকিই।
     */
    public static function paymentSchedule(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'supplier.payment_schedule',
            // ⛔ ওয়েবের দরজা যে চাবি দেখে, সেটাই — সূচি ও ফোন এখান থেকে পড়ে (২৭ সেপ্টেম্বর ২০২৬)
            permission: 'supplier.report',
            title: 'supplier::menu.payment_schedule',
            // ⭐ একজন সরবরাহকারী বেছেও (মালিক, ২৪ ডিসেম্বর ২০২৬: "প্রত্যেকটা দেখে ফিল্টারগুলো ঠিক করতে হবে")
            filters: ['date_range', 'branch', 'party_type', 'supplier_id'],
            query: function (array $f) {
                /*
                 * ⛔ বিলের বাকি — বিলের নিজের সংজ্ঞায় — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
                 *
                 * ⚠️ আগে কেবল পরিশোধের সারি বাদ যেত: বিলের বিপরীতে ভাউচারে দেওয়া টাকা আর পাকা ফেরত সূচিতে বাকি
                 * থেকে যেত, অথচ সরবরাহকারীর খাতায় সেগুলো দেনা কমিয়েছে — সূচি আর খাতা দুই কথা বলত, আর সূচি
                 * দেখে টাকা দিলে দ্বিতীয়বার দেওয়া হত। ⓘ সংজ্ঞা একটাই, পরিশোধের পর্দা যা দেখে তাই।
                 */
                /*
                 * ⓘ কাঁচা SQL — সরবরাহকারী মডিউল ক্রয়কে চেনে না (ক্রয়ই সরবরাহকারীকে চেনে; উল্টো ঘোষণা চক্র হত)।
                 * শর্তগুলো [[PurchaseBill::scopeWithPaid()]]-এর হুবহু: পাকা পরিশোধ, বিলের বিপরীতে নিশ্চিত পরিশোধের ভাউচার,
                 * পাকা ফেরত — গোটা কোম্পানি ধরে, মোছাগুলো বাদ।
                 */
                $posted = "'".implode("','", DocumentStatus::POSTED)."'";
                $company = (int) $f['company_id'];
                /*
                 * ⛔ শোধও তারিখ পর্যন্ত — বিল "to" পর্যন্ত ধরা হত, অথচ পরের পরিশোধ, ভাউচার আর ফেরতও বাকি কমাত: ৩০ সেপ্টেম্বরের
                 * সূচিতে ৫ অক্টোবরের পরিশোধে বিল "শোধ" দেখাত (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[ThePaymentScheduleCountedLaterPaymentsTest]])।
                 */
                $asOf = DB::getPdo()->quote((string) $f['to']);
                $settled = "((select COALESCE(SUM(pl.amount), 0) from pur_payment_lines pl
                        join pur_payments p on p.id = pl.payment_id
                        where pl.purchase_bill_id = pur_bills.id and p.company_id = {$company}
                          and p.status in ({$posted}) and p.deleted_at is null and p.trx_date <= {$asOf})
                    + (select COALESCE(SUM(v.amount), 0) from vouchers v
                        where v.company_id = {$company} and v.type = '".Voucher::PAYMENT."'
                          and v.against_type = 'purchase_bill' and v.against_id = pur_bills.id
                          and v.status = '".DocumentStatus::CONFIRMED."' and v.deleted_at is null and v.trx_date <= {$asOf})
                    + (select COALESCE(SUM(t.total), 0) from pur_returns t
                        where t.purchase_bill_id = pur_bills.id and t.company_id = {$company}
                          and t.status in ({$posted}) and t.deleted_at is null and t.trx_date <= {$asOf}))";

                // GREATEST — [[PurchaseBill::dueAmount]]-এর ঋণাত্মক-ক্ল্যাম্প
                $due = 'GREATEST(pur_bills.total - pur_bills.ait_amount - pur_bills.vds_amount - '.$settled.', 0)';

                return DB::table('pur_bills')
                    ->join('suppliers', 'suppliers.id', '=', 'pur_bills.supplier_id')
                    ->where('pur_bills.company_id', $f['company_id'])
                    ->where('pur_bills.status', DocumentStatus::CONFIRMED)
                    ->whereNull('pur_bills.deleted_at')
                    ->tap(ReportEngine::branchWall($f, 'pur_bills.branch_id'))
                    ->when($f['supplier_id'] ?? null, fn ($q, $supplier) => $q->where('pur_bills.supplier_id', $supplier))
                    // ⭐ ধরন বাছা না থাকলে কেবল পণ্যের সরবরাহকারী (মালিক, ২ অক্টোবর ২০২৬)
                    ->when(
                        $f['party_type_id'] ?? null,
                        fn ($q, $type) => $q->where('suppliers.party_type_id', $type),
                        fn ($q) => $q->whereIn('suppliers.id', Supplier::onlySuppliersIds()),
                    )

                    /*
                     * ⚠️ শুরুর তারিখ ধরা হয় না — বকেয়া একটা **মুহূর্তের
                     * অবস্থা**, পরিসরের নয় ([[payableList]]-এ একই যুক্তি)।
                     */
                    ->where('pur_bills.trx_date', '<=', $f['to'])
                    ->whereRaw($due.' > 0')

                    /*
                     * তারিখ আগে, তারিখহীনরা শেষে — MySQL-এ `NULL` ডিফল্টে
                     * আগে আসে, তাই আলাদা করে পিছনে পাঠানো।
                     */
                    ->orderByRaw('pur_bills.due_on IS NULL')
                    ->orderBy('pur_bills.due_on')
                    ->orderBy('pur_bills.id')
                    ->select([
                        'pur_bills.due_on',
                        'pur_bills.document_no',
                        self::supplierName(),
                        DB::raw("'".Supplier::drillSourceType()."' as party_type_literal"),
                        'pur_bills.supplier_id as party_id',
                        DB::raw($due.' as due_amount'),
                    ]);
            },
            columns: [
                [
                    'key' => 'due_on',
                    'label' => 'purchase::field.due_on',
                    'type' => ReportColumn::DATE,
                    'width' => '8rem',
                ],
                [
                    'key' => 'document_no',
                    'label' => 'core.print.document_no',
                    'type' => ReportColumn::DOCUMENT,
                    'width' => '10rem',
                    'source_type' => 'party_type_literal',
                    'source_id' => 'party_id',
                ],
                ['key' => 'supplier_name', 'label' => 'supplier::field.supplier'],
                [
                    'key' => 'due_amount',
                    'label' => 'supplier::field.payable',
                    'type' => ReportColumn::MONEY,
                ],
            ],
        );
    }

    /**
     * বাকির বয়স — ⭐ FIFO-তে, আর অগ্রিম আলাদা ঘরে (পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬)।
     *
     * ── ⛔ কী ভুল ছিল ────────────────────────────────────────────────
     * ⚠️ প্রতিটা ধাপ ছিল সেই সময়ের **নিট** (জমা − খরচ): গত সপ্তাহের পরিশোধ "০–৩০ দিন" ঘর থেকে বাদ যেত, অথচ
     * টাকাটা শোধ করেছিল চার মাস পুরনো বিল। ফল — পুরনো বাকি বড় দেখাত, নতুন ঘর ঋণাত্মক। ⚠️ আর যাঁকে অগ্রিম
     * দেওয়া, তিনি ঋণাত্মক বাকি হয়ে মোটে মিশে যেতেন — মোট দেনা অগ্রিমের সমান কম দেখাত।
     *
     * ⭐ এখন: প্রতিটা ধাপে কেবল **জমা** (বিল), আর সব খরচ (পরিশোধ, ফেরত) সবচেয়ে পুরনো জমা থেকে মেটে।
     * জমার চেয়ে খরচ বেশি হলে বাকিটা "অগ্রিম" — ধাপ আর মোট দেনার বাইরে। ⓘ চারটা ধাপের যোগফল এখনো
     * "প্রদেয়"-র সমান।
     */
    public static function ageing(): ReportDefinition
    {
        return new ReportDefinition(
            key: 'supplier.ageing',
            // ⛔ ওয়েবের দরজা যে চাবি দেখে, সেটাই — সূচি ও ফোন এখান থেকে পড়ে (২৭ সেপ্টেম্বর ২০২৬)
            permission: 'supplier.report',
            title: 'supplier::menu.ageing',
            // ⭐ একজন সরবরাহকারী বেছেও (মালিক, ২৪ ডিসেম্বর ২০২৬: "প্রত্যেকটা দেখে ফিল্টারগুলো ঠিক করতে হবে")
            filters: ['date_range', 'branch', 'party_type', 'supplier_id'],
            groupBy: 'party_id',
            query: function (array $f) {
                $asOf = Carbon::parse($f['to']);

                // ⓘ এই সময়ের **জমা** — খরচ এখানে নয়, সেটা নিচে FIFO-তে মেটে
                // ⛔ বয়স (from, to] — ঘরের নামের মতো: ঠিক ৩০ দিনের বিল "০–৩০"-এ, ৯০-এরটা "৬১–৯০"-এ (Supplier নিরীক্ষা,
                // ১৩ অক্টোবর ২০২৬; [[AThirtyDaySupplierBillAgedAsThirtyOneTest]])
                $credits = function (?int $from, ?int $to) use ($asOf) {
                    $conditions = [];

                    if ($to !== null) {
                        $conditions[] = 'ledger_entries.trx_date >= '
                            .DB::getPdo()->quote($asOf->copy()->subDays($to)->toDateString());
                    }

                    if ($from !== null) {
                        $conditions[] = 'ledger_entries.trx_date < '
                            .DB::getPdo()->quote($asOf->copy()->subDays($from)->toDateString());
                    }

                    $where = $conditions === [] ? '1=1' : implode(' AND ', $conditions);

                    return "COALESCE(SUM(CASE WHEN {$where} THEN ledger_entries.credit ELSE 0 END), 0)";
                };

                [$b1, $b2, $b3] = self::BUCKETS;

                $sums = DB::table('ledger_entries')
                    ->join('suppliers', 'suppliers.id', '=', 'ledger_entries.party_id')
                    ->where('ledger_entries.company_id', $f['company_id'])
                    ->where('ledger_entries.party_type', Supplier::drillSourceType())
                    ->tap(ReportEngine::branchWall($f, 'ledger_entries.branch_id'))
                    ->when($f['supplier_id'] ?? null, fn ($q, $supplier) => $q->where('ledger_entries.party_id', $supplier))
                    /* একই ছাঁকনি — বয়সের তালিকাতেও প্রশ্নটা একই */
                    // ⭐ ধরন বাছা না থাকলে কেবল পণ্যের সরবরাহকারী (মালিক, ২ অক্টোবর ২০২৬)
                    ->when($f['party_type_id'] ?? null,
                        fn ($q, $type) => $q->where('suppliers.party_type_id', $type),
                        fn ($q) => $q->whereIn('suppliers.id', Supplier::onlySuppliersIds()))
                    ->where('ledger_entries.trx_date', '<=', $f['to'])
                    // ⛔ কেবল বিল হওয়া দেনা — বিল-না-আসা মাল জমে থাকা দায়, তার কোনো মেয়াদ নেই যা বয়স মাপে (মালিক, ১৩ অক্টোবর ২০২৬:
                    // "int standard onuzayi koro"; fe; [[GoodsNotYetBilledAreAnAccrualNotATradePayableTest]])
                    ->whereNotIn('ledger_entries.account_id', Supplier::goodsNotBilledAccountIds())
                    /*
                     * ⛔ তারিখ পর্যন্ত উল্টানো দাখিলা জোড়া ধরে বাদ, মূল আর উল্টো দুটোই (Supplier নিরীক্ষা, ১৩ অক্টোবর ২০২৬;
                     * [[ACancelledSupplierBillAgedTheOldDebtTest]])। ⚠️ আগে বাতিল বিলের উল্টো ডেবিট "পরিশোধ" হয়ে সবচেয়ে পুরনো দেনা
                     * কাটত আর মূল বিলটা নতুন বালতিতে থাকত; বাতিল পরিশোধের উল্টো ক্রেডিট নতুন বিল হয়ে বসত। ⓘ উল্টো সারি মূলের আয়না,
                     * তাই মোট দেনা বদলায় না।
                     */
                    ->where('ledger_entries.source_type', 'not like', '%:reversal')
                    ->whereNotExists(fn ($undo) => $undo->selectRaw('1')->from('ledger_entries as undo')
                        ->whereColumn('undo.company_id', 'ledger_entries.company_id')
                        ->whereColumn('undo.source_id', 'ledger_entries.source_id')
                        ->whereRaw("undo.source_type = CONCAT(ledger_entries.source_type, ':reversal')")
                        ->whereColumn('undo.id', '>', 'ledger_entries.id')
                        ->where('undo.trx_date', '<=', $f['to']))
                    ->groupBy('ledger_entries.party_id', 'suppliers.code', 'suppliers.name_en', 'suppliers.name_bn')
                    ->havingRaw('SUM(ledger_entries.credit) - SUM(ledger_entries.debit) <> 0')
                    ->select([
                        'ledger_entries.party_id',
                        self::supplierName(),
                        DB::raw($credits($b3, null).' as c90'),
                        DB::raw($credits($b2, $b3).' as c60'),
                        DB::raw($credits($b1, $b2).' as c30'),
                        DB::raw($credits(null, $b1).' as c0'),
                        DB::raw('COALESCE(SUM(ledger_entries.debit), 0) as paid'),
                    ]);

                /*
                 * ⭐ FIFO: খরচ আগে সবচেয়ে পুরনো ধাপ মেটায়, বাকিটা পরের ধাপে গড়ায়।
                 * ধাপ k-তে যা থাকে = max(0, জমা_k − max(0, খরচ − তার আগের সব ধাপের জমা))।
                 */
                $left = fn (string $credit, string $before) => "GREATEST({$credit} - GREATEST(a.paid - ({$before}), 0), 0)";
                $c90 = $left('a.c90', '0');
                $c60 = $left('a.c60', 'a.c90');
                $c30 = $left('a.c30', 'a.c90 + a.c60');
                $c0 = $left('a.c0', 'a.c90 + a.c60 + a.c30');
                $payable = "({$c90} + {$c60} + {$c30} + {$c0})";

                return DB::query()
                    ->fromSub($sums, 'a')
                    ->orderByRaw($payable.' DESC')
                    ->orderBy('a.party_id')
                    ->select([
                        'a.party_id',
                        'a.supplier_name',
                        DB::raw("'".Supplier::drillSourceType()."' as party_type_literal"),
                        DB::raw($c0.' as bucket_current'),
                        DB::raw($c30.' as bucket_30'),
                        DB::raw($c60.' as bucket_60'),
                        DB::raw($c90.' as bucket_90'),
                        DB::raw($payable.' as payable'),
                        // ⓘ জমার চেয়ে বেশি দেওয়া — অগ্রিম, দেনার মোটে মেশে না
                        DB::raw('GREATEST(a.paid - (a.c90 + a.c60 + a.c30 + a.c0), 0) as advance'),
                    ]);
            },
            columns: [
                [
                    'key' => 'supplier_name',
                    'label' => 'supplier::field.supplier',
                    'type' => ReportColumn::DOCUMENT,
                    'source_type' => 'party_type_literal',
                    'source_id' => 'party_id',
                ],
                ['key' => 'bucket_current', 'label' => 'supplier::field.bucket_current', 'type' => ReportColumn::MONEY],
                ['key' => 'bucket_30', 'label' => 'supplier::field.bucket_30', 'type' => ReportColumn::MONEY],
                ['key' => 'bucket_60', 'label' => 'supplier::field.bucket_60', 'type' => ReportColumn::MONEY],
                ['key' => 'bucket_90', 'label' => 'supplier::field.bucket_90', 'type' => ReportColumn::MONEY],
                ['key' => 'payable', 'label' => 'supplier::field.payable', 'type' => ReportColumn::MONEY],
                ['key' => 'advance', 'label' => 'supplier::field.advance_given', 'type' => ReportColumn::MONEY],
            ],
        );
    }

    /**
     * সরবরাহকারীর নাম — কোড সহ, ব্যবহারকারীর ভাষায়।
     *
     * SQL-এ ভাষা বাছা হয়, কারণ নামটা কোয়েরির অংশ; PHP-তে বাছলে প্রতিটা
     * সারির জন্য মডেল লাগত, আর engine সারিগুলোকে সাধারণ অ্যারে হিসেবেই
     * দেখে। CoreReports-এ খাতের নামের ক্ষেত্রেও একই সিদ্ধান্ত।
     */
    private static function supplierName(): Expression
    {
        $name = app()->getLocale() === 'bn'
            ? "COALESCE(NULLIF(suppliers.name_bn, ''), suppliers.name_en)"
            : 'suppliers.name_en';

        return DB::raw("CONCAT(suppliers.code, ' — ', {$name}) as supplier_name");
    }
}
