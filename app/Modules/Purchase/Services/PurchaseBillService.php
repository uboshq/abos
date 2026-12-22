<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Engines\Approval\DocumentApproval;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\FinancialYear;
use App\Models\IssuedNumber;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\ReadsPackedQuantities;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseBillLine;
use App\Modules\Purchase\Models\PurchaseOrderLine;
use App\Modules\Purchase\Models\PurchaseReceipt;
use App\Modules\Purchase\Models\PurchaseReceiptLine;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Services\SupplierCreditWall;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ক্রয় বিল — কী দিতে হবে।
 *
 * ── এই ফাইলের কেন্দ্রীয় সিদ্ধান্ত ────────────────────────────────────
 * বিলটা নতুন করে মজুদ বাড়ায় না। মজুদ আগেই বেড়েছে, মাল বুঝে নেওয়ার দিন।
 * বিলের কাজ শুধু দায়টা সরানো:
 *
 *     Dr  প্রাপ্ত মাল, বিল আসেনি (2160)
 *     Cr  প্রদেয় হিসাব (2110, সরবরাহকারীর নামে)
 *
 * বিলে আবার মজুদ ডেবিট করলে একই মাল দুইবার সম্পদ হয়ে বসত, আর ব্যালেন্স
 * শিট ঠিক ততটাই বেশি দেখাত।
 *
 * ── ২১৬০ থেকে যা সরে তা চালানের দাম, বিলের দাম নয় ───────────────────
 * সরবরাহকারী প্রায়ই চালানের চেয়ে অন্য দরে বিল পাঠান। মাল নেওয়ার দিন
 * ২১৬০-এ যে টাকাটা বসেছিল সেটা চালানের দর ধরে, তাই সরাতেও হবে ঠিক সেই
 * টাকাটাই — নাহলে খাতটায় একটা অবশিষ্ট পড়ে থাকত যা কোনো চালানের নয়,
 * কোনো বিলেরও নয়, আর কেউ কোনোদিন খুঁজে পেত না।
 *
 * পার্থক্যটা তাই আলাদা করে দেখা যায়, আর সেটিংস চাইলে বিলটা আটকেও দেয়।
 */
