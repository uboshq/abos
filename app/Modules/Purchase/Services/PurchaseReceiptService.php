<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Engines\Approval\DocumentApproval;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\FinancialYear;
use App\Models\IssuedNumber;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\ReadsPackedQuantities;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchase\Events\GoodsReceived;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Purchase\Models\PurchaseOrderLine;
use App\Modules\Purchase\Models\PurchaseReceipt;
use App\Modules\Purchase\Models\PurchaseReceiptLine;
use App\Modules\Supplier\Models\Supplier;
use App\Modules\Supplier\Services\SupplierCreditWall;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * মাল বুঝে নেওয়া — কী সত্যিই এসেছে।
 *
 * ── এই ফাইলের একটাই কেন্দ্রীয় সিদ্ধান্ত ──────────────────────────────
 * স্টক আর হিসাব একই ট্রানজেকশনে বসে (প্ল্যান WP-0.3)। ইভেন্টে বা কিউতে
 * করলে একটা বসে অন্যটা ব্যর্থ হতে পারত, আর তখন গুদামে মাল থাকত অথচ খাতায়
 * থাকত না — কোনো ভুল বার্তা ছাড়াই। ওই অমিলটা ধরা পড়ত মাস শেষে, যখন আর
 * মনে নেই কোন চালানটা গোলমাল করেছিল।
 *
 * দায়টা এখনো সরবরাহকারীর নামে বসে না:
 *
 *     Dr  মজুদ পণ্য (1120)
 *     Cr  প্রাপ্ত মাল, বিল আসেনি (2160)
 *
 * কারণ ট্রাক আসে সোমবার আর বিল আসে বৃহস্পতিবার। ওই তিন দিন মালটা গুদামে
 * আছে, তার দাম আছে — কিন্তু কত টাকার বিল আসবে তা এখনো কাগজে নেই। বিলের
 * দিনে হিসাব বসালে ওই তিন দিন ব্যালেন্স শিট মিথ্যা বলত।
 */