final class PurchaseBillService
{
    use BringsInLots;
    use CalculatesLineTotals;
    use ChargesUnloading;
    use ReadsPackedQuantities;
    use ReadsTheRowUnderLock;

    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly PostingEngine $posting,
        private readonly StockService $stock,
        private readonly CostLayerService $costs,
        private readonly SettingsService $settings,
        private readonly DocumentApproval $approvals,
        private readonly OrderLineIntake $intake,
    ) {}

    /**
     * মাল বুঝে নেওয়ার কাগজ থেকে খসড়া বিল — যতটুকুর বিল এখনো হয়নি, ঠিক ততটুকু।
     *
     * ── ⭐ মালিকের নির্দেশ, ১৯ সেপ্টেম্বর ২০২৬ ─────────────────────────
     * *"Purchase Order দিলে Goods Received-এ ঐ নম্বর ধরে Goods Received
     * করবে, তখন অটো purchase invoice জেনারেট হবে — Direct Purchase-এও
     * অটো হয়।"* ⓘ তাই ক্রয় বিলের পাতা এখন কেবল তালিকা; বিল জন্মায়
     * মাল গ্রহণে ([[PurchaseReceiptService::confirmAndBill()]])।
     *
     * ⓘ সারিগুলো বিলের ফর্ম যেভাবে ভরত হুবহু সেভাবে (`bill/form.blade.php`-র
     * `$seed`): পরিমাণ = `unbilledQty()`, দর = মাল গ্রহণের দর, ছাড় শূন্য,
     * ভ্যাট পণ্যের নিজের হার। সরবরাহকারীর আসল বিলে দাম বা ছাড় আলাদা
     * হলে বিল খুলে সম্পাদনা (861ad66a-এর পর নিশ্চিত বিলও সম্পাদনা হয়)।
     *
     * ⛔ দুইবার বিল হয় না: `unbilledQty()` বাতিল-নয় এমন সব বিল বাদ দিয়ে
     * গোনে, আর কিছু বাকি না থাকলে `null` — আর [[resolveReceiptLine()]]
     * বাড়তি বিল এমনিতেও আটকায়। ⓘ ফ্রি মাল এখানে নেই — সেটা মাল গ্রহণেই
     * ভাণ্ডারে ঢুকেছে।
     */
    public function fromReceipt(PurchaseReceipt $receipt): ?PurchaseBill
    {
        $receipt->loadMissing(['lines', 'supplier.paymentTerm']);

        $lines = $receipt->lines
            ->filter(fn (PurchaseReceiptLine $line) => bccomp($line->unbilledQty(), '0', 4) > 0)
            ->map(fn (PurchaseReceiptLine $line) => [
                'product_id' => $line->product_id,
                'qty' => $line->unbilledQty(),

                /*
                 * ফ্রিও বিলের সারিতে — কেবল দেখানো আর ছাপার জন্য (সমন্বয়ক, ৩ অক্টোবর ২০২৬)।
                 *
                 * ⛔ মজুদ দ্বিতীয়বার ঢোকে না: ফ্রি মাল ঢুকেছে চালানেই (`purchase_receipt:free`), আর বিল
                 * ফ্রি তোলে কেবল চালান-ছাড়া সারিতে ([[bringInDirectLines()]] → [[bringInFree()]])।
                 * ⓘ আগের বিলে যতটুকু ফ্রি উঠেছে তা বাদ — বাকি অংশের দ্বিতীয় বিলে একই ফ্রি দুবার দেখাত।
                 * পাহারা: [[TheBillFromAReceiptForgotTheFreeGoodsTest]]।
                 */
                'free_qty' => $this->unbilledFree($line),

                /*
                 * ⛔ লেখা দর (ভ্যাটসহ) — চালান নিট রাখে, বিল নিজে নিট বের করে; জমা দর দিলে ভ্যাট দুইবার বাদ যেত (cb-র রিভিউ, B1;
                 * [[ABillFromAReceiptKeepsTheVatOnceTest]])। ⓘ জমা ভ্যাট থেকে, পণ্যের আজকের হার থেকে নয় ([[PurchaseReceiptLine::typedRate()]])।
                 */
                'rate' => $line->typedRate(),
                'discount' => '0',
                'tax' => null,
                'purchase_receipt_line_id' => $line->id,
            ])
            ->values()
            ->all();

        if ($lines === []) {
            return null;
        }

        $date = $receipt->trx_date->toDateString();

        return $this->create([
            'supplier_id' => $receipt->supplier_id,
            'warehouse_id' => $receipt->warehouse_id,
            'branch_id' => $receipt->branch_id,
            'trx_date' => $date,
            'received_on' => $date,
            'due_on' => $receipt->supplier?->dueDateFrom($date)->toDateString(),
            'narration' => __('purchase::message.bill_from_receipt', ['no' => $receipt->document_no]),
        ], $lines);
    }

    /** চালানের সারির যে ফ্রি এখনো কোনো চালু বিলে ওঠেনি — মূল এককে */
    private function unbilledFree(PurchaseReceiptLine $line): string
    {
        $billed = (string) ($line->billLines()
            ->whereHas('bill', fn ($q) => $q->where('status', '<>', DocumentStatus::CANCELLED))
            ->sum('free_qty') ?: '0');

        $left = bcsub((string) $line->free_qty, $billed, 4);

        return bccomp($left, '0', 4) > 0 ? $left : '0';
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function create(array $data, array $lines): PurchaseBill
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.no_lines')]);
        }

        return DB::transaction(function () use ($data, $lines) {
            $trxDate = Carbon::parse($data['trx_date'] ?? now());
            $year = $this->resolveFinancialYear($trxDate);

            $supplierId = (int) $data['supplier_id'];
            $this->assertBillNoIsFree($supplierId, $data['supplier_bill_no'] ?? null);

            /*
             * ── বিলের নম্বর — পর্দা থেকেও আসতে পারে ──────────────────
             *
             * ⭐ কাউন্টারের ঘরটা `NumberSeriesEngine::preview()` দিয়ে আগে
             * থেকে ভরা থাকে, আর দরকারে বদলানো যায় (মালিকের নকশার
             * `Pur. INV No.`)। ⓘ বিক্রয়ের দিকে এই যন্ত্রটা ৩ সেপ্টেম্বর
             * থেকে চলছে; এখানে হুবহু সেটাই, `INV`-এর বদলে `PBL`।
             *
             * ⚠️ **পর্দার ভরে রাখা নম্বর "হাতে লেখা" নয়** — ওটা সিরিজেরই।
             * ⛔ `isNextNumber()` না দেখলে যা ঘটত (বিক্রয়ে ঘটেছিল, মাপা):
             * ব্যবহারকারী কিছু না বদলে সেভ করলে সিরিজ **এক ধাপও এগোত না**,
             * আর দিনের দ্বিতীয় বিলে ডাটাবেসের ইউনিক ইনডেক্সে ৫০০।
             *
             * ⓘ সত্যিকারের হাতে-লেখা নম্বরে আচরণ আগের মতোই — সিরিজ ছোঁয়া
             * হয় না, কারণ পুরনো কাগজের নম্বর বসালে সিরিজে ফাঁক পড়া উচিত নয়।
             *
             * ⚠️ অনন্যতা ট্রানজেকশনের **ভিতরে** দেখা হয়; বাইরে দেখলে দুইটা
             * কাউন্টার একই নম্বর নিয়ে দুইজনেই পাশ করে যেত। ⓘ শেষ পাহারা
             * তবু ডাটাবেসের ইউনিক ইনডেক্স — এই যাচাইটা কেবল মানুষকে একটা
             * পড়ার মতো বার্তা দেয়, ৫০০ পাতার বদলে।
             */
            $given = trim((string) ($data['document_no'] ?? ''));

            // ⭐ শাখার দেয়াল ছাড়া, কোম্পানির দেয়াল রেখে — নম্বর পুরো কোম্পানিতে একটাই (পুরো ERP অডিট, ক্রয় ⚠️৮, ৬ অক্টোবর ২০২৬)
            if ($given !== '' && PurchaseBill::acrossBranches()->where('document_no', $given)->exists()) {
                throw ValidationException::withMessages([
                    'bill_no' => __('purchase::validation.bill_no_taken', ['no' => $given]),
                ]);
            }

            /*
             * ⛔ কাগজের শাখা মালের গুদামের শাখা — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
             * ⚠️ আগে শাখা আসত হেডারের বাছাই থেকে, আর মাল ঢুকত বিলের গুদামে — শাখা A বাছা থাকতে শাখা B-র
             * গুদামে মাল কিনলে দেনা আর মজুদের দাখিলা A-তে, মাল B-তে; দুই শাখার খাতাই ভুল। ⓘ চালান
             * ([[PurchaseReceiptService]]) আগে থেকেই এভাবে চলে; গুদাম না থাকলে আগের মতোই।
             */
            $branchId = $this->branchForBill($data['warehouse_id'] ?? null, $lines) ?? $data['branch_id'] ?? CompanyContext::branchId();
            $branchId = $branchId === null ? null : (int) $branchId;

            // ⛔ নম্বরও বিলের শাখার সিরিজে, উপরের শাখার নয় — RCV-0143 / মালিক: *"কোনোভাবেই অন্য শাখায় নয়"* (ec, ১৯ অক্টোবর ২০২৬)
            $documentNo = match (true) {
                $given === '' => $this->freeSeriesNumber($branchId),
                $this->numbers->isNextNumber('PBL', $given) => $this->freeSeriesNumber($branchId),
                default => $given,
            };

            $bill = PurchaseBill::create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $branchId,
                'financial_year_id' => $year->id,
                'document_no' => $documentNo,
                'supplier_id' => $supplierId,
                'warehouse_id' => $data['warehouse_id'] ?? null,
                'trx_date' => $trxDate->toDateString(),
                'due_on' => $data['due_on'] ?? null,

                /*
                 * ⭐ পরিশোধের শর্ত — মালিকের `Payment Terms`।
                 *
                 * ⚠️ তারিখটা (`due_on`) **বসার সময়েই পাকা**, পরে আর গোনা
                 * হয় না। ⛔ নাহলে পুরনো বিল খুললে আজকের মাস ধরে নতুন
                 * তারিখ দেখাত, আর বকেয়ার তালিকা নীরবে বদলে যেত।
                 *
                 * ⓘ ধরনটা আলাদা রাখা হয় কারণ তারিখ **কেন** সেই তারিখ তা
                 * তারিখ নিজে বলে না — নগদ আর COD-র তারিখ এক হতে পারে।
                 */
                'payment_term' => $data['payment_term'] ?? null,

                'supplier_bill_no' => $data['supplier_bill_no'] ?? null,
                // ⭐ সাপ্লায়ারের চালান নম্বর — একই চালান আবার এলে সতর্কতা, থামা নয় ([[challanSeenBefore()]]; 12 Dec 2026)
                'supplier_challan_no' => self::challanOf($data, null),

                // ⭐ উৎসে কর্তন — টাকার অঙ্ক, হার নয় (হার বদলায়); খাতায় বসে পাকা হলে ([[postToLedger()]]; হিসাব #১)
                'ait_amount' => self::withheldField($data, 'ait_amount'),
                'vds_amount' => self::withheldField($data, 'vds_amount'),

                /*
                 * ⭐ যেদিন মাল এল — খতিয়ানের তারিখ নয়, মজুদের।
                 *
                 * ⓘ খালি হলে সেবা নিজেই `trx_date` ধরে
                 * ([[bringInDirectLines()]]), তাই পুরনো প্রতিটা ডাক
                 * অবিকল আগের মতো চলে।
                 */
                'received_on' => $data['received_on'] ?? null,

                /*
                 * ── আমদানি চালান ────────────────────────────────────
                 *
                 * ⚠️ পাঁচটাই ঐচ্ছিক, আর দেশের ভিতরের ক্রয়ে পাঁচটাই খালি।
                 * ⓘ কিন্তু আমদানিতে ব্যাংক ও কাস্টমস **এই নম্বরগুলো ধরেই**
                 * কাগজ খোঁজে, আর আগে ওগুলোর কোনো ঘর ছিল না — তাই হয়
                 * `narration`-এ গদ্য হয়ে বসত, নয়তো বসতই না।
                 *
                 * ⛔ ঘরগুলো কেবল **রাখে**: শুল্ক বা বন্দর খরচ পণ্যের
                 * ক্রয়মূল্যে যোগ হয় না, ঠিক যেমন ভাড়াও হয় না। ⓘ পর্দাতেও
                 * সেটা লেখা আছে, নাহলে কেউ ধরে নিতেন landed cost হয়ে গেছে।
                 */
                'lc_no' => $data['lc_no'] ?? null,
                'be_no' => $data['be_no'] ?? null,
                'be_date' => $data['be_date'] ?? null,
                'vessel' => $data['vessel'] ?? null,
                'port_of_entry' => $data['port_of_entry'] ?? null,

                /*
                 * ── যে গাড়িটা মাল নিয়ে এল ────────────────────────────
                 *
                 * ⓘ চারটাই ঐচ্ছিক — নিজের গাড়িতে মাল এলে ভাড়াও নেই,
                 * বাহকও নেই।
                 *
                 * ⚠️ `carrier_id` আর `carrier_name` দুইটাই রাখা হয়:
                 * নিয়মিত পরিবহনকারী একটা পক্ষ (তার খাতায় দেনা জমে),
                 * কিন্তু একবারের ভাড়া গাড়িকে পক্ষ বানালে মাস্টার
                 * তালিকা আবর্জনায় ভরে যেত — তখন নামটাই একমাত্র তথ্য।
                 *
                 * ⭐ ভাড়াটা এখন সত্যিই ক্রয়মূল্যে ঢোকে — ২৪ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ এখানে আগে লেখা ছিল *"ভাড়াটা কেবল রাখা হয়, এখনো
                 * ক্রয়মূল্যে ঢোকে না — ওটা আলাদা কাজ"*। ⭐ সেই আলাদা
                 * কাজটাই হয়ে গেছে: [[bringingInShares()]] টাকার
                 * অনুপাতে ভাগ করে স্তরে বসায়, আর [[postBringingIn()]]
                 * ঠিক ততটাই খতিয়ানে বসায়।
                 *
                 * ⚠️ নিশ্চিত করার সময় ভাগটা হয়, লেখার সময় নয় — খসড়া
                 * বিলে কোনো স্তরই বসে না, তাই ভাগ করার কিছু নেই।
                 */
                'carrier_id' => $data['carrier_id'] ?? null,
                'carrier_name' => $data['carrier_name'] ?? null,
                'transport_cost' => $data['transport_cost'] ?? 0,
                // ⭐ অন্যান্য খরচ — ভাড়ার সাথে একই আনার খরচে ([[bringingInCost()]]; নমুনা v6 গ, ২১ নভেম্বর ২০২৬)
                'other_cost' => self::otherCostOf($data, '0'),
                // ⭐ আমদানির শুল্ক আর সিএন্ডএফ/খালাস — মালের দামে ([[importCost()]]; ক্রয়ের ফ্যাক্টরি ভাগ, ২২ ডিসেম্বর ২০২৬)
                'import_duty' => self::otherCostOf($data, '0', 'import_duty'),
                'clearing_cost' => self::otherCostOf($data, '0', 'clearing_cost'),
                'vehicle_no' => $data['vehicle_no'] ?? null,
                'driver_name' => $data['driver_name'] ?? null,

                'narration' => $data['narration'] ?? null,
                'status' => DocumentStatus::DRAFT,
                'created_by' => auth()->id(),
            ]);

            $this->replaceLines($bill, $lines);

            IssuedNumber::query()
                ->where('document_no', $documentNo)
                ->whereNull('source_id')
                ->update([
                    'source_type' => PurchaseBill::drillSourceType(),
                    'source_id' => $bill->id,
                ]);

            return $bill->fresh(['lines']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function update(PurchaseBill $bill, array $data, array $lines, bool $repost = false): PurchaseBill
    {
        /*
         * ⭐ নিশ্চিত বিল সম্পাদনা — কেবল `$repost` বলা থাকলে, ১৮ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ কেন পতাকাটা লাগল ─────────────────────────────────────
         * মালিকের সিদ্ধান্তে super admin নিশ্চিত বিলও বদলাতে পারেন। ⚠️ কিন্তু
         * ঐ বিলের দাখিলা খাতায় বসে আছে আর মাল গুদামে ঢুকে গেছে — কেবল
         * সারিগুলো বদলে দিলে **কাগজ বদলাত, খাতা নয়**, আর দুইটা নীরবে
         * আলাদা হয়ে যেত।
         *
         * ⓘ তাই এখানে বাতিলের **উল্টানো** আর নিশ্চিতের **বসানো** দুইটাই
         * একসাথে চলে: পুরনোটা উল্টে যায়, নতুনটা বসে, অবস্থা নিশ্চিতই থাকে।
         *
         * ⚠️ পতাকাটা ডিফল্টে `false`, আর সেটাই নিরাপদ দিক: কেউ ভুলে গেলে
         * পুরনো নিয়মই চলে (খসড়া ছাড়া সম্পাদনা নেই), উল্টোটা নয়।
         */
        if ($repost && $bill->status === DocumentStatus::CONFIRMED) {
            return $this->updatePosted($bill, $data, $lines);
        }

        $this->assertEditable($bill);

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.no_lines')]);
        }

        return DB::transaction(function () use ($bill, $data, $lines) {
            // ⛔ তালা, তারপর "এখনো খসড়া?" আবার — পাশের ট্যাবে পাকা হয়ে গেলে পাকা বিলের লাইন মুছে নতুন লেখা হত, খাতা আর মজুদ পুরনো
            // লাইনে (Purchase নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[AnEditLandedOnAConfirmedPaperTest]])
            $this->lockFresh($bill);
            $this->assertEditable($bill);

            $trxDate = Carbon::parse($data['trx_date'] ?? $bill->trx_date);

            $billNo = $data['supplier_bill_no'] ?? null;

            if ($billNo !== $bill->supplier_bill_no) {
                $this->assertBillNoIsFree($bill->supplier_id, $billNo, $bill->id);
            }

            $bill->update([
                'warehouse_id' => $this->warehouseKept($bill, $data),
                // ⛔ গুদাম বদলালে শাখাও — create()-এর একই নিয়ম (পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬)
                'branch_id' => $this->branchForBill($this->warehouseKept($bill, $data), $lines) ?? $bill->branch_id,
                'trx_date' => $trxDate->toDateString(),
                'due_on' => $data['due_on'] ?? null,
                'supplier_bill_no' => $billNo,
                // ⓘ ঘরটা না পাঠালে (API, পুরনো ফর্ম) আগেরটাই থাকে
                'supplier_challan_no' => self::challanOf($data, $bill->supplier_challan_no),
                'ait_amount' => self::withheldField($data, 'ait_amount'),
                'vds_amount' => self::withheldField($data, 'vds_amount'),
                'narration' => $data['narration'] ?? null,
                // ⓘ ঘরটা না পাঠালে (API, পুরনো ফর্ম) আগের অঙ্কই থাকে — খালি মানে শূন্য নয়
                'other_cost' => self::otherCostOf($data, (string) ($bill->other_cost ?? '0')),
                'import_duty' => self::otherCostOf($data, (string) ($bill->import_duty ?? '0'), 'import_duty'),
                'clearing_cost' => self::otherCostOf($data, (string) ($bill->clearing_cost ?? '0'), 'clearing_cost'),
                'financial_year_id' => $this->resolveFinancialYear($trxDate)->id,
            ]);

            $this->replaceLines($bill, $lines);

            return $bill->fresh(['lines']);
        });
    }

    /**
     * ⭐ খসড়া বিলের আনলোডিং — সরাসরি ক্রয়ের পর্দা আর বিলের পাতা থেকে (মালিক, ১৮ নভেম্বর ২০২৬: "ওকে"; [[ChargesUnloading]])।
     *
     * ⓘ কেবল চালান-ছাড়া সারির মালের জন্য — চালান ধরে আসা মালের আনলোডিং চালানেই বসেছে। ⛔ কেবল খসড়ায়।
     *
     * @param  array<string, mixed>  $data
     * @param  array<int|string, mixed>  $rates  সারির id → হাতের কার্টনপ্রতি দর (খালি = সমান ভাগ); না পাঠালে সারির আগের দর
     */
    public function setUnloading(PurchaseBill $bill, array $data, array $rates = []): PurchaseBill
    {
        return DB::transaction(function () use ($bill, $data, $rates) {
            $this->lockFresh($bill);

            if ($bill->status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'unload_mode' => __('supplier::labour.only_draft', ['no' => $bill->document_no]),
                ]);
            }

            $direct = $bill->lines()->whereNull('purchase_receipt_line_id')->get();

            foreach ($direct as $line) {
                if (! array_key_exists($line->id, $rates) && ! array_key_exists((string) $line->id, $rates)) {
                    continue;
                }

                $given = $rates[$line->id] ?? $rates[(string) $line->id] ?? null;
                $line->forceFill([
                    'unload_rate' => $given === null || $given === '' || ! is_numeric($given) || bccomp((string) $given, '0', 4) < 0
                        ? null : bcadd((string) $given, '0', 4),
                ])->save();
            }

            $this->stampUnloading($bill, $bill->lines()->whereNull('purchase_receipt_line_id')->get(), 'qty', $data + ['unload_mode' => null]);

            return $bill->fresh(['lines']);
        });
    }

    /**
     * বিলটা খাতায় বসানো — দায় সরবরাহকারীর নামে যায়।
     */
    public function confirm(PurchaseBill $bill, ?string $payingNow = null): PurchaseBill
    {
        if ($bill->status !== DocumentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'status' => __('purchase::validation.only_draft_confirms', ['no' => $bill->document_no]),
            ]);
        }

        $bill->loadMissing('lines.receiptLine');

        if ($bill->lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.no_lines')]);
        }

        /*
         * ⛔ সরবরাহকারীর বাকির দেয়াল — সইয়ের **আগে** (মালিক, ১৮ নভেম্বর ২০২৬; [[SupplierCreditWall]])। ⓘ সীমা পেরোনো বিল সইকারীর
         * কাছে যায় না — সই পেয়েও পাকা হত না। ⓘ সরাসরি ক্রয়ের পর্দা এখনই-দেওয়া টাকা পাঠায়; সইয়ের পরে শেষ হওয়া সরাসরি ক্রয়ে
         * সেটা সইয়ের সারিতে রাখা ([[DirectPurchaseService::paidOnTheScreen()]])।
         */
        $payingNow ??= app(DirectPurchaseService::class)->paidOnTheScreen($bill);
        $newCredit = $this->newCreditOf($bill);
        $supplier = Supplier::query()->withoutGlobalScopes()->where('company_id', $bill->company_id)->find($bill->supplier_id);

        if ($supplier !== null) {
            app(SupplierCreditWall::class)->assertRoom($supplier, $newCredit, $payingNow);
        }

        // ছক বসানো থাকলে সই আগে, খতিয়ান পরে — লেনদেনের বাইরে, কারণ
        // অপেক্ষা করা মানে কিছুই না বসা, আধা-বসা নয়।
        $print = $this->approvals->assertClear(
            document: $bill,
            module: 'purchase',
            action: 'bill',
            field: 'status',
            amount: (string) $bill->total,
            reason: $bill->narration,
        );

        return DB::transaction(function () use ($bill, $print, $payingNow, $newCredit) {
            /*
             * ⛔ বিলের সারিতে তালা, অবস্থা তাজা — abos-63-এর তালিকা (abos-bb-র নিরীক্ষার বাকি), ২ অক্টোবর ২০২৬
             * ([[ThePurchaseBillWasConfirmedFromTwoTabsTest]])। ⓘ উপরের "খসড়া কি না" হাতের কপি থেকে: দুই ট্যাব থেকে
             * একই বিল নিশ্চিত হলে দ্বিতীয়টাও মাল আবার ঢোকাতে আর খাতায় আবার বসাতে যেত।
             */
            $this->lockFresh($bill);

            if ($bill->status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => __('purchase::validation.only_draft_confirms', ['no' => $bill->document_no]),
                ]);
            }

            // ⛔ যাচাই আর তালার মাঝে কাগজ বদলালে কিছুই খাতায় নয় ([[DocumentApproval::assertUnchangedSince()]], ১৩ অক্টোবর ২০২৬)
            $this->approvals->assertUnchangedSince($bill, $print, 'status');

            // ⛔ দেয়াল আবার, সরবরাহকারীর সারিতে তালা দিয়ে — দুই টেবিলের দুই বিল একা একা ভিতরে, মিলে বাইরে, এমন নয় (১৮ নভেম্বর ২০২৬)
            app(SupplierCreditWall::class)->assertRoomLocked((int) $bill->supplier_id, $newCredit, $payingNow);

            /*
             * ⓘ আনলোডিং বাছা থাকলে পূর্ণ কি না — সরাসরি ক্রয়ের পর্দা বাছাই বাধ্যতামূলক করে ([[DirectPurchaseService::complete()]]);
             * অন্য পথের বিল (চালান ধরে) আনলোডিং চালানেই দেয়, তাই এখানে বাছাই না থাকলে থামা নয়।
             */
            if (filled($bill->unload_mode)) {
                app(\App\Modules\Supplier\Services\LabourCost::class)->assertComplete($bill, 'unload_', 'unloading');
            }

            $this->bringInDirectLines($bill);
            $this->postToLedger($bill);
            $this->applySalesPrices($bill);

            $bill->update(['status' => DocumentStatus::CONFIRMED]);

            // ⭐ সইয়ের জন্য থামা সরাসরি ক্রয়ের বাকিটা — উপহার, ক্রয়দর, পর্দায় দেওয়া টাকা (১৩ অক্টোবর ২০২৬; [[DirectPurchaseService::finishAfterTheSignature()]])
            app(DirectPurchaseService::class)->finishAfterTheSignature($bill);

            return $bill->fresh(['lines']);
        });
    }

    /**
     * ⭐ এই বিল সরবরাহকারীর বাকি কতটা **বাড়ায়** — দেয়ালের অঙ্ক ([[SupplierCreditWall]], ১৮ নভেম্বর ২০২৬)।
     *
     * ⓘ দেনায় যা বসে (মোট − উৎসে কাটা, [[postToLedger()]]) থেকে বিল-না-আসা মালের যতটা সরে (চালানের দরে) — চালান থেকে আসা বিল
     * মূল্যটা GRNI থেকে দেনায় সরায় মাত্র, তাই কেবল দামের ফারাকটুকু নতুন বাকি। চালান ছাড়া সারি পুরোটাই নতুন। ঋণাত্মক = বাকি কমে।
     */
    public function newCreditOf(PurchaseBill $bill): string
    {
        $bill->loadMissing('lines.receiptLine');

        $fromReceipts = '0';

        foreach ($bill->lines as $line) {
            if ($line->receiptLine !== null) {
                $fromReceipts = bcadd($fromReceipts, bcmul((string) $line->qty, (string) $line->receiptLine->rate, 4), 4);
            }
        }

        return bcsub(bcsub((string) $bill->total, $bill->withheldAmount(), 4), $fromReceipts, 4);
    }

    /**
     * চালান ছাড়া আসা মাল — গুদামে ঢোকে, আর দামটাও সাথে ঢোকে।
     *
     * ── কেন বিলও মাল ঢোকায় ──────────────────────────────────────────
     * মালিকের সিদ্ধান্ত: ডিপোতে অনেক সময় মাল আর বিল একসাথেই আসে, তখন
     * আলাদা করে "মাল বুঝে নেওয়া"র কাগজ বানানো বাড়তি কাজ। কিন্তু তাহলে
     * বিলকেই মালটা ঢোকাতে হবে — নইলে খতিয়ানে মজুদ বাড়ত আর গুদামে
     * কিছুই ঢুকত না, যেটা পর্দা চালিয়ে দেখতে গিয়ে ধরা পড়েছিল।
     *
     * যে লাইনের পেছনে চালান আছে সেটা এখানে বাদ — ওই মাল আগেই ঢুকেছে,
     * আর তার দামও আগেই স্তরে বসেছে। দুইবার ঢোকালে গুদামে দ্বিগুণ মাল
     * দেখাত।
     */
    private function bringInDirectLines(PurchaseBill $bill): void
    {
        $direct = $bill->lines->filter(fn (PurchaseBillLine $line) => $line->receiptLine === null);

        if ($direct->isEmpty()) {
            return;
        }

        $warehouse = $this->warehouseFor($bill);

        /*
         * ── মালটা কোন দিনে গুদামে বসবে ─────────────────────────────
         *
         * ⭐ গাড়ি যেদিন এল সেদিন — বিলের তারিখে নয়। ⓘ মিল ২ তারিখে বিল
         * কাটে, ট্রাক পৌঁছায় ৫ তারিখে, আর মজুদের প্রশ্নটা ট্রাকের।
         *
         * ⛔ খতিয়ানটা এতে বদলায় না, আর বদলানোর কথাও নয়: টাকার দায়
         * বিলের তারিখে জন্মায়। ⚠️ দুইটা এক করলে যেকোনো একটা মিথ্যা হত —
         * হয় সরবরাহকারীর খাতা মিলত না, নয় মাস-শেষের মজুদ।
         *
         * ⓘ ঘরটা খালি থাকলে আগের নিয়মই, হুবহু।
         */
        $movedOn = $bill->received_on ?? $bill->trx_date;

        /*
         * ⭐ আনার খরচের ভাগ — লুপের **আগে**, একবারে গোটা তালিকা।
         *
         * ⚠️ সারি ধরে ধরে ভাগ করলে যোগফল ভাড়ার সমান হত না: প্রতিটা
         * ভাগে চার ঘরে কাটা পড়ে, আর বিশ সারিতে কয়েক পয়সা হারাত।
         * ⛔ ঐ পয়সাগুলো খতিয়ানে ঠিকই বসত (ওখানে গোটা ভাড়াটা), তাই
         * মজুদের খাতা আর হিসাবের খাতা আলাদা হয়ে যেত — নীরবে, আর
         * মাস শেষে।
         */
        $shares = $this->bringingInShares($bill, $direct);

        /*
         * ⭐ আনলোডিংয়ের ভাগ — কার্টন ধরে, হাতের দর আগে (মালিক, ১৮ নভেম্বর ২০২৬; [[UnloadingSplit]])। ⓘ সারিতে লেখা হয় আর নিচে
         * মালের দামে যোগ হয়; খাতায় ঠিক এই যোগফল মজুদে ([[postToLedger()]])।
         */
        $unload = $this->spreadUnloading($bill, $direct, 'qty');

        // ⓘ বসানোর পর্দা না থাকলে ([[StockProcess::placesOnArrival()]]) কেনা মাল সোজা বিক্রয়যোগ্য — নইলে কেউ বসাতে পারত না
        $onArrival = \App\Modules\Inventory\Support\StockProcess::placesOnArrival();

        foreach ($direct as $line) {
            // লট ধরা পণ্যে লটটা এখানেই জন্মায় — মালের সাথে একসাথে
            $batch = $this->lotFor($line, $bill->supplier_bill_no ?: $bill->document_no);

            $this->stock->move(
                product: $line->product,
                warehouse: $warehouse,
                sourceType: PurchaseBill::STOCK_SOURCE,
                sourceId: $bill->id,

                /*
                 * ⚠️ `floor` নয়, `unplaced` — Stock Placement (৪ সেপ্টেম্বর ২০২৬)।
                 *
                 * মালিকের নিয়ম: *"স্টক প্লেসমেন্ট করার আগ পর্যন্ত কোনো
                 * বিল করা যাবে না, মানে সেল করা যাবে না।"* গাড়ি থেকে
                 * নামা আর গুদামে বুঝে নেওয়া এক ঘটনা নয়।
                 *
                 * ⓘ মালটা তাকেই আছে, আর *"গুদামে মোট কত"* প্রশ্নে গোনাও
                 * হয় ([[StockService::statesFor()]]-এর `on_hand`) — কেবল
                 * `floor`-এ নেই, তাই বিক্রয়যোগ্যও নয়।
                 */
                unplaced: $onArrival ? '0' : (string) $line->qty,
                // ⭐ পূর্ণ মজুদ পদ্ধতি বন্ধ (Managio): তাকে বসানোর পর্দাই নেই, তাই মাল সোজা বিক্রয়যোগ্য ঘরে (মালিক, ২০ ডিসেম্বর ২০২৬)
                floor: $onArrival ? (string) $line->qty : '0',
                date: $movedOn,
                documentNo: $bill->document_no,
                batch: $batch,
            );

            $this->bringInFree($bill, $line, $warehouse, $batch);

            // ⭐ পিসের নম্বর খাতায় — মালের সাথে একই লেনদেনে, গাড়ি আসার দিনে; পাকা করার মুহূর্তে আবার যাচাই ([[PurchaseSerials::bringIn()]])
            app(PurchaseSerials::class)->bringIn($line->product, $line->serials, $warehouse, $bill, PurchaseBill::STOCK_SOURCE, $movedOn);

            /*
             * দর হিসাব করা হয় ছাড়ের পরে, করের আগে।
             *
             * ছাড় বাদ না দিলে মালটা যত টাকায় সত্যিই পাওয়া গেছে তার
             * চেয়ে দামি দেখাত, আর বেচার সময় মুনাফা কম দেখাত। আর কর
             * যোগ করলে উল্টোটা: ভ্যাট ফেরতযোগ্য, ওটা মালের দাম নয়।
             */
            /*
             * ⛔ ৫ সেপ্টেম্বর ২০২৬ — এখানে `amount` ধরা হত, আর **ওটা
             * ভ্যাটসহ**।
             *
             * ⚠️ অর্থাৎ উপরের মন্তব্যটা যা বলে (*"ভ্যাট ফেরতযোগ্য, ওটা
             * মালের দাম নয়"*) কোডটা ঠিক তার উল্টো করত: প্রতিটা ভ্যাটওয়ালা
             * ক্রয়ে গুদামের মালের দাম **ভ্যাটের পরিমাণে বেশি** বসত, আর
             * বেচার দিন মুনাফা ঠিক ততটাই কম দেখাত।
             *
             * ⓘ `amount` = নেট + ভ্যাট (দামের বাইরের ভ্যাটে), আর দামের
             * ভিতরের ভ্যাটে `amount` = নেট যার **ভিতরেই** ভ্যাট আছে —
             * দুই ক্ষেত্রেই মালের আসল দাম `amount − tax`।
             */
            $goodsValue = $this->goodsValueOf($line);

            if (bccomp((string) $line->qty, '0', 4) <= 0) {
                continue;
            }

            /*
             * ⛔ এখানে আগে `bcdiv($goodsValue, $qty, 4)` দিয়ে একক দর বের
             * করা হত — ২১ সেপ্টেম্বর ২০২৬ অডিটে ধরা।
             *
             * ⚠️ ভাগটা **কেটে ফেলে**: ৳১০০-এর ৩ বস্তায় একক ৩৩.৩৩৩৩, আর
             * স্তরের মোট ৳৯৯.৯৯৯৯ — খাতায় ৳১০০। ⓘ তিনটাই বেরিয়ে গেলে
             * ৳০.০০০১ মজুদ খাতায় পড়ে থাকত যেখানে মজুদ শূন্য।
             *
             * ⭐ এখন মোট দামটাই পাঠানো হয়, আর বাকিটুকু সামলায়
             * [[CostLayerService::receiveWorth()]] — টাকাই স্থির।
             */
            /*
             * ⭐ আনার খরচ মালের দামে — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ── ⛔ এই ফাঁকটা কোডেই লেখা ছিল ──────────────────────────
             * উপরে আমদানির ঘরগুলোর পাশে লেখা আছে: *"ভাড়াটা এখানে কেবল
             * রাখা হয়, এখনো ক্রয়মূল্যে ঢোকে না। ওটা আলাদা কাজ"*।
             * ⓘ এটাই সেই কাজ।
             *
             * ── ⚠️ কেন দরকার ───────────────────────────────────────
             * ⛔ ভাড়া বাদ দিয়ে ক্রয়মূল্য বসালে গুদামের মাল **সস্তা**
             * দেখাত, আর বেচার দিন মুনাফা ঠিক ততটাই **বেশি**। ⓘ
             * চট্টগ্রাম থেকে বস্তাপ্রতি বিশ টাকা ভাড়া লাগলে ঐ বিশ
             * টাকা মালেরই দাম।
             *
             * ── ⚠️ ভাগটা **টাকার অনুপাতে**, পরিমাণের নয় ──────────────
             * ⓘ একই ট্রাকে দশ বস্তা চাল আর দশ বাক্স ওষুধ এলে ভাড়া সমান
             * ভাগ করা যায় না: ওষুধের বাক্স হালকা আর দামি। ⛔ পরিমাণ
             * ধরে ভাগ করলে সস্তা মালের দাম লাফিয়ে উঠত।
             *
             * ⚠️ টাকার অনুপাতও নিখুঁত নয় (ন্যায্য ভাগ ওজন বা ঘনফুট ধরে),
             * ⓘ কিন্তু ওজন ABOS জানে না — আর **যে সংখ্যাটা আছে তার উপর
             * ভাগ করা** না-করার চেয়ে ভালো।
             */
            $share = bcadd($shares[$line->id] ?? '0', $unload[(int) $line->id] ?? '0', 4);

            $this->costs->receiveWorth(
                product: $line->product,
                qty: (string) $line->qty,
                value: bcadd($goodsValue, $share, 4),
                sourceType: PurchaseBill::STOCK_SOURCE,
                sourceId: $bill->id,
                documentNo: $bill->document_no,

                /* ⚠️ স্তরটাও মালের দিনেই — চলাচল আর তার খরচ দুই দিনে
                   বসলে FIFO-র ক্রম আর মজুদের ক্রম আলাদা হয়ে যেত, আর
                   কোন স্তর থেকে কত বেরোল সেটা কেউ মেলাতে পারত না। */
                date: $movedOn,

                // ⭐ স্তরও লট চেনে (চূড়ান্ত অডিট, [[CostLayerService::issue()]])
                batch: $batch,

                // ⭐ আর মালটা কার — প্রিন্সিপালের "আসল" কমিশন এখান থেকে পড়ে (৬ অক্টোবর ২০২৬)
                supplierId: (int) $bill->supplier_id,
            );
        }
    }

    /**
     * ⭐ এই বিলে মাল আনতে মোট কত খরচ হলো — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ── ⓘ কোন খরচগুলো "আনার খরচ" ─────────────────────────────────────
     * ভাড়া, আর আমদানিতে যা কিছু মাল হাতে পাওয়ার আগে দিতে হয়েছে।
     * ⚠️ আজ ABOS-এ শুধু `transport_cost` সংখ্যায় আছে; শুল্ক ও বন্দরের
     * ঘরগুলো এখনো কেবল **নম্বর** রাখে, টাকা নয়। ⓘ সেগুলোর টাকার ঘর
     * যেদিন আসবে, সেদিন এই একটা পদ্ধতিতেই যোগ হবে।
     *
     * ⛔ কর এখানে **নেই**, আর কোনোদিন থাকবে না: ভ্যাট ফেরতযোগ্য, ওটা
     * মালের দাম নয় — ⓘ একই কারণে নিচে `goodsValue`-তেও কর বাদ।
     */
    private function bringingInCost(PurchaseBill $bill): string
    {
        /*
         * ⭐ অন্যান্য খরচও — নমুনা v6 গ (মালিক, ২১ নভেম্বর ২০২৬)। ⓘ উপরের কথামতো ঠিক এই একটা জায়গায় যোগ: ভাড়ার মতোই
         *   টাকার অনুপাতে সারিতে ভাগ হয়ে মালের দামে ([[bringingInShares()]]), আর খাতায় Dr মজুদ / Cr পরিবহনের প্রদেয় ([[postBringingIn()]]);
         *   চালানের মালের অংশটা ক্রয়-দর-পার্থক্যে। ⓘ পুরনো প্রতিটা বিলে ঘরটা ০ — তাদের দাখিলা হুবহু আগের মতো।
         */
        return bcadd((string) ($bill->transport_cost ?? '0'), (string) ($bill->other_cost ?? '0'), 4);
    }

    /**
     * ⭐ আমদানির শুল্ক + সিএন্ডএফ/খালাস খরচ — ক্রয়ের ফ্যাক্টরি ভাগ (মালিক, ২২ ডিসেম্বর ২০২৬)।
     *
     * ⓘ আন্তর্জাতিক নিয়মে (IAS 2 ¶১১) ক্রয়মূল্যে ঢোকে আমদানি শুল্ক, ফেরত-না-পাওয়া কর আর মাল আনা-খালাসের খরচ।
     *   তাই এটা ভাড়ার সাথে একই ভাগে মালের দামে বসে ([[bringingInShares()]]); ⛔ কিন্তু দেনাটা গাড়িওয়ালার নয় —
     *   খাতায় আলাদা ঘরে ([[postImportCharges()]], ২১১৯)। ⚠️ আমদানির ভ্যাট আর অগ্রিম আয়কর ফেরতযোগ্য, মালের দাম নয় —
     *   ওগুলো এই ঘরে লেখা যাবে না (পর্দাতেও লেখা)।
     */
    private function importCost(PurchaseBill $bill): string
    {
        return bcadd((string) ($bill->import_duty ?? '0'), (string) ($bill->clearing_cost ?? '0'), 4);
    }

    /**
     * ⭐ ফর্মের "অন্যান্য খরচ" — না পাঠালে `$kept`, খালি পাঠালে ০ (নমুনা v6 গ)।
     *
     * @param  array<string, mixed>  $data
     */
    private static function otherCostOf(array $data, string $kept, string $field = 'other_cost'): string
    {
        if (! array_key_exists($field, $data)) {
            return $kept;
        }

        $given = $data[$field];

        return is_numeric($given) && bccomp((string) $given, '0', 4) > 0 ? bcadd((string) $given, '0', 4) : '0';
    }

    /**
     * একটা সারির মালমূল্য — কর বাদ।
     *
     * ⛔ কর বাদ যায় কারণ ভ্যাট ফেরতযোগ্য, ওটা মালের দাম নয়। ⚠️ দুই
     * জায়গায় দুইভাবে গোনা হলে ([[bringInDirectLines()]] আর ভাগের
     * তালিকা) ভাগের অনুপাত আর স্তরের দাম আলাদা ভিত্তির উপর দাঁড়াত,
     * তাই সংখ্যাটার ঘর একটাই।
     */
    private function goodsValueOf(PurchaseBillLine $line): string
    {
        return bcsub((string) $line->amount, (string) $line->tax, 4);
    }

    /**
     * ⭐ আনার খরচ কোন সারির ভাগে কতটা — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ── ⚠️ ভাগটা **টাকার অনুপাতে**, পরিমাণের নয় ──────────────────────
     * ⓘ একই ট্রাকে দশ বস্তা চাল আর দশ বাক্স ওষুধ এলে ভাড়া সমান ভাগ করা
     * যায় না: ওষুধের বাক্স হালকা আর দামি। ⛔ পরিমাণ ধরে ভাগ করলে সস্তা
     * মালের দাম লাফিয়ে উঠত, আর দামি মালেরটা প্রায় বদলাত না।
     *
     * ⚠️ টাকার অনুপাতও নিখুঁত নয় (ন্যায্য ভাগ ওজন বা ঘনফুট ধরে), ⓘ কিন্তু
     * ওজন ABOS জানে না — আর **যে সংখ্যাটা আছে তার উপর ভাগ করা**
     * না-করার চেয়ে ভালো।
     *
     * ── ⛔ শেষ সারিটা বাকিটুকু নেয় ─────────────────────────────────────
     * ⚠️ প্রতিটা ভাগ চার ঘরে নামানো হয়, তাই যোগফল ভাড়ার চেয়ে কয়েক পয়সা
     * কম বা বেশি হতে পারে। ⓘ খতিয়ানে বসে **এই তালিকার যোগফলই**
     * ([[capitalisedBringingIn()]]), তাই বাকিটুকু কোথাও না বসালে
     * টাকাটা দুই খাতার মাঝখানে হারিয়ে যেত।
     *
     * @param  Collection<int, PurchaseBillLine>  $direct
     * @return array<int, string> সারির id → তার ভাগ
     */
    private function bringingInShares(PurchaseBill $bill, $direct, ?string $only = null): array
    {
        // ⓘ স্তরে বসে সবটা — ভাড়া, অন্যান্য, আমদানির শুল্ক ও খালাস; খাতার জন্য কেবল একটা অংশ চাইলে `$only`
        $cost = $only ?? bcadd($this->bringingInCost($bill), $this->importCost($bill), 4);

        $goodsTotal = $direct->reduce(
            fn (string $sum, PurchaseBillLine $line) => bcadd($sum, $this->goodsValueOf($line), 4),
            '0',
        );

        /*
         * ⚠️ মোট শূন্য হলে ভাগই হয় না — ⛔ নাহলে শূন্য দিয়ে ভাগ, আর
         * ডাটাবেজ নয়, PHP নিজেই থেমে যেত। ⓘ মোট শূন্য মানে সব সারিই
         * শূন্য টাকার, আর তখন ভাগ করার মতো কিছু নেইও।
         */
        if (bccomp($cost, '0', 4) <= 0 || bccomp($goodsTotal, '0', 4) <= 0 || $direct->isEmpty()) {
            return [];
        }

        $shares = [];
        $given = '0';

        foreach ($direct as $line) {
            // ⓘ ছয় ঘরে গুণ, তারপর চারে — সরাসরি চারে ভাগ করলে আগেই কাটা পড়ত
            $shares[$line->id] = bcdiv(bcmul($this->goodsValueOf($line), $cost, 6), $goodsTotal, 4);
            $given = bcadd($given, $shares[$line->id], 4);
        }

        $lastId = $direct->last()->id;
        $shares[$lastId] = bcadd($shares[$lastId], bcsub($cost, $given, 4), 4);

        return $shares;
    }

    /**
     * ⭐ ভাড়ার যতটা সত্যিই মালের দামে বসেছে — খতিয়ানের জন্য।
     *
     * ── ⚠️ কেন আলাদা করে গোনা, `transport_cost` সরাসরি নয় ─────────────
     * ⛔ বিলের সব সারির পেছনে চালান থাকলে এখানে কোনো স্তরই বসে না
     * ([[bringInDirectLines()]] তাদের ছোঁয় না — তাদের দাম আগেই বসেছে),
     * অথচ `transport_cost` ঘরে সংখ্যাটা থাকে। ⚠️ ওটা সরাসরি মজুদে ডেবিট
     * করলে হিসাবের খাতায় মজুদ বাড়ত আর গুদামের খাতায় কিছুই বাড়ত না।
     *
     * ⓘ তাই উত্তরটা আসে **যা সত্যিই বসেছে** তার যোগফল থেকে, আর তখন
     * দুই খাতার ফারাক গাণিতিকভাবেই অসম্ভব।
     */
    private function capitalisedBringingIn(PurchaseBill $bill, ?string $only = null): string
    {
        $direct = $bill->lines->filter(fn (PurchaseBillLine $line) => $line->receiptLine === null);

        return array_reduce(
            $this->bringingInShares($bill, $direct, $only ?? $this->bringingInCost($bill)),
            fn (string $sum, string $share) => bcadd($sum, $share, 4),
            '0',
        );
    }

    /**
     * ⭐ আনার খরচটা খতিয়ানেও — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ এটা ছাড়া কাজটা সম্পূর্ণ অর্ধেক ─────────────────────────────
     * ভাড়া মালের দামে ঢোকানোর মানে গুদামের মাল **দামি** হলো। ⚠️ হিসাবের
     * খাতায় মজুদের ঘরটা না বাড়ালে ঐ দুই সংখ্যা আলাদা হয়ে যেত — আর
     * ফারাকটা ধরা পড়ত মাস শেষে, যখন কেউ আর মনে করতে পারে না কোন বিলে।
     *
     * ── ⓘ জোড়াটা নিজেই মেলে ──────────────────────────────────────────
     * ডেবিট মজুদ · ক্রেডিট পরিবহনের প্রদেয় — সমান, তাই ভাউচারের ভারসাম্য
     * বদলায় না। ⛔ এইজন্যই এটা `$difference` গোনার **পরে**: আগে বসালে
     * ডেবিটের যোগফল বেড়ে যেত, আর ভাড়ার সমান একটা "মূল্য-পার্থক্য" জন্মাত
     * — অর্থাৎ প্রতিটা ভাড়াওয়ালা বিল "মেলেনি" বলে দাগ খেত।
     *
     * ── ⚠️ ক্রেডিটটা সরবরাহকারীর ঘরে নয় ──────────────────────────────
     * ⓘ ভাড়ার টাকা গাড়িওয়ালার পাওনা, মিলের নয়; বিলের মোটেও ওটা নেই।
     * ⛔ সাধারণ প্রদেয়ে মিশিয়ে দিলে *"এই মাসে পরিবহনে কত বাকি"* প্রশ্নের
     * উত্তর আর বের করা যেত না — [[DeliveryChallanService::postTransportCost()]]
     * একই কারণে একই ঘর (২১১৬) ব্যবহার করে।
     *
     * ⓘ বাহক বাছা না থাকলে পক্ষ ছাড়াই বসে; [[CarrierAndLabourLedger]]
     * ঐ সারিগুলো *"পক্ষ বাছা নেই"* নামে দেখায়, লুকায় না।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function postBringingIn(PurchaseBill $bill, array &$lines): void
    {
        $cost = $this->capitalisedBringingIn($bill);

        /*
         * ⛔ চালানের মালের ভাড়া — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
         *
         * ⚠️ ভাড়া মালের দামে বসে কেবল চালান-ছাড়া সারিতে ([[bringingInShares()]]); বিলের সব সারির পেছনে চালান
         * থাকলে ভাড়াটা **কোথাওই** বসত না — গাড়িওয়ালার পাওনা খাতায় নেই, অথচ বিলে লেখা। ⭐ এখন যতটা মালের
         * দামে বসেনি, ততটা ক্রয়-দর-পার্থক্যে (৫১৫০) আর পাওনা পরিবহনের প্রদেয়-তে।
         * ⓘ মালের দামে তোলা (চালানের স্তর নতুন করে দামি করা) মজুদের খরচের ইঞ্জিনের কাজ
         * ([[CostLayerService]]) — ওটা না হওয়া পর্যন্ত খরচটা অন্তত খাতায় সত্যি থাকে, আর মজুদের খাতা স্তরের
         * সাথে মেলে।
         */
        $notInStock = bcsub($this->bringingInCost($bill), $cost, 4);

        if (bccomp($notInStock, '0', 4) > 0) {
            $narration = __('purchase::message.bringing_in_not_in_stock', ['no' => $bill->document_no]);

            $lines[] = [
                'account_id' => $this->account(StandardChart::PURCHASE_PRICE_VARIANCE)->id,
                'debit' => $notInStock,
                'narration' => $narration,
            ];

            $lines[] = [
                'account_id' => $this->account(StandardChart::TRANSPORT_PAYABLE)->id,
                'credit' => $notInStock,
                'party_type' => $bill->carrier_id !== null ? 'supplier' : null,
                'party_id' => $bill->carrier_id,
                'narration' => $narration,
            ];
        }

        if (bccomp($cost, '0', 4) <= 0) {
            return;
        }

        /*
         * ⓘ ঘরটা না পেলে [[account()]] নিজেই বিলটা আটকে দেয়, খাতের কোড
         * নাম ধরে। ⛔ চুপচাপ ছেড়ে দিলে ভাড়াটা মালের দামে বসত আর খতিয়ানে
         * বসত না — ঠিক যে ফারাকটা ঠেকাতে এই পদ্ধতিটা লেখা।
         */
        $payable = $this->account(StandardChart::TRANSPORT_PAYABLE);

        $narration = __('purchase::message.bringing_in_cost', ['no' => $bill->document_no]);

        $lines[] = [
            'account_id' => $this->account(StandardChart::INVENTORY)->id,
            'debit' => $cost,
            'narration' => $narration,
        ];

        $lines[] = [
            'account_id' => $payable->id,
            'credit' => $cost,
            'party_type' => $bill->carrier_id !== null ? 'supplier' : null,
            'party_id' => $bill->carrier_id,
            'narration' => $narration,
        ];
    }

    /**
     * ⭐ আমদানির শুল্ক আর খালাস খরচ খাতায় — ক্রয়ের ফ্যাক্টরি ভাগ (মালিক, ২২ ডিসেম্বর ২০২৬; [[importCost()]])।
     *
     * ⓘ ভাড়ার জোড়ার মতোই ([[postBringingIn()]]): যতটা চালান-ছাড়া সারির দামে বসেছে ততটা Dr মজুদ, বাকিটা Dr ক্রয়-দর-পার্থক্য;
     *   ক্রেডিট পুরোটা প্রদেয় আমদানি শুল্ক ও খালাস (২১১৯) — কাস্টমস/এজেন্টকে শোধ করলে ওই ঘরটাই ডেবিট হয়।
     * ⓘ শূন্য হলে কিছুই বসে না — পুরনো প্রতিটা বিলের দাখিলা হুবহু আগের মতো।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function postImportCharges(PurchaseBill $bill, array &$lines): void
    {
        $total = $this->importCost($bill);

        if (bccomp($total, '0', 4) <= 0) {
            return;
        }

        $inStock = $this->capitalisedBringingIn($bill, $total);
        $notInStock = bcsub($total, $inStock, 4);
        $narration = __('purchase::message.import_charges', ['no' => $bill->document_no]);

        if (bccomp($inStock, '0', 4) > 0) {
            $lines[] = ['account_id' => $this->account(StandardChart::INVENTORY)->id, 'debit' => $inStock, 'narration' => $narration];
        }

        if (bccomp($notInStock, '0', 4) > 0) {
            $lines[] = ['account_id' => $this->account(StandardChart::PURCHASE_PRICE_VARIANCE)->id, 'debit' => $notInStock, 'narration' => $narration];
        }

        $lines[] = ['account_id' => $this->account(StandardChart::IMPORT_CHARGES_PAYABLE)->id, 'credit' => $total, 'narration' => $narration];
    }

    /**
     * বাতিলে মালটাও ফেরে — খতিয়ানের সাথে সাথেই।
     *
     * ── কী ভেঙেছিল ──────────────────────────────────────────────────
     * `confirm()` চালান-ছাড়া লাইনের মাল গুদামে ঢোকাত আর ক্রয়মূল্য
     * ব্যয়-স্তরে বসাত, কিন্তু `cancel()` কেবল খতিয়ান ফেরাত। ফলে বাতিল
     * করা বিলের মাল গুদামে থেকে যেত আর তার দামও স্তরে বসে থাকত —
     * **মজুদের খাতা আর হিসাবের খাতা আলাদা হয়ে যেত**, অথচ কোনো ভুল
     * দেখাত না।
     *
     * `PurchaseReceiptService::cancel()` দুইটাই ফেরাত, অর্থাৎ চালানের
     * পথ ঠিক ছিল আর বিলের পথ নয় — একই ঘটনার দুই আচরণ।
     *
     * ── কেন দুইবার reverse ──────────────────────────────────────────
     * বিক্রয়ের মাল আর ফ্রি মাল আলাদা উৎস-নামে বসে (`:free`), যাতে
     * "কত ফ্রি এল" প্রশ্নের উত্তর আলাদা করে দেওয়া যায়। উল্টাতেও তাই
     * দুইবার — একই কল দুইটা উৎস ধরতে পারে না।
     *
     * ── মাল বেরিয়ে গেলে কী ─────────────────────────────────────────
     * তখন `StockService` নিজেই আটকায় ("তাকে যা নেই তা বের করা যায়
     * না"), আর সেটাই ঠিক: যে মাল বেচা হয়ে গেছে তার বিল বাতিল করা যায়
     * না — আগে বিক্রয়টা ফেরাতে হবে।
     */
    private function takeBackDirectLines(PurchaseBill $bill, Carbon $date, string $reason): void
    {
        // ⓘ বাতিলের দিনে স্তর খালি, মুছে নয় — খাতা আর মজুদ যেদিন উল্টায় (⚠️৫, [[CostLayerService::cancelLayers()]])
        $this->costs->cancelLayers(PurchaseBill::STOCK_SOURCE, $bill->id, $date);

        foreach ([PurchaseBill::STOCK_SOURCE, PurchaseBill::STOCK_SOURCE.':free'] as $source) {
            $this->stock->reverse(
                sourceType: $source,
                sourceId: $bill->id,
                reversedType: $source.':cancel',
                date: $date,
                narration: $reason,
            );
        }
    }

    /**
     * বাতিলে মিলের উপহারও ফেরে — ২৭ সেপ্টেম্বর ২০২৬।
     *
     * ── কী ভেঙেছিল ──────────────────────────────────────────────────
     * [[DirectPurchaseService::bringInGifts()]] উপহারটা (অন্য পণ্য, মিল
     * বিনামূল্যে দিয়েছে) `:gift` উৎসে ঢোকায়, কিন্তু [[takeBackDirectLines]]
     * কেবল কেনা মাল আর `:free` ফেরাত। ফলে বাতিল করা বিলের উপহার
     * গুদামে বসে থাকত — খতিয়ান কেনার আগের অবস্থায় ফিরত, মজুদ ফিরত না,
     * আর কোনো ভুলও দেখাত না।
     *
     * ⓘ ধরা পড়েছে সরাসরি ক্রয়ের প্রমাণ-পরীক্ষায়
     * (`test_cancelling_a_purchase_also_takes_back_the_gift`)।
     *
     * ── কেন `:free`-এর মতোই ────────────────────────────────────────
     * উপহারও একই বালতিতে বসে (`unplacedFree`), আর `StockService::reverse()`
     * যে বালতিতে যা ঢুকেছিল সেখান থেকেই ফেরায় — তাই আলাদা কিছু লাগে না।
     * উপহারটা খরচ হয়ে গেলে `StockService` নিজেই আটকায়, `:free`-এর মতোই।
     *
     * ── ⛔ কেন কেবল বাতিলে, সম্পাদনায় নয় ────────────────────────────
     * [[updatePosted]] কেবল কেনা লাইন আবার ঢোকায়; উপহারের সারিগুলো বিলে
     * অক্ষত থাকে, আর আবার ঢোকানোর কেউ নেই। ওখানে ফেরালে একটা সম্পাদনাতেই
     * উপহারটা গুদাম থেকে চিরতরে উবে যেত। পরে বাতিল হলে `reverse()`
     * শুধু না-ফেরানো চলাচল ধরে, তাই এখানে একবারই ফেরে।
     */
    private function takeBackGifts(PurchaseBill $bill, Carbon $date, string $reason): void
    {
        $this->stock->reverse(
            sourceType: PurchaseBill::STOCK_SOURCE.':gift',
            sourceId: $bill->id,
            reversedType: PurchaseBill::STOCK_SOURCE.':gift:cancel',
            date: $date,
            narration: $reason,
        );
    }

    /**
     * ফ্রি মাল নিজের ভাণ্ডারে ঢোকে — বিক্রয়ের মজুদে নয়।
     *
     * ── কেন ব্যয়-স্তরে কিছু যায় না ──────────────────────────────────
     * "১০ কার্টন কিনলে ১ কার্টন ফ্রি" — ওই এক কার্টন কোম্পানি কেনেনি,
     * তার কোনো ক্রয়মূল্য নেই। গড় দরে মিশিয়ে দিলে প্রতিটা বিক্রির খরচ
     * একটু করে কমে যেত, আর মুনাফা বেশি দেখাত। ভাণ্ডারটা আলাদা ঠিক এই
     * কারণেই (৮ আগস্টের মাইগ্রেশন)।
     *
     * ── কেন এটা তার নিজের উৎস-নাম নিয়ে চলে ──────────────────────────
     * `:free` আলাদা করে লেখা, যাতে বাতিলের সময় ফ্রি সারিটা চেনা যায়
     * আর "কত ফ্রি এল, কত ফ্রি গেল" প্রশ্নের উত্তর দেওয়া যায় — ওই
     * সংখ্যাটাই প্রস্তুতকারকের কাছে হিসাব দিতে লাগে।
     */
    private function bringInFree(
        PurchaseBill $bill,
        PurchaseBillLine $line,
        Warehouse $warehouse,
        ?Batch $batch = null,
    ): void {
        $free = (string) $line->free_qty;

        if (bccomp($free, '0', 4) <= 0) {
            return;
        }

        $this->stock->move(
            product: $line->product,
            warehouse: $warehouse,
            sourceType: PurchaseBill::STOCK_SOURCE.':free',
            sourceId: $bill->id,

            /* ⓘ ফ্রি কার্টনটাও একই গাড়িতে এসেছে, তাই একই তারিখে বসে —
               `bringInDirectLines()`-এর `$movedOn`-এর মতোই। */
            date: $bill->received_on ?? $bill->trx_date,
            documentNo: $bill->document_no,

            /* ⚠️ `free` নয়, `unplacedFree` — ফ্রি কার্টনটাও একই গাড়িতে
               এসেছে, আর কেউ ওটাও বুঝে নেয়নি। একই লরিতে দুই নিয়ম চলে না। */
            unplacedFree: \App\Modules\Inventory\Support\StockProcess::placesOnArrival() ? '0' : $free,
            // ⓘ বসানোর পর্দা না থাকলে ফ্রি মালও সোজা বিক্রয়যোগ্য ([[bringInDirectLines()]]-এর একই নিয়ম)
            free: \App\Modules\Inventory\Support\StockProcess::placesOnArrival() ? $free : '0',

            // ফ্রি কার্টনেও একই লট নম্বর ছাপা — মেয়াদোত্তীর্ণ ফ্রি
            // ওষুধ বিক্রির চেয়ে কম বিপজ্জনক নয়, আর রিকলেও ধরা পড়তে হবে
            batch: $batch,
        );
    }

    /**
     * নতুন বিক্রয়মূল্য — যে লাইনে বলা আছে, কেবল সেখানে।
     *
     * ── কেন ক্রয়ের কাগজে বিক্রয়ের দাম ───────────────────────────────
     * মালিকের কথা: "direct purchase-এর সময়েই sales price দেব।" ট্রাক
     * গেটে দাঁড়িয়ে, নতুন দরে মাল এসেছে, আর ওই দর দেখেই ঠিক হয় আজ কত
     * দামে বেচা হবে। আলাদা পর্দায় পাঠালে মাঝের সময়টুকু পুরনো দামে
     * বিক্রি চলত — নতুন দরে কেনা মাল পুরনো দরের মুনাফায়।
     *
     * null মানে "দাম বদলাব না", শূন্য মানে "বিনামূল্যে"। দুইটা এক করে
     * ফেললে দাম না বদলাতে চাওয়া প্রতিটা লাইন পণ্যটার দাম শূন্য করে দিত।
     */
    private function applySalesPrices(PurchaseBill $bill): void
    {
        foreach ($bill->lines as $line) {
            if ($line->product === null) {
                continue;
            }

            /*
             * ⭐ ক্রয়দরটা সবসময় বসে — মালিকের অভিযোগ, ২১ সেপ্টেম্বর ২০২৬।
             *
             * *"ekbar purchase er por egulo auto suggest korar kotha —
             * last price"* — অথচ একবার কিনেও পরের বার ঘরগুলো খালিই আসত।
             *
             * ⛔ কারণ: পুরো স্ট্যাম্পিংটা **বিক্রয়দর লেখা হয়েছে কি না** তার
             * উপর দাঁড়াত। ⚠️ কিন্তু "এই বিলে বিক্রয়দর ঠিক করিনি" আর "কত
             * দামে কিনলাম ভুলে যাও" — এক কথা নয়। ⓘ কত দামে কিনলাম সেটা
             * সিদ্ধান্ত নয়, **ঘটনা** — কাগজে লেখাই আছে।
             *
             * ⭐ তাই তিনটা আলাদা সিদ্ধান্ত, একটা দরজা নয়:
             *   ক্রয়দর  → সবসময় (ঘটনা)
             *   বিক্রয়দর → লেখা থাকলে (`null` = "দাম বদলাব না")
             *   নীতি     → নোঙর লেখা থাকলে
             *
             * ⓘ `$line->rate` ইতিমধ্যেই মূল এককে নামানো ([[ReadsPackedQuantities::packed()]]),
             * তাই কার্টনের দাম পিসের ঘরে বসার ভয় নেই।
             */
            $line->product->update(['purchase_price' => (string) $line->rate]);

            // ⭐ wholesale price beside the sale price (owner, 20 Dec 2026): set when the line names one - blank never clears it
            if ($line->wholesale_price !== null) {
                app(\App\Modules\Inventory\Services\SalesPriceSetter::class)->applyWholesale($line->product, (string) $line->wholesale_price, (string) $bill->document_no);
            }

            if ($line->sales_price === null) {
                continue;
            }

            $this->raiseSalePriceIfTheRateOutranIt($line);

            /*
             * দামের সাথে **নীতিটাও** পণ্যে বসে — ৬ সেপ্টেম্বর ২০২৬।
             *
             * ⛔ আগে কেবল `sale_price` বসত, অর্থাৎ একটা **সংখ্যা**। ⓘ পরের
             * বার ঐ পণ্য বাছলে দামটা ফিরে আসত, কিন্তু *"কেন এই দাম"* ফিরত
             * না — তাই ক্রয়দর বদলালে ব্যবস্থা জানত না নতুন দাম কত হওয়া
             * উচিত, আর চুপ করে থাকত।
             *
             * ⚠️ মালিকের শর্ত ছিল উল্টো: *"ক্রয়মূল্য কমলে বা বাড়লে
             * সতর্কবার্তা আসবে ও বিক্রয়মূল্য বদলাবে।"* ⭐ সেটা তখনই সম্ভব
             * যখন নীতিটা জমা থাকে।
             *
             * ⓘ লাইনে নীতি না থাকলে পণ্যের পুরনো নীতি **ছোঁয়া হয় না** —
             * `null` লিখে দিলে আগের সিদ্ধান্তটা মুছে যেত, অথচ এই কাগজটা
             * কোনো নতুন সিদ্ধান্ত জানায়নি।
             */
            $policy = filled($line->pricing_anchor)
                ? ['pricing_anchor' => $line->pricing_anchor, 'pricing_pct' => $line->pricing_pct]
                : [];

            // ⭐ একটাই দরজা — অডিটে আগের → নতুন ([[SalesPriceSetter]], 12 Dec 2026)
            app(\App\Modules\Inventory\Services\SalesPriceSetter::class)->apply($line->product, (string) $line->sales_price, $policy, (string) $bill->document_no, $line);
        }
    }

    /**
     * ক্রয়দর দামকে ছাড়িয়ে গেলে সফটওয়্যার নিজেই দাম বাড়ায়।
     *
     * ── মালিকের সিদ্ধান্ত, ৬ সেপ্টেম্বর ২০২৬ ─────────────────────────
     * *"দাম বাড়ার সাথে সাথে নোটিশ দিয়ে দিবে যখন প্রোডাক্ট অ্যাড করবে।
     * আর বিল কনফার্ম করার সময় যদি sales price না বাড়ায়, তখন সফটওয়্যার
     * ওয়ার্নিং দিয়ে নিজেই বাড়াবে।"*
     *
     * ── কেন দুইটা আলাদা মুহূর্তে দুই আচরণ ────────────────────────────
     * পর্দায় মানুষটা কাগজ হাতে দাঁড়িয়ে, আর তিনি এমন কিছু জানতে পারেন যা
     * নিয়ম জানে না — এবারের দরটা একটা অফার, বা এক চালানের বাড়তি ভাড়া।
     * ⓘ তাই ওখানে **জিজ্ঞেস করা হয়**, বসানো হয় না।
     *
     * ⛔ কিন্তু বিল একবার নিশ্চিত হয়ে গেলে কাউন্টার থেমে থাকে না — সে
     * পুরনো দামেই বেচতে থাকে। ⚠️ নোটিশ একটা কাগজ, বিক্রি একটা ঘটনা; যে
     * নোটিশ কেউ পড়েনি সে একটা টাকাও বাঁচায় না। তাই এখানে **বসেই যায়**।
     *
     * ── নীতি ছাড়া কিছুই হয় না ───────────────────────────────────────
     * ⚠️ পণ্যের নোঙর `markup`/`margin` না হলে ফাংশনটা চুপ। ⓘ নোঙর "দাম"
     * মানে মানুষ **দামটাই** ঠিক করেছেন (প্যাকেটে ছাপা, ডিলারের সাথে
     * বাঁধা) — সেখানে দর বাড়লেও দাম বাড়ানোর কথা নয়, মুনাফা কমে।
     *
     * ⛔ আর কেবল **বাড়ায়**, কমায় না: দর কমলে পুরনো বেশি দামে বেচতে
     * থাকা ক্ষতি নয়, আর দাম কমানো একটা ব্যবসায়িক সিদ্ধান্ত — মেশিনের নয়।
     *
     * ⓘ বদলটা নীরব নয়: প্রতিটা ফিল্ডের আগের-পরের মান অডিটে বসে
     * ([[AuditFlushListener]]), আর কল করা কোড তালিকাটা ফেরত পায়।
     */
    private function raiseSalePriceIfTheRateOutranIt(PurchaseBillLine $line): void
    {
        $anchor = $line->pricing_anchor ?? $line->product->pricing_anchor;
        $pct = $line->pricing_pct ?? $line->product->pricing_pct;

        if (! in_array($anchor, ['markup', 'margin'], true) || $pct === null) {
            return;
        }

        /*
         * ⛔ টাকা কখনো `float`-এ নয় — [[MoneyIsNeverAFloatTest]]।
         *
         * ⚠️ আমি প্রথমে `(float)` লিখেছিলাম আর সুইট ধরেছে। ⓘ ভুলটা নিরীহ
         * মনে হয়: শতাংশের হিসাব তো ভগ্নাংশেই হয়। ⛔ কিন্তু `$cost` আর
         * `$sales_price` **টাকা**, আর float-এ ০.১ + ০.২ ≠ ০.৩ — লক্ষ লাইনে
         * ঐ ভুলগুলো জমে।
         *
         * ⭐ তাই পুরো হিসাবটা `bcmath`-এ, স্ট্রিং ধরে। ⓘ শতাংশটাও স্ট্রিং,
         * কারণ ৯৯% margin-এ হর `1 − 0.99` — সেখানে float-এর ভুল সবচেয়ে বড়।
         *
         * ⚠️ ছয় দশমিকে কাজ, তারপর চারে গোল — কলামটা `decimal(., 4)`।
         */
        $cost = (string) $line->rate;
        $percent = (string) $pct;

        if (bccomp($cost, '0', 6) <= 0) {
            return;
        }

        if ($anchor === 'margin' && bccomp($percent, '100', 6) >= 0) {
            return;
        }

        $should = $anchor === 'markup'
            ? bcmul($cost, bcadd('1', bcdiv($percent, '100', 6), 6), 6)
            : bcdiv($cost, bcsub('1', bcdiv($percent, '100', 6), 6), 6);

        /*
         * এক পয়সার নিচে ফারাক মানে কেবল গোল করার ফল, নীতির ভাঙন নয়।
         *
         * ⓘ `0.005` — অর্ধেক পয়সা। এর নিচে "দাম বাড়েনি" ধরা হয়, নাহলে
         * প্রতিটা বিলে গোল করার শেষ অঙ্কটুকু নিয়ে দাম "বেড়েছে" দেখাত।
         */
        if (bccomp(bcsub($should, (string) $line->sales_price, 6), '0.005', 6) <= 0) {
            return;
        }

        $line->forceFill(['sales_price' => bcadd($should, '0', 4)])->save();

        $this->pricesRaised[] = [
            'product' => $line->product->name(),
            'from' => (string) $line->getOriginal('sales_price'),
            'to' => (string) $line->sales_price,
        ];
    }

    /**
     * নিশ্চিত করার সময় সফটওয়্যার যেসব দাম নিজে বাড়িয়েছে।
     *
     * ⓘ কল করা কোড এটা পড়ে ব্যবহারকারীকে দেখায় — **নীরব বদল নয়**।
     *
     * @var list<array{product: string, from: string, to: string}>
     */
    public array $pricesRaised = [];

    /**
     * কোন গুদামে — বিলে বলা থাকলে সেটা, নইলে প্রধান গুদাম।
     *
     * প্রধান গুদামও না থাকলে থামতে হয়। "যেকোনো একটা" বেছে নিলে মাল
     * এমন জায়গায় ঢুকত যেখানে কেউ খুঁজতে যাবে না, আর গণনার দিনে
     * পার্থক্যটা কোথা থেকে এল তার উত্তর থাকত না।
     *
     * ⓘ `public`, কারণ [[DirectPurchaseService]]-এর উপহারগুলোও ঠিক এই
     * একই গুদামে ঢোকে। নিয়মটা ওখানে আবার লিখলে একদিন একটা কপি বদলাত
     * আর অন্যটা বদলাত না — তখন বিলের মাল এক গুদামে আর তার উপহার আরেক
     * গুদামে বসত, আর কারণটা কোথাও লেখা থাকত না।
     */
    /**
     * সিরিজের এমন একটা নম্বর যা এখনো কেউ নেয়নি।
     *
     * ── কেন হাঁটতে হয় ───────────────────────────────────────────────
     * পুরনো কাগজ তুলতে গিয়ে কেউ হাতে যে নম্বরটা বসিয়েছিলেন, সিরিজ
     * একদিন সেখানেই পৌঁছাবে। ⚠️ তখন `next()` এমন একটা নম্বর ফেরত দেবে
     * যেটা ইতিমধ্যেই একটা বিলের গায়ে — আর ডাটাবেসের ইউনিক ইনডেক্সে
     * ৫০০। ⓘ তাই পরেরটা নেওয়া হয়, যতক্ষণ না ফাঁকা একটা মেলে।
     *
     * ⛔ হাতে লেখা নম্বরে এই হাঁটা **হয় না** — ওখানে ব্যবহারকারীকে
     * পড়ার মতো বার্তা দেওয়া হয়, কারণ তিনি একটা নির্দিষ্ট নম্বর
     * চেয়েছেন; নীরবে অন্য একটা বসিয়ে দিলে সেটা তাঁর কাগজের সাথে
     * মিলত না।
     *
     * ⓘ বিক্রয়ের [[SalesInvoiceService]]-এ হুবহু এটাই আছে।
     */
    private function freeSeriesNumber(?int $branchId = null): string
    {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $candidate = $this->numbers->next('PBL', $branchId);

            // ⭐ শাখার দেয়াল ছাড়া, কোম্পানির দেয়াল রেখে — নম্বর পুরো কোম্পানিতে একটাই (পুরো ERP অডিট, ক্রয় ⚠️৮, ৬ অক্টোবর ২০২৬)
            if (! PurchaseBill::acrossBranches()->where('document_no', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $this->numbers->next('PBL', $branchId);
    }

    public function warehouseFor(PurchaseBill $bill): Warehouse
    {
        $warehouse = $bill->warehouse_id !== null
            ? Warehouse::query()->find($bill->warehouse_id)
            : Warehouse::query()->where('is_default', true)->active()->first();

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => __('purchase::validation.bill_needs_warehouse'),
            ]);
        }

        return $warehouse;
    }

    /**
     * সম্পাদনায় গুদামটা যেমন ছিল তেমনই — যদি না ডাকটা নিজে নতুন গুদাম বলে।
     *
     * ⛔ মালিকের অভিযোগ, ৩ অক্টোবর ২০২৬ (PBL-1014, `warehouse_id` NULL): বিলের সম্পাদনার ফর্মে গুদামের
     * ঘরই নেই, আর [[PurchaseBillRequest::documentData()]] ওটা পাঠায়ও না। ⚠️ আগে এখানে `?? null` লেখা
     * ছিল, তাই প্রতিটা সম্পাদনা সরাসরি ক্রয়ের বাছা গুদামটা মুছে দিত, আর নিশ্চিত বিলে উল্টে-বসানো মাল
     * চলে যেত **প্রধান গুদামে** ([[warehouseFor()]]) — লরি যেখানে নেমেছিল সেখানে নয়।
     *
     * ⓘ চাবিটা থাকলে (null-সহ) সেটাই জেতে — কেউ সত্যিই গুদাম বদলাতে বা খালি করতে চাইলে পারেন।
     *
     * @param  array<string, mixed>  $data
     */
    private function warehouseKept(PurchaseBill $bill, array $data): ?int
    {
        if (! array_key_exists('warehouse_id', $data)) {
            return $bill->warehouse_id === null ? null : (int) $bill->warehouse_id;
        }

        return $data['warehouse_id'] === null || $data['warehouse_id'] === ''
            ? null
            : (int) $data['warehouse_id'];
    }

    /**
     * ⭐ বিলের শাখা — যে গুদামে মাল সত্যিই যায় তার শাখা (cb-র রিভিউ, cloud/purchase-fixes মেশানোর আগে, ১০ অক্টোবর ২০২৬;
     * [[TheBillScreenBooksWhereTheGoodsAreTest]])।
     *
     * ⛔ 4843b36f কেবল বলা গুদাম দেখত — অথচ বিলের পর্দা গুদাম পাঠায়ই না ([[PurchaseBillRequest::documentData()]]), তাই শাখা
     * আসত হেডার থেকে আর মাল যেত মূল গুদামে ([[warehouseFor()]]); চালানের বিলে ২১৬০-এর ডেবিট হেডারের শাখায়, ক্রেডিট
     * চালানের শাখায় — শাখা ধরে ২১৬০ কখনো শূন্য হত না। ⓘ ক্রম: বলা গুদাম → সারিগুলো যে একটাই চালানের, তার গুদাম →
     * মূল গুদাম। কিছুই না মিললে `null`, ডাকা জায়গার আগের নিয়ম।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function branchForBill(mixed $warehouseId, array $lines): ?int
    {
        if ($warehouseId === null || $warehouseId === '') {
            $receiptLines = array_values(array_filter(array_map(
                fn (array $line) => $line['purchase_receipt_line_id'] ?? null, $lines), 'filled'));

            $fromReceipts = $receiptLines === [] ? collect() : DB::table('pur_receipt_lines as l')
                ->join('pur_receipts as r', 'r.id', '=', 'l.purchase_receipt_id')
                ->whereIn('l.id', array_map('intval', $receiptLines))
                ->where('r.company_id', CompanyContext::id())
                ->distinct()
                ->pluck('r.warehouse_id');

            $warehouseId = $fromReceipts->count() === 1
                ? $fromReceipts->first()
                : Warehouse::query()->where('is_default', true)->active()->value('id');
        }

        return $this->branchOfWarehouse($warehouseId);
    }

    /** গুদামটা যে শাখার — শাখাহীন গুদাম বা গুদাম না থাকলে null। */
    private function branchOfWarehouse(mixed $warehouseId): ?int
    {
        if ($warehouseId === null || $warehouseId === '') {
            return null;
        }

        $branch = Warehouse::query()->whereKey((int) $warehouseId)->value('branch_id');

        return $branch === null ? null : (int) $branch;
    }

    /**
     * নিশ্চিত বিল সম্পাদনা — উল্টে, বদলে, আবার বসিয়ে।
     *
     * ── ⓘ ক্রমটাই সবকিছু ────────────────────────────────────────────
     *   ১. পুরনো মাল গুদাম থেকে ফেরত ([[takeBackDirectLines]])
     *   ২. পুরনো দাখিলা উল্টানো ([[PostingEngine::reverse]])
     *   ৩. সারি ও হেডার বদলানো
     *   ৪. নতুন মাল ঢোকানো, নতুন দাখিলা বসানো, দাম বসানো
     *
     * ⚠️ পুরো কাজটা **একটাই লেনদেনে** — মাঝপথে ভাঙলে খাতায় কেবল উল্টো
     * সারিটা বসে থাকত আর নতুনটা না, অর্থাৎ বিলটা খাতা থেকে উবে যেত।
     *
     * ⛔ আর উল্টানোর সারিগুলো মোছা হয় না, খাতায় থেকে যায় — নিয়ম ৫।
     * ⓘ নিরীক্ষক তখন দেখতে পান বিলটা একবার বদলেছে, আর কী থেকে কী হয়েছে।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    /**
     * প্রস্তাবিত বদলের ছাপ — মাথার ঘর আর সারি, চাবি সাজিয়ে, প্রতিটা মান লেখা হিসেবে (একই ফর্ম আবার পাঠালে একই ছাপ)।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private static function proposalPrint(array $data, array $lines): string
    {
        $plain = function (mixed $value) use (&$plain): mixed {
            if (is_array($value)) {
                ksort($value);

                return array_map($plain, $value);
            }

            return $value === null ? null : (is_bool($value) ? ($value ? '1' : '0') : (string) $value);
        };

        return hash('sha256', (string) json_encode($plain(['head' => $data, 'lines' => array_values($lines)])));
    }

    private function updatePosted(PurchaseBill $bill, array $data, array $lines): PurchaseBill
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.no_lines')]);
        }

        $reason = __('purchase::message.edited_after_posting', ['no' => $bill->document_no]);

        /*
         * ⛔ অঙ্ক বাড়লে সইয়ের নিয়ম আবার — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
         *
         * ⚠️ আগে নিশ্চিত বিলের সম্পাদনা সইয়ের নিয়ম আর দেখত না: ৫০ হাজারে সই পাওয়া বিল বদলে
         * ৫ লাখ করা যেত, কারও সই ছাড়াই। ⓘ নতুন মোট জানতে সারিগুলো একবার শুকনো বসিয়ে দেখা হয়
         * ([[newTotalOf()]]), তারপর সই চাওয়া হয় **লেনদেনের বাইরে** — নিশ্চিত করার মতোই, যাতে
         * অনুরোধটা ইনবক্সে টিকে থাকে আর বিল যেমন ছিল তেমনই থাকে।
         */
        $newTotal = $this->newTotalOf($bill, $lines);

        /*
         * ⛔ পাকা বিলের সম্পাদনাও দেয়ালের ভিতরে — অঙ্ক বাড়িয়ে সীমা পেরোনো যেত (মালিক, ১৮ নভেম্বর ২০২৬; [[SupplierCreditWall]])।
         * ⓘ একই সরবরাহকারী: কেবল বাড়তি অংশ নতুন বাকি; সরবরাহকারী বদলালে নতুনজনের পুরোটা (পুরনো দেনা আগেরজনের খাতা থেকে সরে)।
         */
        $targetId = (int) ($data['supplier_id'] ?? $bill->supplier_id);
        $target = Supplier::query()->withoutGlobalScopes()->where('company_id', $bill->company_id)->find($targetId);

        if ($target !== null) {
            $adding = $targetId === (int) $bill->supplier_id ? bcsub($newTotal, (string) $bill->total, 4) : $newTotal;
            app(SupplierCreditWall::class)->assertRoom($target, $adding);
        }

        if (bccomp($newTotal, (string) $bill->total, 4) > 0) {
            $this->approvals->assertClear(
                document: $bill,
                module: 'purchase',
                action: 'bill',
                field: 'status',
                amount: $newTotal,
                reason: $bill->narration,
                /*
                 * ⭐ সই এই বদলেরই — হিসাবের নিরীক্ষা, ১৩ অক্টোবর ২০২৬ ([[APostedBillEditIsSignedForItsLinesTest]])। ⓘ ছাপটা নেওয়া হয়
                 * বিল এখন যেমন (বদলের আগে); প্রস্তাবিত সারিগুলো কোথাও জমা নেই। ⛔ তাই "৫ লাখে বদল"-এর সই পেয়ে যেকোনো সারি দিয়ে
                 * ৫ লাখ বানালেই পার হত। এখন প্রস্তাবটার ছাপও সইয়ের তথ্যে — অন্য সারি, অন্য সরবরাহকারী মানে নতুন সই।
                 */
                payload: ['proposed_edit' => self::proposalPrint($data, $lines)],
            );
        }

        return DB::transaction(function () use ($bill, $data, $lines, $reason) {
            /*
             * ⛔ তালা, আর তাজা অবস্থা — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬। ⚠️ আগে তালা ছিল না, তাই সম্পাদনার
             * মাঝে একটা পরিশোধ বসে যেতে পারত, আর নিচের "পরিশোধের কম নয়" যাচাই পুরনো সংখ্যা দেখত।
             * ⓘ পরিশোধ নিশ্চিত করার সময়ও বিলের সারিতে তালা পড়ে ([[PaymentService]]), তাই দুইটা পালা করে চলে।
             */
            $this->lockFresh($bill);

            if ($bill->status !== DocumentStatus::CONFIRMED) {
                throw ValidationException::withMessages([
                    'status' => __('purchase::validation.only_draft_confirms', ['no' => $bill->document_no]),
                ]);
            }

            /*
             * ⛔ যে বিলের লাইনে ফেরত বা স্থায়ী সম্পদ ঝুলে আছে, সেটা সম্পাদনা নয় (Purchase নিরীক্ষা, ১৩ অক্টোবর ২০২৬;
             * [[ABillEditedUnderItsReturnLostTheLinkTest]])। ⚠️ সম্পাদনা লাইনগুলো মুছে নতুন বানায় ([[replaceLines()]]) — ফেরতের সারির
             * সংযোগ শূন্য হয়ে যেত (nullOnDelete), আর "বিলের বেশি ফেরত নয়" যাচাই আগের ফেরত আর দেখত না: একই ১০ বস্তা আবার ফেরত, দেনা
             * আবার কমত; সম্পদও একই লাইন থেকে আবার উঠত। ⓘ আগে ফেরত/সম্পদ বাতিল করুন, তারপর বিল সম্পাদনা।
             */
            $lineIds = $bill->lines()->pluck('id')->all();
            $held = $lineIds === [] ? false : (
                DB::table('pur_return_lines as l')->join('pur_returns as r', 'r.id', '=', 'l.purchase_return_id')
                    ->where('r.company_id', $bill->company_id)->whereIn('l.purchase_bill_line_id', $lineIds)
                    ->where('r.status', '<>', DocumentStatus::CANCELLED)->exists()
                || DB::table('acc_fixed_assets')->where('company_id', $bill->company_id)->whereIn('purchase_bill_line_id', $lineIds)->exists()
            );

            if ($held) {
                throw ValidationException::withMessages([
                    'lines' => __('purchase::validation.edit_bill_with_returns', ['no' => $bill->document_no]),
                ]);
            }

            $date = now();

            $this->takeBackDirectLines($bill, $date, $reason);

            $this->posting->reverse(
                sourceType: PurchaseBill::drillSourceType(),
                sourceId: $bill->id,
                reversalDate: $date,
                reason: $reason,
            );

            // ⓘ স্তর চালানের দামে ফেরে — পুরনো লাইন দিয়ে, বদলানোর আগে (ক্রয় ⚠️৩)
            $this->revalueBackToReceipts($bill, $date, $reason);

            $trxDate = Carbon::parse($data['trx_date'] ?? $bill->trx_date);
            $billNo = $data['supplier_bill_no'] ?? null;

            if ($billNo !== $bill->supplier_bill_no) {
                $this->assertBillNoIsFree($bill->supplier_id, $billNo, $bill->id);
            }

            $bill->update([
                'warehouse_id' => $this->warehouseKept($bill, $data),
                // ⛔ গুদাম বদলালে শাখাও — create()-এর একই নিয়ম (পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬)
                'branch_id' => $this->branchForBill($this->warehouseKept($bill, $data), $lines) ?? $bill->branch_id,
                'trx_date' => $trxDate->toDateString(),
                'due_on' => $data['due_on'] ?? null,
                'supplier_bill_no' => $billNo,
                'ait_amount' => self::withheldField($data, 'ait_amount'),
                'vds_amount' => self::withheldField($data, 'vds_amount'),
                'narration' => $data['narration'] ?? null,
                // ⓘ পুরনো দাখিলা উপরে উল্টে গেছে, নিচে নতুন করে বসে — নতুন অঙ্কটাই খাতায় যায়
                'other_cost' => self::otherCostOf($data, (string) ($bill->other_cost ?? '0')),
                'import_duty' => self::otherCostOf($data, (string) ($bill->import_duty ?? '0'), 'import_duty'),
                'clearing_cost' => self::otherCostOf($data, (string) ($bill->clearing_cost ?? '0'), 'clearing_cost'),
                'financial_year_id' => $this->resolveFinancialYear($trxDate)->id,
            ]);

            $this->replaceLines($bill, $lines);

            $fresh = $bill->fresh(['lines']);

            /*
             * ⛔ যা শোধ বা ফেরত হয়ে গেছে, নতুন মোট তার নিচে নয় — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
             * ⚠️ আগে ১ লাখের বিলে ৮০ হাজার শোধের পর বিলটা ৫০ হাজার করা যেত: ৩০ হাজার তখন কোনো
             * বিলের নামে নয়, ব্যাখ্যাহীন অগ্রিম। ⓘ যোগফল গোটা কোম্পানির ([[PurchaseBill::paidAmount()]]),
             * আর লেনদেনটা ফিরে যায় — উল্টানো, মাল ফেরত, কিছুই বসে থাকে না।
             */
            $settled = bcadd($fresh->paidAmount(), $fresh->returnedAmount(), 4);

            if (bccomp((string) $fresh->total, $settled, 4) < 0) {
                throw ValidationException::withMessages([
                    'lines' => __('purchase::validation.edit_below_settled', [
                        'no' => $bill->document_no,
                        'total' => Money::format((string) $fresh->total),
                        'settled' => Money::format($settled),
                    ]),
                ]);
            }

            $this->bringInDirectLines($fresh);
            $this->postToLedger($fresh);
            $this->applySalesPrices($fresh);

            return $fresh->fresh(['lines']);
        });
    }

    /**
     * সারিগুলো বসালে বিলের মোট কত দাঁড়াত — কিছু না রেখে।
     *
     * ⓘ মোট গোনার নিয়ম একটাই জায়গায় ([[replaceLines()]]: একক, প্যাক, ভ্যাট, ছাড়); এখানে দ্বিতীয়বার
     * লিখলে একদিন সইয়ের অঙ্ক আর বিলের অঙ্ক আলাদা হত। ⭐ তাই একটা লেনদেনে বসিয়ে মোটটা পড়ে নিয়ে
     * পুরোটা ফিরিয়ে দেওয়া হয় — ডাটাবেজে কোনো দাগ থাকে না।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function newTotalOf(PurchaseBill $bill, array $lines): string
    {
        $total = null;

        try {
            DB::transaction(function () use ($bill, $lines, &$total): void {
                $copy = PurchaseBill::query()->whereKey($bill->id)->firstOrFail();
                $this->replaceLines($copy, $lines);
                $total = (string) $copy->fresh()->total;

                throw new \RuntimeException('dry-run');
            });
        } catch (\RuntimeException $e) {
            if ($total === null) {
                throw $e;
            }
        }

        return bcadd((string) $total, '0', 4);
    }

    /**
     * বাতিল — উল্টো এন্ট্রি, সারি মোছা নয় (নিয়ম ৫)।
     *
     * বাতিল হলে দায়টা সরবরাহকারীর নাম থেকে ২১৬০-এ ফিরে যায়, অর্থাৎ মালটা
     * আবার "বিল আসেনি" অবস্থায় ফেরে। সেটাই ঠিক: মাল তো ফেরত যায়নি, শুধু
     * বিলটা ভুল ছিল।
     */
    public function cancel(PurchaseBill $bill, string $reason, Carbon|string|null $onDate = null): PurchaseBill
    {
        if ($bill->status === DocumentStatus::CANCELLED) {
            throw ValidationException::withMessages([
                'status' => __('purchase::validation.already_cancelled', ['no' => $bill->document_no]),
            ]);
        }

        $date = $onDate === null ? now() : Carbon::parse($onDate);

        return DB::transaction(function () use ($bill, $reason, $date) {
            /*
             * ⭐ তালায় আবার পড়া, আর পরিশোধ বসা বিল বাতিল নয় — পুরো ERP অডিট, ক্রয় ⚠️৭, ৬ অক্টোবর ২০২৬।
             * ⛔ আগে পরিশোধ বসা বিলও বাতিল হত — পরিশোধগুলো বাতিল বিলে ঝুলে ব্যাখ্যাহীন অগ্রিম হত; আর দুই ট্যাবে একসাথে
             * চাপলে দুবার উল্টাত। ⓘ আগে পরিশোধ বাতিল করুন, তারপর বিল।
             */
            $locked = PurchaseBill::acrossBranches()->whereKey($bill->id)->lockForUpdate()->firstOrFail();

            // ⛔ সিদ্ধান্ত তালার কপিতে — হাতের কপি পুরনো হতে পারে (খসড়া দেখে খোলা, মাঝে আরেক ট্যাবে পাকা): তখন উল্টানো বাদ পড়ত,
            // বিল "বাতিল" অথচ খাতা আর মজুদ চালু (Purchase নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[ABillCancelledFromAnOldCopyUndidNothingTest]])
            $bill->setRawAttributes($locked->getAttributes(), true);

            if ($locked->status === DocumentStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => __('purchase::validation.already_cancelled', ['no' => $bill->document_no]),
                ]);
            }

            if (bccomp($locked->paidAmount(), '0', 4) > 0) {
                throw ValidationException::withMessages([
                    'status' => __('purchase::validation.cancel_paid_bill', [
                        'no' => $bill->document_no,
                        'paid' => Money::format($locked->paidAmount()),
                    ]),
                ]);
            }

            /*
             * ⛔ ফেরত বসা বিলও বাতিল নয় — পরিশোধের একই নিয়ম (Purchase নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[ABillCancelledFromAnOldCopyUndidNothingTest]])।
             * ⚠️ আগে বিলের পুরো দেনা উল্টাত, অথচ ফেরতের ডেবিট থেকে যেত: সরবরাহকারীর খাতায় ব্যাখ্যাহীন ডেবিট, আর চালানের বিলে ২১৬০ ফেরত
             * যাওয়া মালের জন্যও আবার খুলত। ⓘ আগে ফেরত বাতিল করুন, তারপর বিল।
             */
            if (bccomp($locked->returnedAmount(), '0', 4) > 0) {
                throw ValidationException::withMessages([
                    'status' => __('purchase::validation.cancel_returned_bill', [
                        'no' => $bill->document_no,
                        'returned' => Money::format($locked->returnedAmount()),
                    ]),
                ]);
            }

            if ($bill->status === DocumentStatus::CONFIRMED) {
                // ⛔ আগে পিসগুলো — একটাও বেরিয়ে গেলে (বেচা, ফেরত, QC) বাতিল এখানেই থামে, মজুদ বা খাতা ছোঁয়ার আগে ([[PurchaseSerials::takeBack()]])
                app(PurchaseSerials::class)->takeBack($bill, PurchaseBill::STOCK_SOURCE, $reason, $date);
                $this->takeBackDirectLines($bill, $date, $reason);
                $this->takeBackGifts($bill, $date, $reason);

                $this->posting->reverse(
                    sourceType: PurchaseBill::drillSourceType(),
                    sourceId: $bill->id,
                    reversalDate: $date,
                    reason: $reason,
                );

                // ⓘ স্তর চালানের দামে ফেরে (ক্রয় ⚠️৩)
                $this->revalueBackToReceipts($bill, $date, $reason);
            }

            $bill->update([
                'status' => DocumentStatus::CANCELLED,
                'cancelled_by' => auth()->id(),
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $bill->fresh(['lines']);
        });
    }

    /**
     * খতিয়ানে বসানো।
     *
     * তিন রকম লাইন হতে পারে, আর তিনটাই এক পোস্টিং-এ যায়:
     *
     *   ১. ২১৬০ ডেবিট — চালানে যা বসেছিল, ঠিক ততটুকু
     *   ২. মজুদ ডেবিট — চালান ছাড়া সরাসরি বিল হলে (মাল আগে ঢোকেনি)
     *   ৩. ভ্যাট ডেবিট — সরকারের কাছ থেকে ফেরতযোগ্য অংশ
     *
     * ── ⭐ ক্রেডিট **দুইটা** হতে পারে — ২৪ সেপ্টেম্বর ২০২৬ ─────────────
     * সরবরাহকারীর প্রদেয় (বিলের মোট), আর ভাড়া থাকলে পরিবহনের প্রদেয়
     * ([[postBringingIn()]])। ⚠️ এখানে আগে লেখা ছিল *"ক্রেডিটে একটাই"* —
     * ⓘ কথাটা সত্যি ছিল, আর ভাড়া মালের দামে ঢোকানোর দিন মিথ্যা হয়ে গেল।
     *
     * ⛔ ভাড়ার জোড়াটা নিজেই মেলে (ডেবিট মজুদ · ক্রেডিট পরিবহন), তাই
     * ভাউচারের ভারসাম্য বা `$difference` কোনোটাই বদলায় না।
     */
    private function postToLedger(PurchaseBill $bill): void
    {
        $total = (string) $bill->total;

        if (bccomp($total, '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'lines' => __('purchase::validation.zero_value_bill'),
            ]);
        }

        $pendingAmount = '0';   // ২১৬০ থেকে যা সরবে
        $directAmount = '0';    // চালান ছাড়া সরাসরি বিল

        foreach ($bill->lines as $line) {
            $receiptLine = $line->receiptLine;

            if ($receiptLine === null) {
                /*
                 * চালান নেই মানে মালটা এই বিলেই প্রথম খাতায় এল।
                 *
                 * ⛔ ৫ সেপ্টেম্বর ২০২৬ — এখানে `amount` বসত, আর **ওটা
                 * ভ্যাটসহ**। ⚠️ ভ্যাটটা নিচে আবার আলাদা করে ডেবিট হয়
                 * (উপকরণ ভ্যাট), তাই একই টাকা **দুইবার ডেবিট** হত, আর
                 * ফারাকটা মূল্য-পার্থক্যের খাতে গিয়ে পড়ত:
                 *
                 *     ডেবিট  = মোট + ভ্যাট
                 *     ক্রেডিট = মোট
                 *     ফারাক  = −ভ্যাট      ← প্রতিটা ভ্যাটওয়ালা সরাসরি ক্রয়ে
                 *
                 * ⓘ চালানের পথে ভুলটা ছিল না — ওখানে চালানের দর ধরা হয়,
                 * আর ওতে ভ্যাট থাকে না। তাই ফাঁকটা কেবল **সরাসরি ক্রয়ে**,
                 * আর ওখানেই কেউ কোনোদিন ভ্যাট বসায়নি বলে ধরাও পড়েনি।
                 *
                 * ⭐ ধরা পড়েছে ভ্যাটের ধরনের ড্রপডাউনটা বসানোর পর, যখন
                 * প্রথমবার একটা সরাসরি ক্রয়ে পণ্যের নিজের হার বসল।
                 */
                $directAmount = bcadd(
                    $directAmount,
                    bcsub((string) $line->amount, (string) $line->tax, 4),
                    4,
                );

                continue;
            }

            /*
             * চালানের দর ধরে, বিলের দর ধরে নয় — ফাইলের মাথার ব্যাখ্যা।
             *
             * বিলে যতটুকু পরিমাণ, ঠিক ততটুকুর চালান-মূল্য সরে। বিলে ৪০
             * বস্তার দাম থাকলেও চালানে ছিল ৫০, তাই ৪০ বস্তার চালান-মূল্যই
             * সরবে — বাকি ১০ বস্তা ২১৬০-এ থাকবে, আর সেটাই ঠিক: ওগুলোর
             * বিল এখনো আসেনি।
             */
            $atReceiptRate = bcmul((string) $line->qty, (string) $receiptLine->rate, 4);
            $pendingAmount = bcadd($pendingAmount, $atReceiptRate, 4);
        }

        $lines = [];

        if (bccomp($pendingAmount, '0', 4) > 0) {
            $lines[] = [
                'account_id' => $this->account(StandardChart::GOODS_RECEIVED_NOT_INVOICED)->id,
                'debit' => $pendingAmount,
                'party_type' => 'supplier',
                'party_id' => $bill->supplier_id,
                'narration' => __('purchase::message.bill_clears_pending', ['no' => $this->lineRef($bill)]),
            ];
        }

        if (bccomp($directAmount, '0', 4) > 0) {
            $lines[] = [
                'account_id' => $this->account(StandardChart::INVENTORY)->id,
                'debit' => $directAmount,
                'narration' => __('purchase::message.stock_in', ['no' => $this->lineRef($bill)]),
            ];
        }

        $tax = (string) $bill->tax;

        if (bccomp($tax, '0', 4) > 0) {
            $lines[] = [
                'account_id' => $this->account(StandardChart::VAT_PAYABLE)->id,
                'debit' => $tax,
                'narration' => __('purchase::message.input_vat', ['no' => $this->lineRef($bill)]),
            ];
        }

        /*
         * ডেবিটের যোগফল আর বিলের মোট এক না-ও হতে পারে, আর সেটাই স্বাভাবিক:
         * সরবরাহকারী অন্য দরে বিল পাঠালে পার্থক্যটা কোথাও যেতে হবে।
         *
         * ওটা মূল্য-পার্থক্য, আর ওটা খরচ — মজুদে ঢোকালে গুদামের মালের দাম
         * আসল দামের চেয়ে আলাদা হয়ে যেত, অথচ মালটা একই।
         */
        $debits = array_reduce($lines, fn ($sum, $l) => bcadd($sum, $l['debit'], 4), '0');
        $difference = bcsub($total, $debits, 4);

        /*
         * ⭐ মিলকরণের ফলটা লেখা হয় — আটকানো হোক বা না হোক।
         *
         * ⛔ আগে ফলটা কোথাও থাকত না। সুইচ চালু থাকলে বিলটা আটকে যেত
         * (অর্থাৎ ঘটনাটা লেখাই হত না), আর সুইচ বন্ধ থাকলে বিলটা চুপচাপ
         * পাশ হয়ে যেত আর পার্থক্যটা কেবল মূল্য-পার্থক্য খাতে বসত।
         *
         * ⚠️ দুই অবস্থাতেই *"কোন বিলগুলো মেলেনি"* প্রশ্নের উত্তর ছিল
         * না — উত্তরটা বের করতে হিসাবের খাত ধরে উল্টোদিকে হাঁটতে হত।
         *
         * ⓘ লেখাটা আটকানোর **আগে**, ইচ্ছাকৃতভাবে: আটকানো মানে
         * ব্যতিক্রমটা ছুড়ে দেওয়া, আর তারপর আর কোনো লাইন চলে না।
         */
        $this->recordMatch($bill, $difference);

        /*
         * ⭐ তিন দিকের তৃতীয় দাম — আদেশের দর (টাকা আসা-যাওয়ার আন্তর্জাতিক পরিকল্পনা, ধাপ খ ১০, ৭ অক্টোবর ২০২৬)।
         * ⓘ পরিমাণ তিন দিকেই আগে থেকে মেলে (বিল ≤ চালান, বিল ≤ আদেশ, চালান ≤ আদেশ + ছাড়), আর দাম বিল বনাম চালান; কিন্তু
         * বিলের দর আদেশের দরের সাথে কেউ মেলাত না। ⛔ সুইচ চালু: থামে; বন্ধ: থামে না, মিলের ফলে "exception" দাগ।
         * ⓘ আদেশ ছাড়া সারি (সরাসরি ক্রয়) — কিছুই বদলায় না।
         */
        $this->assertOrderPrices($bill);

        if (bccomp($difference, '0', 4) !== 0) {
            $this->assertDifferenceAllowed($bill, $difference);
        }

        /*
         * ⭐ বিল গোটা মাল-গ্রহণের দাম বললে মালের দামই বিলের দাম — পুরো-ERP অডিট, ৯ অক্টোবর ২০২৬, ক্রয় ⚠️৩, খাতার দিক
         * (স্তরের দিক cb-র [[CostLayerService::revalue()]], 90bb3435)। ⛔ আগে পুরো পার্থক্য ৫১৫০-এ, আর স্তর থাকত চালানের দামে:
         * তাকের মালের দাম ভুল, পরের বিক্রয়ের খরচও ভুল। ⓘ এখন তাকে যা আছে তার পার্থক্য মজুদে (১১২০), আগেই যা বেরিয়েছে তার
         * পার্থক্য বিক্রীত মালের খরচে (৫১০০), বিলের দিনে। ⓘ আংশিক বিল (চালানের সব পরিমাণ নয়) আগের মতো ৫১৫০-এ — দুই বিলের দুই
         * দাম এক স্তরে বসানো যায় না (স্কিমা লাগবে, ফ্রিজের পরে)। মিল আর অনুমতির সীমা (উপরে) পুরো পার্থক্যই দেখে, আগের মতো।
         */
        $revalued = '0';

        foreach ($this->revalueWholeReceipts($bill) as $line) {
            $lines[] = $line;
            $revalued = bcadd($revalued, bcsub($line['debit'] ?? '0', $line['credit'] ?? '0', 4), 4);
        }

        $difference = bcsub($difference, $revalued, 4);

        if (bccomp($difference, '0', 4) !== 0) {
            $variance = $this->account(StandardChart::PURCHASE_PRICE_VARIANCE);

            $lines[] = bccomp($difference, '0', 4) > 0
                ? ['account_id' => $variance->id, 'debit' => $difference,
                    'narration' => __('purchase::message.price_variance', ['no' => $this->lineRef($bill)])]
                : ['account_id' => $variance->id, 'credit' => bcmul($difference, '-1', 4),
                    'narration' => __('purchase::message.price_variance', ['no' => $this->lineRef($bill)])];
        }

        /*
         * ⭐ উৎসে কর্তন — সরবরাহকারী পান নিট, কাটা অংশ সরকারের দায়ে (হিসাব #১, ২০ অক্টোবর ২০২৬; [[WithheldTax]])।
         *
         * ⓘ আয়কর আইন ২০২৩ ধারা ৮৯: পরিশোধ বা হিসাবে জমা — যেটা আগে, তখনই কর্তন; বিল পাকা হওয়াই "হিসাবে জমা"। মূসক ও SD আইন
         * ২০১২ ধারা ৪৯: VDS। ⓘ মাল আর খরচের দিক (উপরের সারিগুলো) মোট বিলেই থাকে — IAS 1 ¶৩২, কাটাকাটি নয়; বদলায় কেবল
         * দেনার সারি: মোট − AIT − VDS, আর বাকিটা ২১২১-এ, দুই সারিতে।
         */
        $withheld = $bill->withheldAmount();

        if (bccomp($withheld, $total, 4) > 0) {
            throw ValidationException::withMessages(['ait_amount' => __('purchase::validation.withheld_over_total', [
                'withheld' => Money::format($withheld), 'total' => Money::format($total),
            ])]);
        }

        $lines[] = [
            'account_id' => $this->account(StandardChart::PAYABLE)->id,
            'credit' => bcsub($total, $withheld, 4),
            'party_type' => 'supplier',
            'party_id' => $bill->supplier_id,
            'narration' => __('purchase::message.payable_to_supplier', ['no' => $this->lineRef($bill)]),
        ];

        foreach (['ait' => (string) $bill->ait_amount, 'vds' => (string) $bill->vds_amount] as $kind => $value) {
            if (bccomp($value, '0', 4) > 0) {
                $lines[] = [
                    // ⭐ AIT ২১২১, VDS ২১২২ (fe, ২১ অক্টোবর ২০২৬)
                    'account_id' => $this->account($kind === 'vds' ? StandardChart::VDS_PAYABLE : StandardChart::TAX_DEDUCTED_AT_SOURCE)->id,
                    'credit' => bcadd($value, '0', 4),
                    'narration' => __('purchase::message.withheld_'.$kind, ['no' => $bill->document_no]),
                ];
            }
        }

        $this->postBringingIn($bill, $lines);
        $this->postImportCharges($bill, $lines);

        /*
         * ⭐ আনলোডিং — Dr মজুদ (চালান-ছাড়া সারির স্তরে যতটা বসল) / Cr টিল বা ২১১৭ ঠিকাদারের নামে। ⓘ জোড়াটা নিজেই মেলে, তাই
         * `$difference` বা মিলের ফল বদলায় না (ভাড়ার একই কারণে এখানে, পার্থক্য গোনার পরে); বিলের উল্টো দাখিলায় এটাও ফেরে।
         */
        $unloadShares = [];

        foreach ($bill->lines as $line) {
            if ($line->purchase_receipt_line_id === null) {
                $unloadShares[(int) $line->id] = (string) ($line->unload_cost ?? '0');
            }
        }

        array_push($lines, ...$this->unloadingLines($bill, $unloadShares));

        $this->posting->post(
            sourceType: PurchaseBill::drillSourceType(),
            sourceId: $bill->id,
            trxDate: $bill->trx_date,
            lines: $lines,
            documentNo: $bill->document_no,
            branchId: $bill->branch_id,
        );
    }

    /**
     * এই বিল যে মাল-গ্রহণের যে পণ্যের **সবটুকুর** বিল — চালান·পণ্য ধরে, বিলের নিজের দামে (ক্রয় ⚠️৩)।
     *
     * ⓘ "সবটুকু" = এই বিলের পরিমাণ চালানের মোট পরিমাণের সমান। বিল চালানের বাকির বেশি হয় না ([[resolveReceiptLine()]]), তাই
     * তখন অন্য কোনো জীবিত বিল ঐ চালান·পণ্যের নয় — এক স্তরে দুই বিলের দাম বসার প্রশ্নই ওঠে না।
     *
     * @return list<array{receipt_id: int, product_id: int, qty: string, net: string, receipt_value: string}>
     */
    private function wholeReceipts(PurchaseBill $bill): array
    {
        $groups = [];

        foreach ($bill->lines as $line) {
            $receiptLine = $line->receiptLine;

            if ($receiptLine === null) {
                continue;
            }

            $key = $receiptLine->purchase_receipt_id.':'.$line->product_id;
            $groups[$key] ??= ['receipt_id' => (int) $receiptLine->purchase_receipt_id, 'product_id' => (int) $line->product_id, 'qty' => '0', 'net' => '0'];
            $groups[$key]['qty'] = bcadd($groups[$key]['qty'], (string) $line->qty, 4);
            // ⓘ ভ্যাট বাদে — ২১৬০ সরানোর আর পার্থক্যের একই ভিত্তি ([[postToLedger()]])
            $groups[$key]['net'] = bcadd($groups[$key]['net'], bcsub((string) $line->amount, (string) $line->tax, 4), 4);
        }

        $whole = [];

        foreach ($groups as $group) {
            $received = PurchaseReceiptLine::query()
                ->where('purchase_receipt_id', $group['receipt_id'])
                ->where('product_id', $group['product_id'])
                ->selectRaw('COALESCE(SUM(received_qty), 0) as qty, COALESCE(SUM(received_qty * rate), 0) as value, COALESCE(SUM(unload_cost), 0) as unload')
                ->first();

            if (bccomp($group['qty'], '0', 4) <= 0 || bccomp($group['qty'], (string) $received->qty, 4) !== 0) {
                continue;
            }

            // ⭐ চালানের আনলোডিং স্তরে থাকে — বিল কেবল সরবরাহকারীর দামের পার্থক্য বসায় (মালিক, ১৮ নভেম্বর ২০২৬)
            $whole[] = $group + ['receipt_value' => (string) $received->value, 'unload' => (string) ($received->unload ?? '0')];
        }

        return $whole;
    }

    /**
     * স্তরগুলো বিলের দামে, আর তার খাতার লাইন — তাকের পার্থক্য মজুদে, বেরোনোর পার্থক্য বিক্রীত মালের খরচে (ক্রয় ⚠️৩)।
     *
     * @return list<array<string, mixed>>
     */
    private function revalueWholeReceipts(PurchaseBill $bill): array
    {
        $shelf = '0';
        $sold = '0';

        foreach ($this->wholeReceipts($bill) as $group) {
            $moved = $this->costs->revalue(
                PurchaseReceipt::STOCK_SOURCE,
                $group['receipt_id'],
                $group['product_id'],
                bcdiv(bcadd($group['net'], $group['unload'], 6), $group['qty'], 6),
                $bill->trx_date,
            );

            $shelf = bcadd($shelf, (string) $moved['shelf_diff'], 6);
            $sold = bcadd($sold, (string) $moved['sold_diff'], 6);
        }

        return $this->stockAndCostLines($bill, $shelf, $sold, __('purchase::message.price_to_stock', ['no' => $bill->document_no]));
    }

    /**
     * বিল বাতিল বা সম্পাদনায় স্তর আবার চালানের দামে (ক্রয় ⚠️৩)।
     *
     * ⓘ বিলের দাখিলা উল্টালে তার মজুদ আর খরচের লাইনও উল্টায় — ঠিক বিলের দিনের অঙ্কে। কিন্তু তার পরে নতুন দামে যা বেরিয়েছে
     * (`sold`), তার খরচ বিলের দামে বসেছে, আর স্তর ফেরার পরে মজুদ খাত আর স্তর ঠিক ততটাই সরে থাকত। ⭐ তাই সেই অংশের জন্য
     * একটা সংশোধনী: মজুদে −বেরোনো-পার্থক্য, খরচে +বেরোনো-পার্থক্য, উৎস `purchase_bill:revalue` (এই বিলেই খোলে)।
     * ⓘ বিলের পরে কিছু না বেরোলে সংশোধনী নেই। ⚠️ উল্টানোর **পরে** ডাকতে হয়, লাইন বদলানোর **আগে**।
     */
    private function revalueBackToReceipts(PurchaseBill $bill, Carbon $date, string $reason): void
    {
        $sold = '0';

        foreach ($this->wholeReceipts($bill) as $group) {
            $moved = $this->costs->revalue(
                PurchaseReceipt::STOCK_SOURCE,
                $group['receipt_id'],
                $group['product_id'],
                bcdiv(bcadd($group['receipt_value'], $group['unload'], 6), $group['qty'], 6),
                $date,
            );

            $sold = bcadd($sold, (string) $moved['sold_diff'], 6);
        }

        $lines = $this->stockAndCostLines($bill, bcmul($sold, '-1', 6), $sold, $reason);

        if ($lines === []) {
            return;
        }

        $source = PurchaseBill::drillSourceType().':revalue';

        // ⓘ একই বিলে আগের সংশোধনী খোলা থাকলে উল্টে, দুটো মিলিয়ে আবার — খাতা একটা উৎসে একবারই খোলা থাকে ([[PostingEngine]])
        $open = $this->openLines($source, (int) $bill->id);

        if ($open !== []) {
            $this->posting->reverse(sourceType: $source, sourceId: $bill->id, reversalDate: $date, reason: $reason);
            $lines = array_merge($open, $lines);
        }

        $this->posting->post(
            sourceType: $source,
            sourceId: $bill->id,
            trxDate: $date,
            lines: $lines,
            documentNo: $bill->document_no,
            branchId: $bill->branch_id,
        );
    }

    /**
     * মজুদ (১১২০) আর বিক্রীত মালের খরচ (৫১০০) — ধনাত্মক ডেবিট, ঋণাত্মক ক্রেডিট, চার দশমিকে; শূন্য হলে লাইন নেই।
     *
     * @return list<array<string, mixed>>
     */
    private function stockAndCostLines(PurchaseBill $bill, string $stock, string $cost, string $narration): array
    {
        $lines = [];

        foreach ([StandardChart::INVENTORY => $stock, StandardChart::COST_OF_GOODS_SOLD => $cost] as $code => $amount) {
            $amount = Money::round($amount, 4);

            if (bccomp($amount, '0', 4) === 0) {
                continue;
            }

            $lines[] = bccomp($amount, '0', 4) > 0
                ? ['account_id' => $this->account((string) $code)->id, 'debit' => $amount, 'narration' => $narration]
                : ['account_id' => $this->account((string) $code)->id, 'credit' => bcmul($amount, '-1', 4), 'narration' => $narration];
        }

        return $lines;
    }

    /**
     * একটা উৎসের শেষ উল্টানোর পরের খোলা লাইনগুলো — আবার বসানোর মতো করে।
     *
     * @return list<array<string, mixed>>
     */
    private function openLines(string $source, int $id): array
    {
        $lastReversal = \App\Models\LedgerEntry::query()->withoutGlobalScopes()
            ->where('source_type', $source.':reversal')->where('source_id', $id)->max('id');

        return \App\Models\LedgerEntry::query()->withoutGlobalScopes()
            ->where('company_id', CompanyContext::id())
            ->where('source_type', $source)->where('source_id', $id)
            ->when($lastReversal !== null, fn ($q) => $q->where('id', '>', (int) $lastReversal))
            ->orderBy('id')
            ->get()
            ->map(fn ($e) => array_filter([
                'account_id' => (int) $e->account_id,
                'debit' => bccomp((string) $e->debit, '0', 4) > 0 ? (string) $e->debit : null,
                'credit' => bccomp((string) $e->credit, '0', 4) > 0 ? (string) $e->credit : null,
                'narration' => $e->narration,
            ], fn ($v) => $v !== null))
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function replaceLines(PurchaseBill $bill, array $lines): void
    {
        $bill->lines()->delete();

        $totals = ['subtotal' => '0', 'discount' => '0', 'tax' => '0', 'total' => '0'];
        $lineNo = 0;

        // ⭐ খালি লটে নিজে থেকে নম্বর — একটা কাগজ, একটা লট ([[PurchaseLots]], মালিক, ৫ অক্টোবর ২০২৬)
        $autoLot = null;
        $tracked = Product::query()
            ->whereIn('id', array_map(fn (array $line) => (int) ($line['product_id'] ?? 0), $lines))
            ->where('track_batch', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // ⓘ একই কাগজে একই পিসের নম্বর দুই সারিতে নয় ([[PurchaseSerials::forLine()]])
        $seenSerials = [];

        foreach ($lines as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $qty = $this->positive($line['qty'] ?? null, 'qty');
            $rate = $this->money($line['rate'] ?? null);

            $product = Product::query()->find($productId);

            if ($productId <= 0 || $product === null) {
                throw ValidationException::withMessages(['lines' => __('purchase::validation.unknown_product')]);
            }

            // "২ বাক্স @ ৮০০" — পরিমাণ আর দর একসাথে পণ্যের এককে নামে
            $pack = $this->packed($product, $qty, $line['unit_id'] ?? null, $rate);
            $qty = $pack['qty'];
            $rate = $pack['rate'];

            $receiptLine = $this->resolveReceiptLine($bill, $line['purchase_receipt_line_id'] ?? null, $productId, $qty);

            /*
             * চালান না থাকলে আদেশের সারির সাথে জোড়া।
             *
             * চালান থাকলে সেটাই জেতে — চালানই বেশি নির্দিষ্ট (কতটা
             * সত্যিই এসেছে সে জানে), আর দুইটা জোড়া একসাথে থাকার কোনো
             * অর্থ নেই।
             */
            $orderLine = $receiptLine === null
                ? $this->resolveOrderLine($bill, $line['purchase_order_line_id'] ?? null, $productId, $qty)
                : null;

            // ভ্যাট না পাঠালে পণ্যের নিজের হার থেকে গোনা
            $figures = $this->lineFigures($qty, $rate, $line['discount'] ?? '0', $line['tax'] ?? null, $product->tax);

            /*
             * ফ্রি পরিমাণ — নিজের একক নিয়ে।
             *
             * ⛔ এখানে আগে লাইনের `unit_id`-ই ধরা হত, আর পাশে লেখা ছিল
             * *"আলাদা একক ধরলে একই সারিতে দুইটা একক থাকত"*। ⚠️ বাস্তবে
             * দুইটা একক থাকেই: মিল কার্টনে বেচে, আর ফ্রি দেয় পিসে।
             * মালিকের নকশাতেও চারটা ঘর — `QTY. · UOM · FREE QTY · UOM`।
             *
             * ⓘ `free_unit_id` না এলে আগের নিয়মই বহাল — লাইনের একক।
             * অর্থাৎ পুরনো প্রতিটা ডাক (API · ইমপোর্ট · সিডার) অবিকল
             * আগের মতো চলে।
             *
             * দর লাগে না: ফ্রি মালের ক্রয়মূল্য নেই, আর সেটাই আলাদা
             * ভাণ্ডার রাখার মূল কারণ।
             */
            $freePack = $this->packed(
                $product,
                $this->zeroOrMore($line['free_qty'] ?? null, 'free_qty'),
                $line['free_unit_id'] ?? $line['unit_id'] ?? null,
            );

            $free = $freePack['qty'];

            /*
             * ⭐ প্রতিটা পিসের নম্বর — কেবল সরাসরি সারিতে (রিটেইল, 12 Dec 2026; [[PurchaseSerials]])। ⓘ চালানের সাথে জোড়া সারির
             * মাল চালানেই ঢুকেছে, নম্বরও সেখানেই বসেছে — বিল আবার নেয় না। ⛔ খসড়ায় খাতায় কিছু ওঠে না, কেবল সারিতে থাকে।
             */
            $serials = $receiptLine === null
                ? app(PurchaseSerials::class)->forLine($product, $line['serials'] ?? null, $line['serial_kind'] ?? null, (string) $qty, (string) $free, $seenSerials)
                : null;

            /*
             * ⓘ চালানের সারির সাথে জোড়া থাকলে নয় — মাল ঢুকেছে চালানে, লটও সেখানেই বসেছে; বিল আর মাল আনে না।
             */
            $batchNo = filled($line['batch_no'] ?? null) ? trim((string) $line['batch_no']) : null;

            if ($batchNo === null && $receiptLine === null && in_array($productId, $tracked, true)) {
                $batchNo = $autoLot ??= app(PurchaseLots::class)->forPaper(
                    PurchaseBill::drillSourceType(), (int) $bill->id, Carbon::parse($bill->trx_date), $bill->branch_id, $tracked,
                );
            }

            PurchaseBillLine::create([
                'purchase_bill_id' => $bill->id,
                'product_id' => $productId,
                'purchase_receipt_line_id' => $receiptLine?->id,
                'purchase_order_line_id' => $orderLine?->id,
                'qty' => $qty,
                'free_qty' => $free,
                'serials' => $serials,

                /*
                 * লট, মেয়াদ ও ছাপা দাম — লেখা থাকে, লট জন্মায় নিশ্চিত
                 * করার মুহূর্তে। খসড়া বিল কখনো নিশ্চিত না হলে একটা খালি
                 * লট তালিকায় বসে থাকত।
                 */
                'batch_no' => $batchNo,
                'expiry_date' => $line['expiry_date'] ?? null,
                'mrp' => filled($line['mrp'] ?? null) ? (string) $line['mrp'] : null,

                'entered_qty' => $pack['entered_qty'],
                'entered_unit_id' => $pack['entered_unit_id'],

                /*
                 * ⓘ ফ্রি-র জোড়াটাও বসে — নাহলে "১ কার্টন ফ্রি" খাতায়
                 * `12` হয়ে বসত আর কাগজটা আবার খুললে "১২ পিস" পড়া যেত।
                 * ⚠️ `free_qty` উপরে base এককেই আছে; এই দুইটা কেবল মনে
                 * রাখে, কোনো যোগফলে ঢোকে না।
                 */
                'entered_free_qty' => $freePack['entered_qty'],
                'free_unit_id' => $freePack['entered_unit_id'],

                'rate' => $rate,

                /*
                 * খালি ঘর আর শূন্য আলাদা রাখা হয়।
                 *
                 * '' এলে null — "দাম বদলাব না"। '0' এলে শূন্য — "আজ থেকে
                 * বিনামূল্যে"। দুইটা এক করে ফেললে যে লাইনে কেউ দাম
                 * লেখেননি সেটাও পণ্যটার দাম মুছে দিত, আর পরদিন কাউন্টারে
                 * সবকিছু শূন্য টাকায় বেরিয়ে যেত।
                 *
                 * ক্রয়দরের মতো এটাও এন্ট্রির একক থেকে নামে। না নামালে
                 * বাক্সে বিল তোলার দিন পণ্যের বিক্রয়মূল্য ১০০ গুণ হয়ে
                 * মাস্টারে বসত, আর পরদিন কাউন্টারে প্রতিটা পিস বাক্সের
                 * দামে বিক্রি হত।
                 */
                'sales_price' => ($line['sales_price'] ?? '') === '' || ($line['sales_price'] ?? null) === null
                    ? null
                    : $this->packed($product, '1', $pack['entered_unit_id'], $this->money($line['sales_price']))['rate'],
                // ⭐ the wholesale price, the same way (owner, 20 Dec 2026): '' = leave it; brought down to the base unit like the sale price
                'wholesale_price' => ($line['wholesale_price'] ?? '') === '' || ($line['wholesale_price'] ?? null) === null
                    ? null
                    : $this->packed($product, '1', $pack['entered_unit_id'], $this->money($line['wholesale_price']))['rate'],

                /*
                 * দামের নীতি — কোন ঘরটা মানুষ নিজে লিখেছিলেন।
                 *
                 * ⭐ ৬ সেপ্টেম্বর ২০২৬। ⓘ `rate` আর `sales_price` থেকে markup
                 * ও margin দুইটাই বের করা যায়, কিন্তু **কোনটা তিনি বেছেছিলেন
                 * তা যায় না** — আর ঠিক ওটাই নীতি। ⚠️ ৫০% markup আর ৫০%
                 * margin দুইটা আলাদা দাম (১৫০ বনাম ২০০)।
                 *
                 * ⛔ লাইনগুলো **এখানেই** জন্মায় — সরাসরি ক্রয়, রসিদ, ক্রয়াদেশ,
                 * তিন পথই। ⚠️ আমি প্রথমে `DirectPurchaseService`-এ বসিয়ে
                 * ভেবেছিলাম হয়ে গেছে, আর টেস্ট বলল *"null is not identical to
                 * 'margin'"* — কারণ ওখানে লাইন **বানানো হয় না**, কেবল সাজানো হয়।
                 */
                'pricing_anchor' => filled($line['pricing_anchor'] ?? null)
                    ? (string) $line['pricing_anchor']
                    : null,
                'pricing_pct' => filled($line['pricing_pct'] ?? null)
                    ? (string) $line['pricing_pct']
                    : null,

                'discount' => $figures['discount'],
                'tax' => $figures['tax'],
                'tax_variance' => $figures['tax_variance'],
                'amount' => $figures['amount'],

                // ⭐ হাতের আনলোড দর — কেবল চালান-ছাড়া সারিতে; চালানের মালের আনলোডিং চালানেই বসেছে ([[ChargesUnloading]])
                'unload_rate' => $receiptLine === null ? $this->unloadRateFor($line, $product) : null,

                'line_no' => ++$lineNo,
                'narration' => $line['narration'] ?? null,
            ]);

            $totals = $this->addToTotals($totals, $figures);
        }

        $bill->update($totals);
    }

    /**
     * চালানের লাইনটা এই সরবরাহকারীর, আর তার এখনো বিল না-হওয়া অংশ যথেষ্ট।
     */
    private function resolveReceiptLine(
        PurchaseBill $bill,
        mixed $receiptLineId,
        int $productId,
        string $qty,
    ): ?PurchaseReceiptLine {
        if (blank($receiptLineId)) {
            return null;
        }

        /*
         * ⛔ রসিদের সারিতে তালা — Purchase নিরীক্ষা, ১৩ অক্টোবর ২০২৬ ([[OneReceiptWasBilledTwiceTest]])। ⚠️ আগে তালা ছাড়া পড়া: "বিল তৈরি"
         * দুবার চাপলে (বা সইয়ের শ্রোতা আর হাতের চাপ একসাথে) দুজনেই "১০ বাকি" দেখতেন — দুটো বিল, ২১৬০ দুবার কাটা, দেনা দ্বিগুণ।
         * ⓘ বিল লেখা নিজের লেনদেনের ভিতরে; দ্বিতীয়জন প্রথমজনের কমিট পর্যন্ত অপেক্ষা করেন, তারপর তাঁর বিলটাও গোনেন।
         */
        $receiptLine = PurchaseReceiptLine::query()
            ->with('receipt')
            ->whereKey((int) $receiptLineId)
            ->lockForUpdate()
            ->first();

        if ($receiptLine === null || $receiptLine->receipt === null) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.unknown_receipt_line')]);
        }

        // অন্য কোম্পানির চালানের id পাঠিয়ে দেওয়া আটকায় — গ্লোবাল স্কোপ
        // সন্তান-টেবিলে নেই, বাবার উপর আছে
        if ((int) $receiptLine->receipt->company_id !== (int) CompanyContext::id()) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.unknown_receipt_line')]);
        }

        if ((int) $receiptLine->receipt->supplier_id !== (int) $bill->supplier_id) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.receipt_other_supplier')]);
        }

        if ($receiptLine->receipt->status !== DocumentStatus::CONFIRMED) {
            throw ValidationException::withMessages([
                'lines' => __('purchase::validation.receipt_not_confirmed', [
                    'no' => $receiptLine->receipt->document_no,
                ]),
            ]);
        }

        if ((int) $receiptLine->product_id !== $productId) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.line_product_mismatch')]);
        }

        /*
         * একই চালানের লাইন দুইবার বিল করা যায় না।
         *
         * করলে ২১৬০ খাতটা ঋণাত্মক হয়ে যেত — এমন একটা দায় যা কেউ কোনোদিন
         * বসায়নি, অথচ সরানো হয়েছে। আর সরবরাহকারীকে একই মালের দাম দুইবার
         * দেওয়া হত।
         */
        // ⛔ আগের বিল সব শাখা জুড়ে — বিলের শাখা গুদামের; দেখার দেয়াল দিয়ে গুনলে অন্য শাখার বিল বাদ যেত আর একই মাল আবার বিল হত
        // (Purchase নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[OneReceiptWasBilledTwiceTest]])
        $alreadyBilled = $receiptLine->billLines()
            ->where('purchase_bill_id', '<>', $bill->id)
            ->whereHas('bill', fn ($q) => $q->withoutGlobalScope('user-branch')->where('status', '<>', DocumentStatus::CANCELLED))
            ->sum('qty');

        $wouldBe = bcadd((string) ($alreadyBilled ?: '0'), $qty, 4);

        if (bccomp($wouldBe, (string) $receiptLine->received_qty, 4) > 0) {
            throw ValidationException::withMessages([
                'lines' => __('purchase::validation.over_billed', [
                    'no' => $receiptLine->receipt->document_no,
                    'received' => rtrim(rtrim((string) $receiptLine->received_qty, '0'), '.'),
                ]),
            ]);
        }

        return $receiptLine;
    }

    /**
     * আদেশের সারি — চালান ছাড়া সরাসরি বিল করার পথ।
     *
     * ── কেন এই পথটা আছে ─────────────────────────────────────────────
     * ছোট ডিপো মাল গ্রহণের কাগজ লেখে না; গাড়ি আসে, মাল নামে, চালান হাতে।
     * Control Panel-এ GRN-এর পর্দাটা বন্ধও করা যায় — আর তখন আদেশ থেকে
     * বিলে পৌঁছানোর কোনো পথই থাকত না, আদেশটা চিরকাল ঝুলে থাকত।
     *
     * চালানের যাচাইগুলোর সবকটাই এখানেও — মাপকাঠিটা কেবল আলাদা:
     * আদেশে মাল এখনো আসেইনি, তাই এখানে **আদেশের পরিমাণ**, প্রাপ্তির নয়।
     *
     * ⛔ ৫ সেপ্টেম্বর ২০২৬ পর্যন্ত ঐ কথাটা কেবল **এই মন্তব্যেই** লেখা
     * ছিল, কোডে ছিল না — অর্থাৎ ১০০ কার্টনের আদেশে ৬০ + ৫০ = ১১০ বিল
     * করে ফেলা যেত, আর কেউ আটকাত না।
     */
    private function resolveOrderLine(
        PurchaseBill $bill,
        mixed $orderLineId,
        int $productId,
        string $qty,
    ): ?PurchaseOrderLine {
        if (blank($orderLineId)) {
            return null;
        }

        // ⓘ তালা — মাল গ্রহণের পথও একই সারিতে তালা নেয় ([[OrderLineIntake::lock()]])
        $orderLine = PurchaseOrderLine::query()
            ->with('order')
            ->whereKey((int) $orderLineId)
            ->lockForUpdate()
            ->first();

        if ($orderLine === null || $orderLine->order === null) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.unknown_order_line')]);
        }

        // অন্য কোম্পানির আদেশের id পাঠিয়ে দেওয়া আটকায় — গ্লোবাল স্কোপ
        // সন্তান-টেবিলে নেই, বাবার উপর আছে
        if ((int) $orderLine->order->company_id !== (int) CompanyContext::id()) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.unknown_order_line')]);
        }

        if ((int) $orderLine->order->supplier_id !== (int) $bill->supplier_id) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.order_other_supplier')]);
        }

        if ($orderLine->order->status !== DocumentStatus::CONFIRMED) {
            throw ValidationException::withMessages([
                'lines' => __('purchase::validation.order_not_confirmed', [
                    'no' => $orderLine->order->document_no,
                ]),
            ]);
        }

        if ((int) $orderLine->product_id !== $productId) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.line_product_mismatch')]);
        }

        /*
         * ── আদেশের চেয়ে বেশি বিল নয় ─────────────────────────────────
         *
         * মালিকের নির্দেশ: আংশিক বিল চলবে (১০০-র আদেশে ৬০ আজ, ৪০ পরে),
         * ⛔ কিন্তু **৬০ + ৫০ = ১১০ চলবে না**।
         *
         * ⚠️ যোগফলটা **এই বিলটা বাদ দিয়ে** — নাহলে একটা বিল সম্পাদনা
         * করতে গেলে সে নিজেকেই গুনত, আর দ্বিতীয়বার সেভ করাই যেত না।
         * ⓘ চালানের পথে ঠিক এই কৌশলটাই আগে থেকে আছে; এটা তার নকল।
         *
         * ⓘ বাতিল বিল গোনা থেকে বাদ — বাতিল মানে ঐ পরিমাণটা আবার
         * বিল করা যায়, আর সেটাই ঠিক।
         */
        /*
         * ⛔ GRN থাকলে আদেশ ধরে বিল নয় — ২৭ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ আদেশ ধরে বিল মাল ঢোকায় (স্টক, স্তর, ১১২০), আর GRNও ঢোকায় —
         * দুইটা একই আদেশ-সারিতে পাশ করলে ১০০ গুদামে উঠত ৫০-এর আদেশে
         * (মাপা: `TheBillAndTheReceiptBothBroughtTheGoodsTest`)। ⓘ GRN
         * অনুমোদনের অপেক্ষায় থাকলেও — নিশ্চিত হলে সে নিজেই বিল বানায়।
         */
        $openReceipt = $this->intake->openReceiptNo($orderLine);

        if ($openReceipt !== null) {
            throw ValidationException::withMessages([
                'lines' => __('purchase::order_line.bill_from_receipt', ['no' => $openReceipt]),
            ]);
        }

        // ⓘ দুই পথ মিলিয়ে — মাল গ্রহণের পথও ঠিক এই প্রশ্নটাই করে ([[OrderLineIntake::takenIn()]])
        $alreadyBilled = $this->intake->takenIn($orderLine, exceptBillId: (int) $bill->id);

        $wouldBe = bcadd((string) ($alreadyBilled ?: '0'), $qty, 4);

        if (bccomp($wouldBe, (string) $orderLine->ordered_qty, 4) > 0) {
            throw ValidationException::withMessages([
                'lines' => __('purchase::validation.over_billed_order', [
                    'no' => $orderLine->order->document_no,
                    'ordered' => rtrim(rtrim((string) $orderLine->ordered_qty, '0'), '.'),
                    'billed' => rtrim(rtrim((string) ($alreadyBilled ?: '0'), '0'), '.'),
                ]),
            ]);
        }

        return $orderLine;
    }

    /**
     * ⭐ তিন-মুখী মিলকরণের ফল বিলের গায়ে বসানো — ২৪ সেপ্টেম্বর ২০২৬।
     *
     * ── ⓘ তিনটা কাগজ, আর তিনটাই আলাদা প্রশ্ন ─────────────────────────
     *   · **আদেশ** বলে কী কিনতে চেয়েছিলাম
     *   · **চালান** বলে কী সত্যিই এল
     *   · **বিল** বলে কী দাম চাওয়া হলো
     *
     * ⚠️ ফলটা চার রকম, আর চারটা চার জনের কাজ:
     *   `matched`   — তিনটাই মিলেছে; কারও কিছু করার নেই
     *   `partial`   — মিলেছে, কিন্তু কাগজের একটা অংশ এখনো আসেনি
     *   `mismatch`  — সংখ্যা মেলেনি, আর ফাঁকটা মাপা যায় (হিসাবরক্ষকের)
     *   `exception` — মেলানোই যায়নি: আদেশ নেই বা চালান নেই (ক্রয়ের)
     *
     * ⛔ `mismatch` আর `exception` এক করে ফেললে তালিকাটা মিথ্যা বলত:
     * দুই টাকার ফাঁকওয়ালা বিল আর আদেশবিহীন বিল একই সারিতে বসত, অথচ
     * দুইটা দুই বিভাগের কাজ।
     */
    private function recordMatch(PurchaseBill $bill, string $difference): void
    {
        $bill->forceFill([
            'match_state' => $this->matchStateFor($bill, $difference),
            'match_difference' => $difference,
        ])->save();
    }

    /**
     * ফলটা কী — আর ক্রমটাই এখানে আসল কথা।
     *
     * ⚠️ `exception` সবার আগে দেখা হয়। ⓘ যে বিলের কোনো চালানই নেই,
     * তার দামের ফাঁক মাপার কোনো মানে নেই — ⛔ ফাঁকটা তখন গোটা বিলের
     * সমান হত, আর সংখ্যাটা কাউকে কিছুই বলত না।
     */
    private function matchStateFor(PurchaseBill $bill, string $difference): string
    {
        $bill->loadMissing('lines');

        /*
         * ⛔ সংখ্যা না মিললে সেটাই আগে — বাকি সব প্রশ্ন তারপর।
         *
         * ⚠️ টাকার ফাঁকটাই একমাত্র জিনিস যা **মাপা যায়**, আর যেটা
         * মাপা যায় সেটাই আগে বলা উচিত।
         */
        if (bccomp($difference, '0', 4) !== 0) {
            return PurchaseBill::MATCH_MISMATCH;
        }

        $lines = $bill->lines->count();

        $withReceipt = $bill->lines->filter(
            fn ($line) => filled($line->purchase_receipt_line_id ?? null),
        )->count();

        $withOrder = $bill->lines->filter(
            fn ($line) => filled($line->purchase_order_line_id ?? null),
        )->count();

        /*
         * ⛔ প্রতিষ্ঠান বলেছে আদেশ ছাড়া মাল নেওয়া যাবে না, অথচ এই
         * বিলের পিছনে কোনো আদেশ নেই — ⓘ এটাই ব্যতিক্রম: মেলানোর মতো
         * তৃতীয় কাগজটাই নেই, অথচ থাকার কথা ছিল।
         *
         * ⚠️ সুইচটা বন্ধ থাকলে এটা ব্যতিক্রম **নয়** — তখন আদেশ ছাড়া
         * কেনা প্রতিষ্ঠানের নিজের নিয়ম, আর নিয়মকে ভুল বলা যায় না।
         */
        if ($withOrder === 0 && $this->settings->get('purchase.receipt_needs_order', false)) {
            return PurchaseBill::MATCH_EXCEPTION;
        }

        /*
         * ⚠️ **কিছু** সারি জোড়া, কিছু নয় — মিলকরণটা অসম্পূর্ণ।
         *
         * ── ⛔ প্রথম চেষ্টাটা এখানেই ভুল ছিল ──────────────────────────
         * আগে শর্তটা ছিল *"চালান আছে কিন্তু আদেশ নেই"*, আর তাতে
         * **প্রতিটা সরাসরি ক্রয়** আংশিক হয়ে যেত। ⓘ কিন্তু সেখানে
         * আদেশ না থাকাটাই স্বাভাবিক — কাগজ দুইটাই মেলে, আর দুই-মুখী
         * মিলকরণ একটা পূর্ণ মিলকরণ।
         *
         * ⭐ আংশিক মানে **ভিতরে অসমান**: একই বিলের কিছু সারি কাগজে
         * বাঁধা, কিছু নয় — আর ওটাই মানুষের দেখার জিনিস।
         */
        if (($withReceipt > 0 && $withReceipt < $lines)
            || ($withOrder > 0 && $withOrder < $lines)) {
            return PurchaseBill::MATCH_PARTIAL;
        }

        return PurchaseBill::MATCH_MATCHED;
    }

    /** ⭐ বিলের দর বনাম আদেশের দর — সরাসরি সারির আদেশ, বা চালানের পিছনের আদেশ ([[assertOrderPrices()]]-এর ডাক উপরে) */
    private function assertOrderPrices(PurchaseBill $bill): void
    {
        $bill->load(['lines.orderLine', 'lines.receiptLine.orderLine', 'lines.product']);

        foreach ($bill->lines as $line) {
            $orderLine = $line->orderLine ?? $line->receiptLine?->orderLine;

            if ($orderLine === null || bccomp((string) $line->rate, (string) $orderLine->rate, 4) === 0) {
                continue;
            }

            if ($this->settings->get('purchase.block_order_price_mismatch', true)) {
                throw ValidationException::withMessages([
                    'lines' => __('purchase::validation.order_price_mismatch', [
                        'product' => $line->product?->name() ?? '',
                        'ordered' => Money::format((string) $orderLine->rate),
                        'billed' => Money::format((string) $line->rate),
                    ]),
                ]);
            }

            if (in_array($bill->match_state, [PurchaseBill::MATCH_MATCHED, PurchaseBill::MATCH_PARTIAL, null], true)) {
                $bill->forceFill(['match_state' => PurchaseBill::MATCH_EXCEPTION])->save();
            }

            return;
        }
    }

    /**
     * দামের পার্থক্য মেনে নেওয়া হবে কি না — সেটিংস (নিয়ম ৭)।
     */
    private function assertDifferenceAllowed(PurchaseBill $bill, string $difference): void
    {
        if (! $this->settings->get('purchase.block_price_mismatch', true)) {
            return;
        }

        throw ValidationException::withMessages([
            'lines' => __('purchase::validation.price_mismatch', [
                'no' => $bill->document_no,
                'difference' => Money::format($difference),
            ]),
        ]);
    }

    /**
     * একই সরবরাহকারীর একই বিল নম্বর দুইবার নয়।
     *
     * সরবরাহকারী ভুল করে দুইবার একই বিল পাঠালে ধরা না পড়লে একই মালের দাম
     * দুইবার শোধ হয়ে যেত, আর সেটা ধরা পড়ত অনেক পরে — যদি আদৌ পড়ত।
     */
    /**
     * ⭐ একই সাপ্লায়ারের এই চালান আগে কোন বিলে এসেছে — সতর্কতার জন্য, থামানোর জন্য নয় (12 Dec 2026)।
     *
     * ⓘ বিল নম্বরের মতো কড়া নয় ([[assertBillNoIsFree()]]): এক চালানের মাল দুই বিলে ভাগ হওয়া হয়। ⓘ সব শাখা জুড়ে, বাতিল বাদ।
     */
    public function challanSeenBefore(int $supplierId, mixed $challanNo, ?int $exceptId = null): ?PurchaseBill
    {
        $challanNo = trim((string) ($challanNo ?? ''));

        if ($challanNo === '') {
            return null;
        }

        return PurchaseBill::acrossBranches()
            ->where('supplier_id', $supplierId)
            ->where('supplier_challan_no', $challanNo)
            ->where('status', '<>', DocumentStatus::CANCELLED)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->orderBy('id')
            ->first();
    }

    /** চালান নম্বর — ছাঁটা, খালি হলে null; ঘরটা না এলে আগেরটা */
    private static function challanOf(array $data, ?string $kept): ?string
    {
        if (! array_key_exists('supplier_challan_no', $data)) {
            return $kept;
        }
        $no = trim((string) ($data['supplier_challan_no'] ?? ''));

        return $no === '' ? null : $no;
    }

    private function assertBillNoIsFree(int $supplierId, mixed $billNo, ?int $exceptId = null): void
    {
        $billNo = trim((string) ($billNo ?? ''));

        if ($billNo === '') {
            return;
        }

        /*
         * ⛔ আগে সরবরাহকারীর সারিতে তালা, তারপর খোঁজ — পুরো-ERP অডিট, ১০ অক্টোবর ২০২৬, ক্রয় ⛔১। তালা ছাড়া দুটো অনুরোধ একসাথে
         * "নেই" দেখত আর একই বিল নম্বর দুবার বসত (ডাটাবেজে unique নেই)। ⓘ তালাটা লেনদেনের শেষ পর্যন্ত থাকে, তাই দ্বিতীয়জন
         * প্রথমজনের বিল দেখে থামে। সব ডাকা জায়গা লেনদেনের ভেতরে (create, update, updatePosted)।
         */
        DB::table('suppliers')->where('company_id', CompanyContext::id())->where('id', $supplierId)->lockForUpdate()->value('id');

        // ⭐ একই সরবরাহকারীর একই বিল অন্য শাখায়ও নয় — দুবার পরিশোধের ঝুঁকি (পুরো ERP অডিট, ক্রয় ⚠️৮, ৬ অক্টোবর ২০২৬)
        $exists = PurchaseBill::acrossBranches()
            ->where('supplier_id', $supplierId)
            ->where('supplier_bill_no', $billNo)
            ->where('status', '<>', DocumentStatus::CANCELLED)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'supplier_bill_no' => __('purchase::validation.duplicate_bill_no', ['no' => $billNo]),
            ]);
        }
    }

    private function assertEditable(PurchaseBill $bill): void
    {
        if ($bill->status !== DocumentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'status' => __('purchase::validation.only_draft_edits', ['no' => $bill->document_no]),
            ]);
        }
    }

    /** ⓘ উৎসে কর্তনের ঘর — খালি বা অ-সংখ্যা ০; ঋণাত্মক দরজার নিয়মে আগেই থামে (`min:0`) */
    private static function withheldField(array $data, string $key): string
    {
        $value = trim((string) ($data[$key] ?? ''));

        return preg_match('/^\d+(\.\d+)?$/', $value) === 1 ? bcadd($value, '0', 4) : '0.0000';
    }

    private function account(string $code): Account
    {
        // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা, ভুল খাতে বা অর্ধেক জাবেদায় নয় ([[StandardChart::accountFor()]])
        return StandardChart::accountFor($code);
    }

    private function resolveFinancialYear(Carbon $date): FinancialYear
    {
        $year = FinancialYear::query()
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->whereDate('ends_on', '>=', $date->toDateString())
            ->first();

        if ($year === null) {
            throw ValidationException::withMessages([
                'trx_date' => __('purchase::validation.no_financial_year', ['date' => $date->toDateString()]),
            ]);
        }

        return $year;
    }

    /**
     * ⭐ বিলের খাতার লাইনের পরিচয় — আমাদের বিল নম্বর · সরবরাহকারী · তাঁর বিল নম্বর · মাল গ্রহণ (GRN) (চেকলিস্ট ভা-১৩, ৭ নভেম্বর ২০২৬;
     * SAP-এর line item text আর reference, Odoo-র move line label)।
     *
     * ⓘ খতিয়ানে লাইন পড়ে বোঝা যায় কার কোন বিল, কোন চালানের মাল — কাগজ না খুলে। ⓘ যা নেই তা বাদ, ফাঁকা "·" নয়।
     */
    private function lineRef(PurchaseBill $bill): string
    {
        $grn = $bill->lines()->with('receiptLine.receipt')->get()
            ->map(fn ($line) => $line->receiptLine?->receipt?->document_no)
            ->filter()->unique()->values()->all();

        return collect([
            $bill->document_no,
            $bill->supplier?->name(),
            filled($bill->supplier_bill_no) ? __('purchase::message.their_bill', ['no' => $bill->supplier_bill_no]) : null,
            $grn !== [] ? __('purchase::message.grn', ['no' => implode(', ', $grn)]) : null,
        ])->filter(fn ($part) => filled($part))->implode(' · ');
    }
}