final class PurchaseReceiptService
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
        private readonly PurchaseBillService $bills,
        private readonly OrderLineIntake $intake,
    ) {}

    /**
     * মাল বুঝে নেওয়া নিশ্চিত — আর সাথে সাথে তার বিল।
     *
     * ── ⭐ মালিকের নির্দেশ, ১৯ সেপ্টেম্বর ২০২৬ ─────────────────────────
     * *"Goods Received করবে, তখন অটো purchase invoice জেনারেট হবে।"* ⓘ তাই
     * ক্রয় বিলের পাতায় আর "নতুন বিল" নেই; পর্দার "নিশ্চিত" বোতাম এটাই ডাকে।
     *
     * ── ⚠️ কেন [[confirm()]] নিজে বিল বানায় না ─────────────────────────
     * `confirm()` মাল আর খাতার একটা পরিষ্কার ঘটনা, আর অনেক পরীক্ষা ও পথ
     * তাকে আলাদা করে ডাকে — কেউ কেউ তার পরে নিজেই বিল বানায় (আদেশ ধরে বা
     * আংশিক)। ⛔ ওখানে বিল গুঁজে দিলে ঐ সব পথে বিল দুইবার হত বা আটকাত।
     *
     * ── সীমানা, [[DirectPurchaseService::complete()]]-এর হুবহু কারণে ─────
     *   ১. মাল গ্রহণ — নিজের লেনদেনে (`confirm()`)।
     *   ২. বিলের খসড়া — নিজের লেনদেনে।
     *   ৩. বিলের সই — লেনদেনের বাইরে: ছক থাকলে বিল খসড়া হয়ে অনুমোদনের
     *      অপেক্ষায় থাকে, আর অনুরোধটা মুছে যায় না।
     *
     * ⚠️ বিল না হলেও মাল গ্রহণ ফেরে না — মাল তো সত্যিই গুদামে। ⓘ কারণটা
     * পর্দায় যায়, আর মাল গ্রহণের পাতায় "বিল তৈরি করুন" বোতাম থাকে
     * ([[billFor()]])।
     *
     * @return array{receipt: PurchaseReceipt, bill: ?PurchaseBill, held: bool, problem: ?string}
     */
    public function confirmAndBill(PurchaseReceipt $receipt): array
    {
        $receipt = $this->confirm($receipt);

        return ['receipt' => $receipt, ...$this->billFor($receipt)];
    }

    /**
     * নিশ্চিত মাল গ্রহণের বাকি থাকা অংশের বিল — তৈরি, আর পারলে নিশ্চিত।
     *
     * ⓘ দুই জায়গা থেকে আসে: [[confirmAndBill()]], আর মাল গ্রহণের পাতার
     * "বিল তৈরি করুন" বোতাম (পুরনো মাল গ্রহণ, বা যেটার বিল আটকে গিয়েছিল)।
     *
     * @return array{bill: ?PurchaseBill, held: bool, problem: ?string}
     */
    public function billFor(PurchaseReceipt $receipt): array
    {
        if ($receipt->status !== DocumentStatus::CONFIRMED) {
            return ['bill' => null, 'held' => false, 'problem' => __('purchase::validation.receipt_not_confirmed', [
                'no' => $receipt->document_no,
            ])];
        }

        try {
            $bill = $this->bills->fromReceipt($receipt);
        } catch (ValidationException $e) {
            return ['bill' => null, 'held' => false, 'problem' => collect($e->errors())->flatten()->first()];
        }

        if ($bill === null) {
            return ['bill' => null, 'held' => false, 'problem' => null];
        }

        try {
            return ['bill' => $this->bills->confirm($bill), 'held' => false, 'problem' => null];
        } catch (HeldForApproval) {
            // ⓘ খসড়া বিল অনুমোদনের অপেক্ষায় — অনুরোধটা ইনবক্সে
            return ['bill' => $bill->fresh(), 'held' => true, 'problem' => null];
        } catch (ValidationException $e) {
            // ⓘ খসড়া থেকে যায় — বিলের পাতা থেকে সারিয়ে নিশ্চিত করা যায়
            return ['bill' => $bill->fresh(), 'held' => false, 'problem' => collect($e->errors())->flatten()->first()];
        }
    }

    /**
     * চালান তৈরি — খসড়া, কিছুই নড়ে না।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function create(array $data, array $lines): PurchaseReceipt
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.no_lines')]);
        }

        return DB::transaction(function () use ($data, $lines) {
            $trxDate = Carbon::parse($data['trx_date'] ?? now());
            $year = $this->resolveFinancialYear($trxDate);

            $order = $this->resolveOrder($data['purchase_order_id'] ?? null);
            $warehouse = $this->resolveWarehouse($data['warehouse_id'] ?? null);

            // চালানের শাখা গুদামের শাখা — মালটা যেখানে নামল সেখানেই
            $branchId = $warehouse->branch_id ?? CompanyContext::branchId();
            $branchId = $branchId === null ? null : (int) $branchId;

            // ⛔ নম্বরও সেই শাখার সিরিজে, উপরের শাখার নয় — RCV-0143 / মালিক: *"কোনোভাবেই অন্য শাখায় নয়"* (ec, ১৯ অক্টোবর ২০২৬)
            $documentNo = $this->numbers->next('GRN', $branchId);

            $receipt = PurchaseReceipt::create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $branchId,
                'financial_year_id' => $year->id,
                'document_no' => $documentNo,
                'supplier_id' => $order?->supplier_id ?? $data['supplier_id'],
                'warehouse_id' => $warehouse->id,
                'purchase_order_id' => $order?->id,
                'trx_date' => $trxDate->toDateString(),
                'supplier_challan_no' => $data['supplier_challan_no'] ?? null,
                'narration' => $data['narration'] ?? null,
                'status' => DocumentStatus::DRAFT,
                'created_by' => auth()->id(),
            ]);

            $this->replaceLines($receipt, $lines);

            // ⭐ আনলোডিং — দরজা পাঠালে বাছাই, আর কার্টন ও ভাগ সবসময় (মালিক, ১৮ নভেম্বর ২০২৬; [[ChargesUnloading]])
            $this->stampUnloading($receipt, $receipt->lines()->get(), 'received_qty', $data);

            IssuedNumber::query()
                ->where('document_no', $documentNo)
                ->whereNull('source_id')
                ->update([
                    'source_type' => PurchaseReceipt::drillSourceType(),
                    'source_id' => $receipt->id,
                ]);

            return $receipt->fresh(['lines']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function update(PurchaseReceipt $receipt, array $data, array $lines): PurchaseReceipt
    {
        $this->assertEditable($receipt);

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.no_lines')]);
        }

        return DB::transaction(function () use ($receipt, $data, $lines) {
            // ⛔ তালা, তারপর "এখনো খসড়া?" আবার — পাশের ট্যাবে পাকা হয়ে গেলে পাকা কাগজের লাইন মুছে নতুন লেখা হত, খাতা আর মজুদ
            // পুরনো লাইনে (Purchase নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[AnEditLandedOnAConfirmedPaperTest]])
            $this->lockFresh($receipt);
            $this->assertEditable($receipt);

            $trxDate = Carbon::parse($data['trx_date'] ?? $receipt->trx_date);
            $warehouse = $this->resolveWarehouse($data['warehouse_id'] ?? $receipt->warehouse_id);

            $receipt->update([
                'warehouse_id' => $warehouse->id,
                'branch_id' => $warehouse->branch_id ?? $receipt->branch_id,
                'trx_date' => $trxDate->toDateString(),
                'supplier_challan_no' => $data['supplier_challan_no'] ?? null,
                'narration' => $data['narration'] ?? null,
                'financial_year_id' => $this->resolveFinancialYear($trxDate)->id,
            ]);

            $this->replaceLines($receipt, $lines);

            // ⭐ আনলোডিং — দরজা পাঠালে বাছাই, আর কার্টন ও ভাগ সবসময় (মালিক, ১৮ নভেম্বর ২০২৬; [[ChargesUnloading]])
            $this->stampUnloading($receipt, $receipt->lines()->get(), 'received_qty', $data);

            return $receipt->fresh(['lines']);
        });
    }

    /**
     * ⭐ খসড়া মাল গ্রহণের আনলোডিং — মাল গ্রহণের পাতার কার্ড আর ফোন থেকে (মালিক, ১৮ নভেম্বর ২০২৬: "ওকে")।
     *
     * ⓘ বাছাই (নগদ · বাকি · সরবরাহকারী · লাগেনি), অঙ্ক, আর সারি ধরে হাতের কার্টনপ্রতি দর (`$rates`: সারির id → দর; খালি = সমান ভাগ)।
     * ⛔ কেবল খসড়ায় — পাকা কাগজের মালের দাম আর খাতা আগেই বসেছে। তালা, তারপর আবার দেখা ([[update()]]-এর একই কারণ)।
     *
     * @param  array<string, mixed>  $data  `unload_mode`, `unload_amount`, `unload_account_id`, `unload_contractor_id`, `unload_reason`
     * @param  array<int|string, mixed>  $rates
     */
    public function setUnloading(PurchaseReceipt $receipt, array $data, array $rates = []): PurchaseReceipt
    {
        return DB::transaction(function () use ($receipt, $data, $rates) {
            $this->lockFresh($receipt);

            if ($receipt->status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'unload_mode' => __('supplier::labour.only_draft', ['no' => $receipt->document_no]),
                ]);
            }

            $lines = $receipt->lines()->get();

            foreach ($lines as $line) {
                if (! array_key_exists($line->id, $rates) && ! array_key_exists((string) $line->id, $rates)) {
                    continue;
                }

                $given = $rates[$line->id] ?? $rates[(string) $line->id] ?? null;
                $line->forceFill([
                    'unload_rate' => $given === null || $given === '' || ! is_numeric($given) || bccomp((string) $given, '0', 4) < 0
                        ? null : bcadd((string) $given, '0', 4),
                ])->save();
            }

            $this->stampUnloading($receipt, $receipt->lines()->get(), 'received_qty', $data + ['unload_mode' => null]);

            return $receipt->fresh(['lines']);
        });
    }

    /**
     * মাল বুঝে নেওয়া হলো — স্টক বাড়ে, দায় জন্মায়, একই ট্রানজেকশনে।
     */
    /**
     * নতুন বিক্রয়মূল্য পণ্যে বসানো — মাল বুঝে নেওয়ার মুহূর্তেই।
     *
     * ── কেন বিলের অপেক্ষা করা যায় না ────────────────────────────────
     * ডিপোতে চালান আসে আগে, বিল পরে — কখনো সাতদিন পরে। ততক্ষণ মালটা
     * তাকে থাকে **পুরনো দামে**, আর নতুন দরে কেনা মাল পুরনো দরে বিক্রি
     * হয়ে যায়। ৪% মার্জিনের ব্যবসায় ওই কয়দিনেই মুনাফাটা মুছে যায়।
     *
     * ── null আর শূন্য এক নয় ─────────────────────────────────────────
     * খালি রাখা মানে "দাম বদলাব না" — পণ্যের আগের দামটাই টেকে। শূন্য
     * মানে "বিনামূল্যে"। দুইটা এক করে ফেললে দাম না বদলাতে চাওয়া
     * প্রতিটা লাইন পণ্যটার দাম শূন্য করে দিত, আর প্রথম বিক্রিতেই পুরো
     * ক্রয়মূল্য লোকসান দেখাত।
     *
     * নিয়মটা বিলের `applySalesPrices()`-এর হুবহু একই — ইচ্ছাকৃত। মাল
     * কোন পথে ঢুকল তার উপর দাম নির্ভর করলে দুই পথে দুই দাম হত।
     */
    private function applySalesPrices(PurchaseReceipt $receipt): void
    {
        foreach ($receipt->lines as $line) {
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
            // ⓘ আগের দাম সারিতে রাখা — বাতিলে ফেরানোর জন্য ([[restorePrices()]]; fe, ১৩ অক্টোবর ২০২৬)
            $line->forceFill([
                'prior_purchase_price' => $line->product->purchase_price,
                'prior_sale_price' => $line->sales_price === null ? null : $line->product->sale_price,
            ])->save();

            $line->product->update(['purchase_price' => (string) $line->rate]);

            if ($line->sales_price === null) {
                continue;
            }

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

            $line->product->update(['sale_price' => $line->sales_price] + $policy);
        }
    }

    public function confirm(PurchaseReceipt $receipt): PurchaseReceipt
    {
        if ($receipt->status !== DocumentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'status' => __('purchase::validation.only_draft_confirms', ['no' => $receipt->document_no]),
            ]);
        }

        $receipt->loadMissing(['lines', 'warehouse']);

        if ($receipt->lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.no_lines')]);
        }

        /*
         * ⛔ আনলোডিং বাছা না হলে পাকা নয় — মালিক, ১৮ নভেম্বর ২০২৬ ("ওকে"): নগদে, ঠিকাদারের কাছে বাকি, সরবরাহকারী দিয়েছেন, বা
         * লাগেনি (কারণসহ)। ⓘ সইয়ের আগে — অসম্পূর্ণ কাগজ সইয়ের ইনবক্সে যায় না ([[ChargesUnloading::assertUnloadingChosen()]])।
         */
        $this->assertUnloadingChosen($receipt);

        /*
         * ⭐ অনুমোদন — মালিকের সিদ্ধান্ত, ১৮ সেপ্টেম্বর ২০২৬।
         *
         * মালিকের কথা: *"এখন সব জায়গায় এপ্রুভাল দিয়ে টেস্ট কর, পরে যে
         * যে জায়গায় লাগবে না তাও উঠিয়ে দিব"*।
         *
         * ⚠️ সারিটা কারো আজকের কাজ থামায় না: ছক না বসানো পর্যন্ত
         * `assertClear()` চুপচাপ ফিরে যায়, আর কাজ আগের মতোই চলে।
         * ⓘ কত টাকার উপরে সই লাগবে সেটা প্রতিটা কোম্পানি নিজে বসায় —
         * এক ডিপোর "বড় কাজ" আরেকটার রোজকার কাজ।
         */
        /*
         * ⛔ সরবরাহকারীর বাকির দেয়াল — সইয়ের আগে (মালিক, ১৮ নভেম্বর ২০২৬; [[SupplierCreditWall]])। ⓘ মাল গ্রহণের পুরো মূল্য নতুন
         * বাকি (GRNI-তে তাঁর নামে বসে); পরে এই চালানের বিল কেবল দামের ফারাকটুকু যোগ করে ([[PurchaseBillService::newCreditOf()]])।
         */
        $supplier = Supplier::query()->withoutGlobalScopes()->where('company_id', $receipt->company_id)->find($receipt->supplier_id);

        if ($supplier !== null) {
            app(SupplierCreditWall::class)->assertRoom($supplier, (string) $receipt->total);
        }

        $print = $this->approvals->assertClear(
            document: $receipt,
            module: 'purchase',
            action: 'receipt',
            field: 'status',
            reason: $receipt->narration,
        );

        $confirmed = DB::transaction(function () use ($receipt, $print) {
            /*
             * ⛔ মাল গ্রহণের সারিতে তালা, অবস্থা তাজা — abos-63-এর তালিকা (abos-bb-র নিরীক্ষার বাকি), ২ অক্টোবর ২০২৬
             * ([[ThePurchaseBillWasConfirmedFromTwoTabsTest]])। ⓘ উপরের "খসড়া কি না" হাতের কপি থেকে: দুই ট্যাব থেকে
             * একই মাল গ্রহণ নিশ্চিত হলে দ্বিতীয়টাও মাল আবার গুদামে তুলতে যেত।
             */
            $this->lockFresh($receipt);

            if ($receipt->status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => __('purchase::validation.only_draft_confirms', ['no' => $receipt->document_no]),
                ]);
            }

            // ⛔ যাচাই আর তালার মাঝে কাগজ বদলালে কিছুই খাতায় নয় ([[DocumentApproval::assertUnchangedSince()]], ১৩ অক্টোবর ২০২৬)
            $this->approvals->assertUnchangedSince($receipt, $print, 'status');

            // ⛔ দেয়াল আবার, সরবরাহকারীর সারিতে তালা দিয়ে — তাজা দেনায় (১৮ নভেম্বর ২০২৬)
            app(SupplierCreditWall::class)->assertRoomLocked((int) $receipt->supplier_id, (string) $receipt->total);

            /*
             * ⛔ আদেশের সীমা আবার — ঠিক এখানে, মাল ঢোকার আগের মুহূর্তে।
             *
             * ⚠️ খসড়া লেখার দিন সীমা দেখা হয়েছিল, কিন্তু GRN অনুমোদনের
             * অপেক্ষায় থাকতে থাকতে আদেশ ধরে একটা বিল একই মাল ঢুকিয়ে দিতে
             * পারে — তখন এই নিশ্চিত করা মালটা দ্বিতীয়বার তুলত (মাপা:
             * `TheBillAndTheReceiptBothBroughtTheGoodsTest`)।
             */
            $this->assertWithinOrder($receipt);

            // ⓘ তালার ভিতরে বাছাই আবার — পাশের ট্যাবে বদলে থাকলে তাজা কপিই সত্য
            $this->assertUnloadingChosen($receipt);

            /*
             * ⭐ আনলোডিংয়ের ভাগ — এখনই আবার গোনা, তাজা সারি থেকে (IAS 2: মাল হাতে পাওয়ার খরচ মালের দাম)। ⓘ নিচে প্রতিটা সারির
             * খরচের স্তরে যোগ হয়, আর খাতায় ঠিক এই যোগফলই মজুদে ([[postToLedger()]]) — দুই খাতা মেলে।
             */
            $unloadShares = $this->spreadUnloading($receipt, $receipt->lines()->get(), 'received_qty');

            foreach ($receipt->lines as $line) {
                /*
                 * প্রতিটা লাইনের জন্য একটা করে চলাচল, এবং source হিসেবে
                 * চালানের লাইনের id — চালানের id নয়।
                 *
                 * তাতে "এই ৪০ বস্তা কোথা থেকে এল" প্রশ্নের উত্তরে ঠিক ওই
                 * লাইনটাই দেখানো যায়, পুরো চালানটা নয়। এক চালানে একই পণ্য
                 * দুইবার থাকলে (দুই দরে) পার্থক্যটা তখনই ধরা পড়ে।
                 */
                // লট ধরা পণ্যে লটটা এখানেই জন্মায় — মালের সাথে একসাথে
                $batch = $this->lotFor($line, $receipt->supplier_challan_no ?: $receipt->document_no);

                $this->stock->move(
                    product: $line->product,
                    warehouse: $receipt->warehouse,
                    sourceType: PurchaseReceipt::STOCK_SOURCE,
                    sourceId: $receipt->id,

                    /*
                     * ⚠️ `floor` নয়, `unplaced` — কারণ ও নজির
                     * [[PurchaseBillService]]-এ। রিসিভ মানে গাড়ি থেকে
                     * নামল; বুঝে নেওয়া আলাদা ধাপ।
                     */
                    unplaced: (string) $line->received_qty,
                    date: $receipt->trx_date,
                    documentNo: $receipt->document_no,
                    batch: $batch,
                );

                /*
                 * ফ্রি মাল নিজের ভাণ্ডারে — বিক্রয়যোগ্য মজুদে নয়।
                 *
                 * "১০ কার্টন কিনলে ১ কার্টন ফ্রি" — ওই কার্টনটা গাড়িতে
                 * একসাথেই আসে, তাই এখানেই ঢোকে। ব্যয়-স্তরে কিছু যায়
                 * না: তার ক্রয়মূল্য নেই, আর সেটাই আলাদা ভাণ্ডারের কারণ।
                 */
                if (bccomp((string) $line->free_qty, '0', 4) > 0) {
                    $this->stock->move(
                        product: $line->product,
                        warehouse: $receipt->warehouse,
                        sourceType: PurchaseReceipt::STOCK_SOURCE.':free',
                        sourceId: $receipt->id,
                        date: $receipt->trx_date,
                        documentNo: $receipt->document_no,

                        /* ⚠️ `free` নয়, `unplacedFree` — কারণ ও নজির
                           [[PurchaseBillService::bringInFree()]]-এ */
                        unplacedFree: (string) $line->free_qty,

                        // ফ্রি কার্টনেও একই লট নম্বর ছাপা থাকে, আর
                        // মেয়াদোত্তীর্ণ ফ্রি ওষুধ বিক্রির চেয়ে কম
                        // বিপজ্জনক নয় — রিকলেও ওগুলো ধরা পড়তে হবে
                        batch: $batch,
                    );
                }

                /*
                 * মালের সাথে তার দামও ঢোকে — এখানেই, একই লেনদেনে।
                 *
                 * ── কেন চালানের দর, বিলের নয় ────────────────────────
                 * বিল পরে আসে, আর মাঝখানে মাল বিক্রি হয়ে যেতে পারে।
                 * বিলের অপেক্ষা করলে ততক্ষণ ওই মালের কোনো দাম থাকত না,
                 * আর বিক্রয় থেমে যেত। সরবরাহকারী পরে অন্য দরে বিল
                 * পাঠালে পার্থক্যটা মূল্য-পার্থক্য খাতে যায় (বিলের
                 * পোস্টিং দেখুন) — মজুদের দর বদলায় না, কারণ মালটা তো
                 * একই মাল।
                 *
                 * স্তর প্রতি লাইনে একটা, চালানে একটা নয়: এক চালানে একই
                 * পণ্য দুই দরে এলে দুইটা আলাদা স্তরই সত্যি।
                 */
                $share = $unloadShares[(int) $line->id] ?? '0';

                if (bccomp($share, '0', 4) > 0) {
                    /*
                     * ⭐ আনলোডিংয়ের ভাগ মালের দামে — মোট দামটাই স্থির ([[CostLayerService::receiveWorth()]]), তাই স্তরের যোগফল হুবহু
                     * সারির মূল্য + ভাগ; ভাগ করার পয়সা কাটা পড়ে হারায় না।
                     */
                    $this->costs->receiveWorth(
                        product: $line->product,
                        qty: (string) $line->received_qty,
                        value: bcadd(bcmul((string) $line->received_qty, (string) $line->rate, 4), $share, 4),
                        sourceType: PurchaseReceipt::STOCK_SOURCE,
                        sourceId: $receipt->id,
                        documentNo: $receipt->document_no,
                        date: $receipt->trx_date,
                        batch: $batch,
                        supplierId: (int) $receipt->supplier_id,
                    );

                    continue;
                }

                $this->costs->receive(
                    product: $line->product,
                    qty: (string) $line->received_qty,
                    unitCost: (string) $line->rate,
                    sourceType: PurchaseReceipt::STOCK_SOURCE,
                    sourceId: $receipt->id,
                    documentNo: $receipt->document_no,
                    date: $receipt->trx_date,

                    // ⭐ স্তরও লট চেনে — বাছা লট বেচলে খরচ এই স্তর থেকে (চূড়ান্ত অডিট, [[CostLayerService::issue()]])
                    batch: $batch,

                    // ⭐ আর মালটা কার — প্রিন্সিপালের "আসল" কমিশন এখান থেকে পড়ে (৬ অক্টোবর ২০২৬)
                    supplierId: (int) $receipt->supplier_id,
                );
            }

            $this->applySalesPrices($receipt);

            $this->postToLedger($receipt, $unloadShares);

            $receipt->update(['status' => DocumentStatus::CONFIRMED]);

            return $receipt->fresh(['lines']);
        });

        /*
         * ⭐ ঘটনাটা লেনদেনের **বাইরে** — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ── ⓘ কেন বাইরে ───────────────────────────────────────────
         * ভিতরে ছুড়লে একজন শ্রোতার ব্যতিক্রম গোটা গ্রহণটাই ফিরিয়ে
         * দিত — অর্থাৎ ট্রাক থেকে নামা মাল খাতায় উঠত না, কারণ একটা
         * পরিদর্শনের কাগজ খুলতে পারেনি। ⛔ মাল আসা থামানো আর একটা
         * কাগজ না খোলা এক জিনিস নয়।
         *
         * ⚠️ উল্টো ঝুঁকিটাও সত্যি: শ্রোতা ব্যর্থ হলে মাল ঢুকে যায় আর
         * কাগজটা খোলে না। ⓘ কিন্তু ব্যর্থতাটা **নীরব নয়** — ব্যতিক্রমটা
         * উপরে যায়, আর ব্যবহারকারী দেখেন। নজিরটা
         * [[InvoiceConfirmed]]-এর, আর কারণটাও একই।
         *
         * ⛔ দাখিলা, স্টক চলাচল আর নম্বর — তিনটাই উপরের লেনদেনে হয়ে
         * গেছে, আর সেখানেই থাকবে: ইভেন্ট একদিন হারায়, খাতা হারানো
         * যায় না।
         */
        event(GoodsReceived::from($confirmed));

        return $confirmed;
    }

    /**
     * বাতিল — স্টক ও খতিয়ান দুটোই উল্টো সারিতে ফেরে, মুছে নয়।
     *
     * "গতকাল স্টক কত ছিল" প্রশ্নের উত্তর থাকতে হবে (প্ল্যান: স্টক চলাচল
     * append-only)। সারি মুছে ফেললে গতকালের রিপোর্ট আজ বদলে যেত, আর কেন
     * বদলাল তার কোনো চিহ্ন থাকত না।
     */
    public function cancel(PurchaseReceipt $receipt, string $reason, Carbon|string|null $onDate = null): PurchaseReceipt
    {
        if ($receipt->status === DocumentStatus::CANCELLED) {
            throw ValidationException::withMessages([
                'status' => __('purchase::validation.already_cancelled', ['no' => $receipt->document_no]),
            ]);
        }

        $receipt->loadMissing(['lines', 'warehouse']);

        $this->assertNotBilled($receipt);

        $date = $onDate === null ? now() : Carbon::parse($onDate);

        return DB::transaction(function () use ($receipt, $reason, $date) {
            /*
             * ⛔ তালা, তারপর আবার দেখা — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
             * ⚠️ উপরের দুইটা যাচাই হাতের কপি দেখে, তালা ছাড়া: দুই ট্যাব থেকে একই চালান বাতিল করলে দ্বিতীয়টাও
             * "নিশ্চিত" দেখে মাল আর খাতা আবার উল্টাতে যেত, আর মাঝে বিল বসলে বিল-হওয়া চালানও বাতিল হত।
             * ⓘ বিলের সারিতে যেমন ([[PurchaseBillService::cancel()]]), এখানেও সারিটা তালায় তাজা পড়া হয়।
             */
            $this->lockFresh($receipt);

            if ($receipt->status === DocumentStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => __('purchase::validation.already_cancelled', ['no' => $receipt->document_no]),
                ]);
            }

            $this->assertNotBilled($receipt);

            if ($receipt->status === DocumentStatus::CONFIRMED) {
                /*
                 * দামটা আগে তোলা হয়, মাল সরানোর আগে — ইচ্ছাকৃতভাবে।
                 *
                 * ওই চালানের মাল ইতিমধ্যে বিক্রি হয়ে গেলে withdraw()
                 * থামিয়ে দেয়, আর তখন স্টকও নড়ে না। উল্টো ক্রমে করলে
                 * মাল সরানোর পর দাম তুলতে গিয়ে থামত, আর অর্ধেক কাজ
                 * হওয়া অবস্থায় লেনদেনটা ফেরত যেত — ফল একই, কিন্তু
                 * ব্যবহারকারী ততক্ষণে "স্টক কমে গেছে" দেখে ফেলতেন।
                 */
                // ⓘ বাতিলের দিনে স্তর খালি, মুছে নয় (⚠️৫, [[CostLayerService::cancelLayers()]])
                $this->costs->cancelLayers(PurchaseReceipt::STOCK_SOURCE, $receipt->id, $date);

                /*
                 * ⭐ মাল ফেরে যেখানে আছে সেখান থেকেই, নিজের লট সহ — ২৯ সেপ্টেম্বর ২০২৬।
                 *
                 * ── কী ভেঙেছিল ──────────────────────────────────────────
                 * `confirm()` মাল ঢোকায় `unplaced` ঘরে, লট সহ; কিন্তু এখানে
                 * প্রতিটা লাইন `floor` থেকে তোলা হত, **লট ছাড়া**, আর
                 * `unplaced` ছোঁয়া হত না। ফল: না-বসানো চালান বাতিল করলে
                 * অন্য লটের তাকের মাল কাটা যেত (বা "যথেষ্ট নেই" বলে
                 * থামত), আর বাতিল করা মাল তখনো বসানো ও বেচা যেত। পুরো
                 * বসানো চালানেও লটের হিসাব ফিরত না — মাপা:
                 * `TheCancelledReceiptLeftItsGoodsWaitingToBePlacedTest`।
                 *
                 * ── কেন reverse() ──────────────────────────────────────
                 * বসানোর সারিও এই চালানের উৎসেই লেখা হয়
                 * ([[StockService::place()]])। তাই উৎসের সব সারি উল্টালে
                 * যা বসেনি তা অপেক্ষার ঘর থেকে, যা বসেছে তা তাক থেকে —
                 * আংশিক বসানোও আপনাআপনি ঠিক, আর লটটাও সারি থেকেই আসে।
                 * নজির [[PurchaseBillService::takeBackDirectLines()]]।
                 *
                 * ⚠️ বেচা হয়ে গেলে তাকের উল্টো সারিতে StockService নিজেই
                 * আটকায় ("তাকে যা নেই তা বের করা যায় না") — আগের মতোই।
                 * ফ্রি মালও (`:free`) একইভাবে ফেরে।
                 */
                foreach ([PurchaseReceipt::STOCK_SOURCE, PurchaseReceipt::STOCK_SOURCE.':free'] as $source) {
                    $this->stock->reverse(
                        sourceType: $source,
                        sourceId: $receipt->id,
                        reversedType: $source.':cancel',
                        date: $date,
                        narration: $reason,
                    );
                }

                $this->posting->reverse(
                    sourceType: PurchaseReceipt::drillSourceType(),
                    sourceId: $receipt->id,
                    reversalDate: $date,
                    reason: $reason,
                );
            }

            $this->restorePrices($receipt);

            $receipt->update([
                'status' => DocumentStatus::CANCELLED,
                'cancelled_by' => auth()->id(),
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $receipt->fresh(['lines']);
        });
    }

    /**
     * ⛔ বাতিল রসিদের দাম পণ্য থেকে সরে, আগের দামে ফেরে — fe, ১৩ অক্টোবর ২০২৬ ([[ACancelledReceiptLeftItsPricesTest]])।
     *
     * ⚠️ আগে বাতিলের পরেও পণ্যের ক্রয়মূল্য (আর বলা থাকলে বিক্রয়মূল্য) বাতিল রসিদের দরেই থাকত — পরের কেনাবেচা ভুল দরে শুরু।
     * ⓘ ফেরে কেবল যদি পণ্যে এখনো এই রসিদেরই দাম থাকে: পরে আরেকটা কাগজ দাম বদলে থাকলে সেটাই সাম্প্রতিক, ছোঁয়া হয় না।
     */
    private function restorePrices(PurchaseReceipt $receipt): void
    {
        foreach ($receipt->lines()->with('product')->get() as $line) {
            $product = $line->product;

            if ($product === null) {
                continue;
            }

            $back = [];

            if ($line->prior_purchase_price !== null && bccomp((string) $product->purchase_price, (string) $line->rate, 4) === 0) {
                $back['purchase_price'] = (string) $line->prior_purchase_price;
            }

            if ($line->prior_sale_price !== null && $line->sales_price !== null
                && bccomp((string) $product->sale_price, (string) $line->sales_price, 4) === 0) {
                $back['sale_price'] = (string) $line->prior_sale_price;
            }

            if ($back !== []) {
                $product->update($back);
            }
        }
    }

    /**
     * খতিয়ানে বসানো — মজুদ বাড়ল, অপেক্ষমাণ দায় জন্মাল।
     */
    /**
     * @param  array<int, string>  $unloadShares  সারির id → আনলোডিংয়ের ভাগ ([[ChargesUnloading::spreadUnloading()]])
     */
    private function postToLedger(PurchaseReceipt $receipt, array $unloadShares = []): void
    {
        $total = (string) $receipt->total;

        if (bccomp($total, '0', 4) <= 0) {
            throw ValidationException::withMessages([
                'lines' => __('purchase::validation.zero_value_receipt'),
            ]);
        }

        $inventory = $this->account(StandardChart::INVENTORY);
        $pending = $this->account(StandardChart::GOODS_RECEIVED_NOT_INVOICED);

        $this->posting->post(
            sourceType: PurchaseReceipt::drillSourceType(),
            sourceId: $receipt->id,
            trxDate: $receipt->trx_date,
            lines: [
                [
                    'account_id' => $inventory->id,
                    'debit' => $total,
                    'narration' => __('purchase::message.stock_in', ['no' => $receipt->document_no]),
                ],
                [
                    /*
                     * সরবরাহকারীর নাম এখানেই বসে, যদিও খাতটা তার প্রদেয় নয়।
                     *
                     * নাহলে ২১৬০ খাতটা খুলে দেখা যেত "মোট ৮০,০০০ ঝুলে আছে"
                     * অথচ কার কাছে তা জানা যেত না, আর তাগাদা দিতে হলে
                     * প্রতিটা চালান আলাদা করে খুলতে হত।
                     */
                    'account_id' => $pending->id,
                    'credit' => $total,
                    'party_type' => 'supplier',
                    'party_id' => $receipt->supplier_id,
                    'narration' => __('purchase::message.awaiting_bill', ['no' => $receipt->document_no]),
                ],

                /*
                 * ⭐ আনলোডিং — Dr মজুদ (স্তরে যতটা বসল ঠিক ততটা) / Cr টিল (নগদ) বা ২১১৭ ঠিকাদারের নামে (বাকি)।
                 * ⓘ কাগজের নিজের দাখিলায় — বাতিলের উল্টো দাখিলায় এটাও ফেরে ([[cancel()]]); সরবরাহকারী দিলে বা লাগেনি হলে কিছু নয়।
                 */
                ...$this->unloadingLines($receipt, $unloadShares),
            ],
            documentNo: $receipt->document_no,
            branchId: $receipt->branch_id,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function replaceLines(PurchaseReceipt $receipt, array $lines): void
    {
        $receipt->lines()->delete();

        $total = '0';
        $lineNo = 0;

        // ⭐ খালি লটে নিজে থেকে নম্বর — একটা কাগজ, একটা লট ([[PurchaseLots]], মালিক, ৫ অক্টোবর ২০২৬)
        $autoLot = null;
        $tracked = Product::query()
            ->whereIn('id', array_map(fn (array $line) => (int) ($line['product_id'] ?? 0), $lines))
            ->where('track_batch', true)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($lines as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $qty = $this->positive($line['received_qty'] ?? null, 'received_qty');
            $rate = $this->money($line['rate'] ?? null);

            $product = Product::query()->find($productId);

            if ($productId <= 0 || $product === null) {
                throw ValidationException::withMessages(['lines' => __('purchase::validation.unknown_product')]);
            }

            // "২ বাক্স @ ৮০০" — পরিমাণ আর দর একসাথে পণ্যের এককে নামে
            $pack = $this->packed($product, $qty, $line['unit_id'] ?? null, $rate);
            $qty = $pack['qty'];
            $rate = $pack['rate'];

            $orderLine = $this->resolveOrderLine($receipt, $line['purchase_order_line_id'] ?? null, $productId, $qty, $rate);

            /*
             * ⛔ দামের ভেতরের ভ্যাট মালের দামে নয় — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
             *
             * ⚠️ পণ্যের ভ্যাট "দামের ভিতরে" হলে ১১৫ দরের চালান মজুদে ১১৫ বসাত, অথচ বিল একই মালের মজুদ-মূল্য ধরে
             * ১০০ আর ভ্যাট ১৫ ([[CalculatesLineTotals::lineFigures()]]) — বিলে তখন ১৫ টাকার মিথ্যা "দর-পার্থক্য",
             * আর গুদামের মাল ভ্যাটসহ দামি। ⭐ এখন চালানের দর আর মূল্য ভ্যাট বাদে, বিলের হুবহু নিয়মে; বিল
             * চালানের দর ধরেই ২১৬০ সরায়, তাই দুইটা মেলে। ⓘ ভ্যাট বন্ধ বা দামের বাইরে হলে কিছুই বদলায় না।
             */
            $amount = bcmul($qty, $rate, 4);
            $tax = '0';

            if ((bool) $product->tax?->is_inclusive) {
                $figures = $this->lineFigures($qty, $rate, '0', null, $product->tax);
                $rate = bcdiv(bcsub($figures['amount'], $figures['tax'], 4), $qty, 4);

                /*
                 * ⛔ মূল্য দর থেকেই — স্তর আর খাতা একই সংখ্যা (fe, ১৩ অক্টোবর ২০২৬; [[TheShelfAndTheBooksDriftedByAPaisaTest]])। ⚠️ দর চার
                 * ঘরে কাটা পড়ে (৬০৮.৬৯৫৭ ÷ ৭ = ৮৬.৯৫৬৫), আর খরচের স্তর বসে পরিমাণ × দরে (৬০৮.৬৯৫৫), অথচ মজুদের খাতা বসত পুরো মূল্যে
                 * (৬০৮.৬৯৫৭) — প্রতি সারিতে খাতা স্তরের চেয়ে একটু বেশি, পরিমাণের সাথে বাড়ে। ⓘ ভ্যাট বাকিটা নেয়, তাই সারির মোট (লেখা দাম)
                 * হুবহু থাকে।
                 */
                $amount = bcmul($qty, $rate, 4);
                $tax = bcsub($figures['amount'], $amount, 4);
            }

            // ফ্রি পরিমাণ একই সারির একই এককে — "১০ বাক্স, ১ বাক্স ফ্রি"
            $free = $this->packed(
                $product,
                $this->zeroOrMore($line['free_qty'] ?? null, 'free_qty'),
                $line['unit_id'] ?? null,
            )['qty'];

            $batchNo = filled($line['batch_no'] ?? null) ? trim((string) $line['batch_no']) : null;

            if ($batchNo === null && in_array($productId, $tracked, true)) {
                $batchNo = $autoLot ??= app(PurchaseLots::class)->forPaper(
                    PurchaseReceipt::drillSourceType(), (int) $receipt->id, Carbon::parse($receipt->trx_date), $receipt->branch_id, $tracked,
                );
            }

            PurchaseReceiptLine::create([
                'purchase_receipt_id' => $receipt->id,
                'product_id' => $productId,
                'purchase_order_line_id' => $orderLine?->id,
                'received_qty' => $qty,
                'free_qty' => $free,

                /*
                 * লট, মেয়াদ ও ছাপা দাম — যিনি মাল বুঝে নিচ্ছেন তিনিই
                 * প্যাকেটের গায়ে যা লেখা তা দেখছেন। পরে আর কেউ দেখবে না।
                 *
                 * লটটা এখানে তৈরি হয় না, লেখা থাকে — জন্মায় নিশ্চিত
                 * করার মুহূর্তে, মালের সাথে। খসড়া কাগজ কখনো নিশ্চিত না
                 * হলে একটা খালি লট তালিকায় বসে থাকত।
                 */
                'batch_no' => $batchNo,
                'expiry_date' => $line['expiry_date'] ?? null,
                'mrp' => filled($line['mrp'] ?? null) ? (string) $line['mrp'] : null,

                'entered_qty' => $pack['entered_qty'],
                'entered_unit_id' => $pack['entered_unit_id'],
                'rate' => $rate,

                /*
                 * বিক্রয়মূল্যও এন্ট্রির একক থেকে নামে — ক্রয়দরের মতোই।
                 *
                 * না নামালে বাক্সে মাল বুঝে নেওয়ার দিন পণ্যের বিক্রয়মূল্য
                 * বাক্সের দামে মাস্টারে বসত, আর পরদিন কাউন্টারে প্রতিটা
                 * পিস বাক্সের দামে বিক্রি হত।
                 *
                 * খালি মানে null — "দাম বদলাব না"। শূন্য বসালে ওটা একটা
                 * দাম হয়ে যেত।
                 */
                'sales_price' => ($line['sales_price'] ?? '') === '' || ($line['sales_price'] ?? null) === null
                    ? null
                    : $this->packed($product, '1', $pack['entered_unit_id'], $this->money($line['sales_price']))['rate'],

                'amount' => $amount,
                // ⭐ দামের ভেতরের ভ্যাট আলাদা ঘরে — কাগজ বিলের মতো: দর ভ্যাট বাদে, ভ্যাট আলাদা, মোট ভ্যাটসহ (মালিক, ১০ অক্টোবর ২০২৬)
                'tax' => $tax,

                // ⭐ হাতের আনলোড দর (কার্টনপ্রতি) — খালি হলে পণ্যের নিজের দর, সেটাও না থাকলে সমান ভাগ ([[ChargesUnloading]])
                'unload_rate' => $this->unloadRateFor($line, $product),

                'line_no' => ++$lineNo,
                'narration' => $line['narration'] ?? null,
            ]);

            $total = bcadd($total, $amount, 4);
        }

        $receipt->update(['total' => $total]);
    }

    /**
     * আদেশের লাইনের সাথে মিলিয়ে দেখা — বেশি মাল নেওয়া যাবে কি না।
     */
    private function resolveOrderLine(
        PurchaseReceipt $receipt,
        mixed $orderLineId,
        int $productId,
        string $qty,
        string $rate = '0',
    ): ?PurchaseOrderLine {
        if ($receipt->purchase_order_id === null) {
            return null;
        }

        /*
         * ⛔ আদেশ ধরে চালানে সারি আদেশের সারির সাথে জোড়া — ১৮ অক্টোবরের নিরীক্ষা ⚠️ ক্রয় (বাগ-সারাংশ, ২ ডিসেম্বর ২০২৬;
         * [[AnOrderedReceiptLineFindsItsOrderLineTest]])। ⚠️ আগে জোড়ার ঘর খালি রাখলে সারিটা আদেশের বাইরে বসত: বেশি নেওয়ার সীমা আর
         * দামের মিল কিছুই খাটত না। ⓘ এখন খালি থাকলে আদেশে ঐ পণ্যের একটাই সারি হলে সেটাই; কয়েকটা হলে কোনটা, জিজ্ঞেস;
         * আদেশে পণ্যটা না থাকলে থামা — কেবল দর 0-এর মাল (সরবরাহকারীর ফ্রি) আদেশের বাইরে চলে, তাতে টাকা নেই।
         */
        if (blank($orderLineId)) {
            $candidates = PurchaseOrderLine::query()
                ->where('purchase_order_id', $receipt->purchase_order_id)
                ->where('product_id', $productId)
                ->pluck('id');

            if ($candidates->count() > 1) {
                throw ValidationException::withMessages(['lines' => __('purchase::validation.line_needs_order_line')]);
            }

            if ($candidates->isEmpty()) {
                if (bccomp($rate, '0', 4) === 0) {
                    return null;
                }

                throw ValidationException::withMessages(['lines' => __('purchase::validation.product_not_in_order')]);
            }

            $orderLineId = (int) $candidates->first();
        }

        // ⓘ তালা — আদেশ ধরে বিলের পথও একই সারিতে তালা নেয় ([[OrderLineIntake::lock()]])
        $orderLine = PurchaseOrderLine::query()
            ->where('purchase_order_id', $receipt->purchase_order_id)
            ->whereKey((int) $orderLineId)
            ->lockForUpdate()
            ->first();

        if ($orderLine === null) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.line_not_in_order')]);
        }

        if ((int) $orderLine->product_id !== $productId) {
            throw ValidationException::withMessages(['lines' => __('purchase::validation.line_product_mismatch')]);
        }

        /*
         * আদেশের চেয়ে কতটুকু বেশি নেওয়া যাবে — সেটিংস থেকে (নিয়ম ৭)।
         *
         * শূন্য মানে এক কেজিও বেশি নয়। বাস্তবে বস্তায় ভরা মালে দুই-এক
         * শতাংশ এদিক-ওদিক হয়, আর প্রতিবার আদেশ সংশোধন করতে বললে গুদামের
         * লোক শেষে আদেশ ছাড়াই মাল নামাতে শুরু করেন — অর্থাৎ নিয়ন্ত্রণটা
         * বেশি কড়া করলে নিয়ন্ত্রণটাই উঠে যায়।
         */
        $this->assertCeiling($orderLine, $receipt, $qty);

        return $orderLine;
    }

    /**
     * আদেশের সীমা — দুই পথ মিলিয়ে।
     *
     * ── ⛔ ২৭ সেপ্টেম্বর ২০২৬-এর আগে ─────────────────────────────────
     * এখানে কেবল **অন্য GRN** গোনা হত। ⚠️ অথচ আদেশ ধরে সরাসরি বিলও মাল
     * ঢোকায় (স্টক, স্তর, ১১২০) — ফলে ৫০-এর আদেশে বিল ৫০ আর GRN ৫০ দুইটাই
     * পাশ করত, আর গুদামে ১০০ দেখাত। ⭐ এখন "কত ঢুকেছে" আসে
     * [[OrderLineIntake::takenIn()]] থেকে — বিলের পথও ঐ একই প্রশ্ন করে।
     *
     * ⓘ এই চালানের নিজের সারিগুলো বাদ, আর যাচাই হওয়া পরিমাণটা আলাদা
     * যোগ হয় — খসড়া দ্বিতীয়বার সেভ করলে নিজেকে গুনত না।
     */
    private function assertCeiling(PurchaseOrderLine $orderLine, PurchaseReceipt $receipt, string $qty): void
    {
        /*
         * আদেশের চেয়ে কতটুকু বেশি নেওয়া যাবে — সেটিংস থেকে (নিয়ম ৭)।
         *
         * শূন্য মানে এক কেজিও বেশি নয়। বাস্তবে বস্তায় ভরা মালে দুই-এক
         * শতাংশ এদিক-ওদিক হয়, আর প্রতিবার আদেশ সংশোধন করতে বললে গুদামের
         * লোক শেষে আদেশ ছাড়াই মাল নামাতে শুরু করেন।
         */
        $allowance = (string) $this->settings->get('purchase.over_receipt_percent', 0);
        $ordered = (string) $orderLine->ordered_qty;
        $ceiling = bcadd($ordered, bcdiv(bcmul($ordered, $allowance, 4), '100', 4), 4);

        $onReceipts = $this->intake->onReceipts($orderLine, exceptReceiptId: $receipt->id);
        $onOrderBills = $this->intake->onOrderBills($orderLine);

        $wouldBe = bcadd(bcadd($onReceipts, $onOrderBills, 4), $qty, 4);

        if (bccomp($wouldBe, $ceiling, 4) <= 0) {
            return;
        }

        // ⓘ আগে চার ঘরে নামানো — নাহলে "100"-এর শেষের শূন্য কেটে "1" হত
        $plain = fn (string $n): string => rtrim(rtrim(bcadd($n, '0', 4), '0'), '.') ?: '0';

        // ⓘ বিলের পথে কিছু না থাকলে পুরনো বার্তাটাই — কারণটা তখনও সেটাই
        throw ValidationException::withMessages([
            'lines' => bccomp($onOrderBills, '0', 4) > 0
                ? __('purchase::order_line.over_ceiling', [
                    'ordered' => $plain($ordered),
                    'received' => $plain($onReceipts),
                    'billed' => $plain($onOrderBills),
                    'qty' => $plain($qty),
                ])
                : __('purchase::validation.over_receipt', [
                    'ordered' => $plain($ordered),
                    'total' => $plain($wouldBe),
                ]),
        ]);
    }

    /**
     * নিশ্চিত করার মুহূর্তে সীমা আবার — প্রতিটা আদেশ-সারি একবার, এই
     * চালানের ঐ সারির সব পরিমাণ যোগ করে।
     *
     * ⚠️ সারি ধরে ধরে দেখলে একই আদেশ-সারি দুই লাইনে ভাগ করে সীমা পেরোনো
     * যেত — প্রতিটা লাইন একা সীমার ভিতরে, যোগফল বাইরে।
     */
    private function assertWithinOrder(PurchaseReceipt $receipt): void
    {
        $byOrderLine = [];

        foreach ($receipt->lines as $line) {
            if ($line->purchase_order_line_id === null) {
                continue;
            }

            $id = (int) $line->purchase_order_line_id;
            $byOrderLine[$id] = bcadd($byOrderLine[$id] ?? '0', (string) $line->received_qty, 4);
        }

        if ($byOrderLine === []) {
            return;
        }

        $this->intake->lock(array_keys($byOrderLine));

        $orderLines = PurchaseOrderLine::query()->whereKey(array_keys($byOrderLine))->get()->keyBy('id');

        foreach ($byOrderLine as $id => $qty) {
            $orderLine = $orderLines->get($id);

            // ⛔ আদেশের সারি হারালে চুপচাপ পাশ নয় — সীমা দেখারই উপায় নেই
            if ($orderLine === null) {
                throw ValidationException::withMessages(['lines' => __('purchase::validation.line_not_in_order')]);
            }

            /*
             * ⛔ আদেশ এখনো খোলা — খসড়া লেখার দিন খোলা ছিল, মাঝে বাতিল হয়ে থাকতে পারে (Purchase নিরীক্ষা, ১৩ অক্টোবর ২০২৬;
             * [[AReceiptCameInAgainstACancelledOrderTest]])। ⚠️ আগে বাতিল আদেশের বিপরীতে খসড়া রসিদ পাকা হত: মাল ঢুকত, দেনা বসত,
             * নিজে-বিলও হত — অথচ আদেশটা সরবরাহকারীর কাছে "বাতিল"।
             */
            $order = PurchaseOrder::acrossBranches()->find($orderLine->purchase_order_id);

            if ($order === null || $order->status !== DocumentStatus::CONFIRMED) {
                throw ValidationException::withMessages([
                    'purchase_order_id' => __('purchase::validation.order_not_open', ['no' => $order?->document_no ?? '']),
                ]);
            }

            $this->assertCeiling($orderLine, $receipt, $qty);
        }
    }

    private function resolveOrder(mixed $orderId): ?PurchaseOrder
    {
        $needsOrder = (bool) $this->settings->get('purchase.receipt_needs_order', false);

        if (blank($orderId)) {
            if ($needsOrder) {
                throw ValidationException::withMessages([
                    'purchase_order_id' => __('purchase::validation.order_required'),
                ]);
            }

            return null;
        }

        $order = PurchaseOrder::query()->whereKey((int) $orderId)->first();

        if ($order === null) {
            throw ValidationException::withMessages([
                'purchase_order_id' => __('purchase::validation.unknown_order'),
            ]);
        }

        // বাতিল বা খসড়া আদেশের বিপরীতে মাল নেওয়া যায় না: একটার মাল আর
        // আসার কথা নয়, অন্যটা এখনো কাউকে পাঠানোই হয়নি
        if ($order->status !== DocumentStatus::CONFIRMED) {
            throw ValidationException::withMessages([
                'purchase_order_id' => __('purchase::validation.order_not_open', ['no' => $order->document_no]),
            ]);
        }

        return $order;
    }

    private function resolveWarehouse(mixed $warehouseId): Warehouse
    {
        $warehouse = blank($warehouseId)
            ? Warehouse::query()->where('is_default', true)->active()->first()
            : Warehouse::query()->whereKey((int) $warehouseId)->first();

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                'warehouse_id' => __('purchase::validation.unknown_warehouse'),
            ]);
        }

        return $warehouse;
    }

    /**
     * বিল হয়ে যাওয়া চালান বাতিল করা যায় না।
     *
     * করলে ২১৬০ খাতে একটা ঋণাত্মক অবশিষ্ট পড়ে থাকত: বিলটা ওখান থেকে টাকা
     * সরিয়েছে, অথচ যে সারিটা টাকাটা বসিয়েছিল সেটা আর নেই। আগে বিলটা
     * বাতিল করতে হবে — ক্রমটা উল্টো দিকে।
     */
    private function assertNotBilled(PurchaseReceipt $receipt): void
    {
        $billed = PurchaseReceiptLine::query()
            ->where('purchase_receipt_id', $receipt->id)
            ->whereHas('billLines.bill', fn ($q) => $q->where('status', '<>', DocumentStatus::CANCELLED))
            ->exists();

        if ($billed) {
            throw ValidationException::withMessages([
                'status' => __('purchase::validation.receipt_already_billed', ['no' => $receipt->document_no]),
            ]);
        }
    }

    private function assertEditable(PurchaseReceipt $receipt): void
    {
        if ($receipt->status !== DocumentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'status' => __('purchase::validation.only_draft_edits', ['no' => $receipt->document_no]),
            ]);
        }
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
}
