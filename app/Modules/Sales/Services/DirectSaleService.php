<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Approval\DocumentApproval;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Services\SettingsService;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\MoneyAccountRule;
use App\Modules\Accounts\Services\ChequeService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherApproval;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\BatchAllocator;
use App\Modules\Inventory\Services\FreeAllowance;
use App\Modules\Inventory\Services\ProductVariants;
use App\Modules\Inventory\Services\ReadsPackedQuantities;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Services\MethodFitsAccount;
use App\Modules\Sales\Support\DueWithinTerms;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\DeliveryChallanGiftLine;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Contracts\CounterSaleSource;
use App\Modules\Sales\Support\CreditPaper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use App\Core\Support\DocumentStatus;
use App\Models\Approval;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * সরাসরি বিক্রয় — অর্ডার ছাড়াই মাল বেরোয়, আর তখনই বিল হয়।
 *
 * ── এটা কী, আর কী নয় ─────────────────────────────────────────────────
 * এটা নতুন কোনো ডকুমেন্ট নয়, একটা দ্রুত পথ। একটা চাপে যা তৈরি হয়:
 *
 *     ডেলিভারি চালান  — মাল বেরোল (ফ্রি ও উপহার সহ)
 *     বিক্রয় বিল       — টাকা পাওনা হলো
 *     রসিদ ভাউচার      — কাউন্টারে টাকা নিলে, প্রতিটা ডিপোজিটে একটা
 *
 * তিনটাই বিদ্যমান সেবা দিয়ে — DeliveryChallanService, SalesInvoiceService,
 * VoucherService। ⓘ ১৯ সেপ্টেম্বর ২০২৬-এর আগে টাকাটা আদায়ের কাগজ
 * (CollectionService) হত; মালিকের নিয়মে এখন রসিদ ভাউচার — [[complete()]]।
 * নিজে পোস্ট করলে একদিন এখানে বিক্রীত পণ্যের ব্যয় বসত
 * না বা স্টক নামত না, আর অমিলটা ধরা পড়ত মাস শেষে।
 *
 * ── ফ্রি ও উপহার ফ্রি ভাণ্ডার থেকে ───────────────────────────────────
 * বিক্রির পরিমাণ যায় বিক্রির মজুদ থেকে; ফ্রি পরিমাণ ও উপহার যায় ফ্রি
 * ভাণ্ডার থেকে। একই ঘর থেকে কাটলে ফ্রি মালের ক্রয়মূল্য বিক্রির খরচে মিশে
 * যেত, আর "কত ফ্রি দিলাম" প্রশ্নের উত্তর থাকত না।
 */
final class DirectSaleService
{
    use ReadsPackedQuantities;

    /**
     * ⭐ এই বিক্রির চালান কোন বিক্রয় আদেশে বাঁধা — উৎসের [[CounterSaleSource::orderLink()]] আর তার পর্দার সারি
     * (নকশা "DO বিক্রয় আদেশে মেশানো", ধাপ ৬)। ⓘ [[sourceFor()]] প্রতিটা বিক্রির শুরুতে মোছে, [[guardSource()]] বসায়,
     * [[challanFor()]] পড়ে — সেবাটা এক অনুরোধের বেশি বাঁচলেও আগের বিক্রির বাঁধন পরেরটায় যায় না।
     *
     * @var array{order: int, lines: list<array<string, mixed>>}|null
     */
    private ?array $orderTie = null;

    /**
     * কাউন্টারের জমায় যে ব্যাংক/মোবাইলের ঘরগুলো ভাউচারে যায় — এক জায়গায় লেখা।
     *
     * ⓘ রসিদ ভাউচারের money-movement পর্দার হুবহু ঘর। ⚠️ নাম আলাদা লিখলে
     * ঘরটা নীরবে হারাত ([[DirectSaleController::store()]]-এর নিয়মের মন্তব্য)।
     */
    public const BANK_DETAIL_FIELDS = [
        'transfer_mode_id', 'from_bank', 'from_branch', 'from_account_name', 'from_account_no',
        'deposit_slip_no', 'charge_amount', 'charge_borne_by', 'lands_on',
        'wallet', 'wallet_medium', 'counterparty_phone',
    ];

    /** ⓘ বিক্রেতার "আবার করুন" টিক — একই বিল জেনেশুনে আবার ([[refuseARepeatBill()]]) */
    public const REPEAT_FIELD = 'confirm_duplicate';

    /** ⓘ অডিটের কাজের নাম — জেনেশুনে করা একই বিল, আগেরটার নম্বরসহ */
    public const REPEAT_AUDIT = 'counter_repeat_bill';

    public function __construct(
        private readonly DeliveryChallanService $challans,
        private readonly SalesInvoiceService $invoices,
        private readonly StockService $stock,
        private readonly SettingsService $settings,
        private readonly BatchAllocator $batches,
        private readonly ChequeService $cheques,
        private readonly ApprovalEngine $approvalEngine,
        private readonly VoucherService $vouchers,
        private readonly VoucherApproval $voucherApproval,
        private readonly CashTillService $tills,
        private readonly CreditExposure $credit,
    ) {}

    /**
     * একটা সরাসরি বিক্রি সম্পূর্ণ করা।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $gifts
     * @return array{challan: DeliveryChallan, invoice: SalesInvoice, extra: string, held: list<mixed>, awaiting?: list<Voucher>}
     */
    public function complete(array $data, array $lines, array $gifts = []): array
    {
        // ⛔ রঙ-আছে মূল মডেলের লাইন নয় — রংটা বাছতে হয় ([[ProductVariants::refuseModels()]])
        app(ProductVariants::class)->refuseModels($lines);
        app(ProductVariants::class)->refuseModels($gifts, 'gifts');

        // ⓘ ভিতরের প্রতিটা দেয়াল-সিদ্ধান্ত সাক্ষ্যে "কাউন্টার" ([[CreditExposure::atCounter()]], বাকি নিয়ন্ত্রণ ধাপ ১.৫)
        return CreditExposure::atCounter(fn () => $this->completeAtCounter($data, $lines, $gifts));
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $gifts
     * @return array{challan: DeliveryChallan, invoice: SalesInvoice, extra: string, held: list<mixed>, awaiting?: list<Voucher>}
     */
    private function completeAtCounter(array $data, array $lines, array $gifts): array
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.no_lines')]);
        }

        $customer = $this->resolveCustomer($data['customer_id'] ?? null);
        $warehouse = $this->resolveWarehouse($data['warehouse_id'] ?? null);

        // ⭐ উৎস থেকে এলে (DO …) — DO-র বাইরে যাওয়ার "না" সবার আগে ([[precheckSource()]])
        $this->precheckSource($data, $lines, $customer, $warehouse);
        $this->assertFreeStaysWithinTheRatio($lines, $warehouse);
        $this->assertEveryTrackedLineNamesItsLot($lines);
        $this->assertNoChequeAtTheCounter($data);

        /*
         * ⭐ কাউন্টারের ডিপোজিটে সই লাগলে — সবকিছু খসড়া, ১৯ সেপ্টেম্বর ২০২৬।
         *
         * ── মালিকের নকশা ────────────────────────────────────────────────
         * *"Add Deposit → রসিদ ভাউচার। Invoice confirm করলে approval-এ যাবে,
         * invoice খসড়া থাকবে, কোনো print option আসবে না যতক্ষণ approve
         * হচ্ছে। Deposit approve হলে bill print হবে।"* আর প্রশ্নের উত্তরে:
         * সই না হওয়া পর্যন্ত **সবকিছু** অপেক্ষা করবে — মালও বের হবে না।
         *
         * ⓘ প্রশ্নটা কাগজ বানানোর **আগে**: [[ApprovalEngine::requires()]]।
         * ⚠️ ছক বসানো না থাকলে (বা অঙ্ক সীমার নিচে) নিচের পুরনো পথ অবিকল
         * আগের মতো — মালিকের কথায়, *"আজকের মতো: সাথে সাথে নিশ্চিত + ছাপা"*।
         */
        /*
         * ⭐ "খসড়া রাখুন" — মালিকের নির্দেশ, ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ── ⓘ কেন কোনো নতুন পথ লাগল না ─────────────────────────────
         * খসড়ার গোটা যন্ত্রটা আগে থেকেই বসানো ([[hold()]]): খসড়া চালান,
         * খসড়া বিল, আর শেষ করার দরজা ([[finishHeld()]])। ⚠️ আজ পর্যন্ত
         * ওটা চালু হত কেবল **অনুমোদনের নিয়মে** — মানুষের হাতে কোনো
         * সুইচ ছিল না।
         *
         * ⛔ দ্বিতীয় একটা খসড়ার পথ লিখলে দুইটা আলাদা আকারের অসমাপ্ত
         * বিল তৈরি হত, আর "শেষ করুন" বোতামটা কোনটায় কাজ করবে তা নিয়ে
         * প্রশ্ন উঠত। ⓘ তাই বোতামটা ঐ একই পথেই যায়।
         *
         * ⚠️ শর্তটা **আগে** দেখা হয়: হাতে খসড়া চাওয়া হলে ডিপোজিটে সই
         * লাগবে কি না সেই প্রশ্নটাই অবান্তর — দুই ক্ষেত্রেই কাগজ খসড়া
         * থাকে, আর সইয়ের অনুরোধ [[hold()]] নিজেই পাঠায়।
         */
        /*
         * ⭐ "খসড়া রাখুন" এখন আলাদা — মালিকের নকশা, ২৬ সেপ্টেম্বর ২০২৬ (রাতে):
         * *"etokkhon bill kore rakhlo ta save thakbe … sudu challan inv print
         * hobe na approval e zabe na. conf. korte hole abaer ei skinei aste
         * hobe"*।
         *
         * ⓘ খসড়া কোনো সই চায় না — জমার ভাউচারও তৈরি হয় না; জমাগুলো পর্দার
         * ছবিতে থাকে ([[hold()]] `asDraft`)। ⚠️ আগে হাতের খসড়াও ডিপোজিট
         * সইয়ে পাঠাত, আর মালিক ঠিক ওটাই চাননি।
         */
        if ($this->wantsDraft($data)) {
            return $this->hold($data, $lines, $gifts, $customer, $warehouse, asDraft: true);
        }

        if ($this->counterDepositNeedsApproval($data)) {
            return $this->holdForDiscount($this->hold($data, $lines, $gifts, $customer, $warehouse, asDraft: false));
        }

        /*
         * ⛔ চালানের সই লাগলে বিক্রিটা হারাত — abos-10-এর ধরা, ২৮ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ চালান নিশ্চিত করার সময় সই লাগলে [[DocumentApproval::assertClear()]] অনুরোধ
         * বসিয়ে HeldForApproval ছোড়ে — কিন্তু এখানে সেটা **লেনদেনের ভিতরে**, তাই
         * ফেরত-গড়ানোয় অনুরোধ, চালান, বিল সব মুছে যেত, অথচ পর্দা বলত "অনুমোদনে
         * পাঠানো হয়েছে"। ⭐ এখন: গড়ানোর পরে বিক্রিটা সইয়ের অপেক্ষার খসড়া হয়ে বসে
         * ([[hold()]]), আর চালানের সইয়ের অনুরোধ যায় **লেনদেনের বাইরে** — টিকে থাকে।
         * শেষ সইয়ে বিক্রিটা শেষ হয় [[finishHeld()]] দিয়ে।
         */
        /*
         * ⭐ মার্জিনের সই — NEXUS §৩২। খরচের নিচে, আর কোম্পানি "অনুমোদন" বেছেছে: বিক্রি খসড়া,
         * মাল নড়ে না, অনুরোধ লেনদেনের **বাইরে** লেখা হয় ([[holdForMargin()]])।
         * ⛔ ভিতরে লিখে ছুঁড়লে লেনদেনটা অনুরোধটাও মুছত — "সইয়ের অপেক্ষায়", অথচ তালিকায় কিছু নেই।
         * ⓘ শেষ সইয়ে বাকিটা [[HeldCounterSaleFinisher]] — অন্য সইয়ের মতোই।
         */
        if (app(MarginGuard::class)->counterSaleNeedsApproval($data, $lines)) {
            return $this->holdForDiscount($this->holdForMargin($this->hold($data, $lines, $gifts, $customer, $warehouse, asDraft: false)));
        }

        try {
            return $this->sellNow($data, $lines, $gifts, $customer, $warehouse);
        } catch (HeldForApproval) {
            $result = $this->hold($data, $lines, $gifts, $customer, $warehouse, asDraft: false);

            try {
                app(DocumentApproval::class)->assertClear(
                    document: $result['challan'],
                    module: 'sales',
                    action: 'challan',
                    field: 'status',
                    amount: (string) $result['challan']->total,
                    reason: $result['challan']->narration,
                );
            } catch (HeldForApproval $held) {
                $result['challan_held'] = (string) collect($held->errors())->flatten()->first();
            }

            // ⓘ চালানের ভিতরের মার্জিন-দেয়াল থামিয়েছিল কি না — আগে-থেকে-দেখা ফসকালেও অনুরোধ হারায় না
            return $this->holdForDiscount($this->holdForMargin($result));
        }
    }

    /**
     * ⭐ খসড়া রাখা বিক্রির ছাড়ের সই — লেনদেনের বাইরে, যাতে অনুরোধটা টিকে থাকে (মালিকের নিয়ম, ১ অক্টোবর ২০২৬:
     * *"bill e kono char maliker onumoti chara dite parbe na"*)।
     *
     * ── ⛔ আগে ─────────────────────────────────────────────────────────────
     * কাউন্টারের বিল লেনদেনের **ভিতরে** নিশ্চিত হত; ছাড়ের দেয়াল সেখানে অনুরোধ লিখে থামত, আর ফেরত-গড়ানোয়
     * অনুরোধ, চালান, বিল সব মুছত — পর্দা বলত "অনুরোধ পাঠানো হয়েছে", অথচ মালিকের তালিকায় কিছুই নেই। আগে এটা
     * কেবল ১,০০০ টাকার উপরের ছাড়ে ঘটত; এখন প্রতিটা ছাড়ে ঘটত।
     *
     * ── ⭐ এখন ─────────────────────────────────────────────────────────────
     * বিক্রি খসড়া ([[hold()]]), আর অনুরোধ এখানে, বাইরে। মার্জিন বা জমার সই লাগলেও ছাড়েরটা **একসাথে** চাওয়া
     * হয় — নাহলে প্রথম সইয়ের পরে শেষ করতে গিয়ে নতুন অনুরোধ জন্মাত, আর সেটাও গড়িয়ে মুছত। শেষ সইয়ে
     * বাকিটা [[HeldCounterSaleFinisher]]।
     *
     * ⓘ ছক নেই বা বন্ধ হলে ([[SalesInvoiceService::assertDiscountApproved()]] fail-closed) বিক্রি খসড়াই থাকে,
     * কারণটা বার্তায় — সই দেওয়ার কেউ না থাকলে মাল বের হয় না।
     *
     * @param  array<string, mixed>  $result  [[hold()]]-এর ফল
     * @return array<string, mixed>
     */
    private function holdForDiscount(array $result): array
    {
        try {
            app(SalesInvoiceService::class)->assertDiscountApproved($result['invoice']->fresh());
        } catch (ValidationException $e) {
            if (! array_key_exists('discount', $e->errors())) {
                throw $e;
            }

            $result['discount_held'] = true;
            $result['discount_notice'] = $e instanceof HeldForApproval
                ? __('sales::message.direct_sale_discount_held', ['invoice' => $result['invoice']->document_no])
                : (string) collect($e->errors())->flatten()->first();
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $gifts
     * @return array<string, mixed>
     */
    /**
     * ⭐ খসড়া রাখা বিক্রির মার্জিন-সই — লেনদেনের বাইরে, যাতে অনুরোধটা টিকে থাকে (NEXUS §৩২)।
     *
     * ⓘ দেয়ালটা [[MarginGuard::assertMargin()]] — "অনুমোদন" হলে অনুরোধ লিখে থামে; অন্য
     * অবস্থায় (সতর্ক, বা সীমার উপরে) কিছুই থামায় না, কেবল সতর্কবার্তা সেশনে।
     *
     * @param  array<string, mixed>  $result  [[hold()]]-এর ফল
     * @return array<string, mixed>
     */
    private function holdForMargin(array $result): array
    {
        try {
            app(MarginGuard::class)->assertMargin($result['challan']->fresh(['lines']));
        } catch (HeldForApproval) {
            $result['margin_held'] = true;
            $result['margin_notice'] = __('sales::margin.sale_held', ['invoice' => $result['invoice']->document_no]);
        }

        return $result;
    }

    private function sellNow(array $data, array $lines, array $gifts, Customer $customer, Warehouse $warehouse): array
    {
        return DB::transaction(function () use ($data, $lines, $gifts, $customer, $warehouse) {
            /*
             * ⛔ গ্রাহকের সারিতে তালা — লেনদেনের **প্রথম** কাজ, ২৭ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ InnoDB লেনদেনের প্রথম সাধারণ পড়ায় ছবি তোলে; তালার আগে কিছু পড়া
             * হলে ভিতরের [[CreditExposure::assertRoomLocked()]] পুরনো বকেয়া দেখত,
             * আর দুই কাউন্টার একসাথে সীমা পার করত।
             */
            $this->credit->lockCustomer($customer);

            $trxDate = $data['trx_date'] ?? now()->toDateString();

            // ⓘ রাখা খসড়া থেকে এলে সেই কাগজ দুইটাই — নম্বর বদলায় না
            $parked = $this->parkedFor($data, $customer);
            $this->assertNoOtherOpenDraft($customer, $parked);

            // ⭐ উৎস থেকে এলে (DO …) — তালা দিয়ে আবার "খোলার মতো?", আর অনুমোদিতের বেশি নয় ([[guardSource()]])
            $source = $this->sourceFor($data, $parked);
            $counted = $source === null ? null : $this->guardSource($source, $lines, $customer, $warehouse, $parked);

            $challan = $this->challanFor($parked, $data, $lines, $customer, $warehouse, $trxDate);

            /*
             * ফ্রি পরিমাণ ও কাগজের নিচের ঘরগুলো চালানে বসানো।
             *
             * DeliveryChallanService নিজে এগুলো জানে না — ইচ্ছাকৃত। ওই
             * সেবাটা সাধারণ চালানের, আর সাধারণ চালানে ফ্রি বা খরচের ঘর
             * নেই। এখানে বসালে ওই সেবাটাকে সরাসরি বিক্রয়ের কথা জানতে
             * হয় না।
             */
            $this->stampExtras($challan, $data, $lines);
            $this->writeGifts($challan, $gifts, $warehouse);

            /*
             * ⛔ বাকির সীমা চালানেই — আর গোনা টাকাসহ, ২৬ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ চালান এখানে বিলের **আগে** নিশ্চিত হয়। ⚠️ টাকাটা না পাঠালে
             * দেয়াল পুরো চালানকে বাকি ধরত, আর নগদে পুরো দাম দেওয়া গ্রাহকও
             * আটকে যেতেন — ঠিক ৭ সেপ্টেম্বরের ভুলটা, এবার চালানের দরজায়।
             */
            $deposit = $this->depositTotal($data);

            $invoiceHeader = [
                'customer_id' => $customer->id,
                'warehouse_id' => $warehouse->id,
                // ⛔ বিল চালানের শাখায় — মাল, পাওনা আর নগদ এক শাখায় (RCV-0143, ec, ১৯ অক্টোবর ২০২৬)
                'branch_id' => $challan->branch_id,
                'trx_date' => $data['trx_date'] ?? now()->toDateString(),
                'due_on' => $this->dueOn($data, $customer),
                // হাতে লেখা নম্বর — খালি হলে সিরিজ নিজেই দেবে
                'document_no' => trim((string) ($data['invoice_no'] ?? '')) ?: null,
                'narration' => $data['narration'] ?? null,
                ...$this->billFigures($data),
            ];

            /*
             * ⛔ রাখা খসড়ার বিলটা চালান নিশ্চিত হওয়ার **আগে** নতুন সারিতে বাঁধা।
             *
             * ⚠️ চালানের সারি হালনাগাদে পুরনো সারি মুছে যায়, আর খসড়া বিলের
             * সারিগুলো তখন কোনো চালানে বাঁধা থাকে না। ⓘ চালানের দেয়াল
             * ([[CreditExposure::draftInvoices()]]) "এই চালানের খসড়া বিল" চেনে
             * সারির বাঁধন দিয়ে — বাঁধন না থাকলে ঐ খসড়া বিলটা **আলাদা ধার**
             * হিসেবে গোনা হত, আর একই টাকা দুইবার: সীমার ভিতরের বিলও ফিরে আসত।
             */
            if ($parked !== null) {
                $parked = $this->invoices->updateForHeldCounterSale(
                    $parked,
                    $invoiceHeader,
                    $this->invoiceLines($challan->fresh(['lines']), $data),
                    (int) $challan->id,
                );
            }

            /*
             * ⛔ নতুন বিক্রয়েও বিলটা আগে, খসড়ায়, চালানে বাঁধা — ২ অক্টোবর ২০২৬ (abos-bb-এর ধরা)।
             *
             * ⓘ চালানের দেয়াল মাপে বাঁধা খসড়া বিলের মোট ([[CreditExposure::billedAs()]]) — ছাড়, ভ্যাট আর
             * রাউন্ডিংসহ, বিলের নিজের হিসাবে। ⚠️ আগে বিল বসত চালানের **পরে**, তাই দেয়াল দেখত ছাড়ের আগের দাম,
             * আর ছাড় নিয়ে পুরো নগদ দেওয়া সীমা-০-এর ক্রেতা আটকাতেন। ⓘ একই লেনদেন — দেয়াল না বললে সব ফেরে।
             */
            $draft = $parked ?? $this->invoices->createForHeldCounterSale(
                $invoiceHeader,
                $this->invoiceLines($challan->fresh(['lines']), $data),
                (int) $challan->id,
            );

            // ⛔ একই বিল দুইবার নয় — গ্রাহকের তালার ভিতরে, তাই দুই কাউন্টার একসাথে পেরোয় না ([[refuseARepeatBill()]])
            $this->refuseARepeatBill($data, $challan, $draft, $customer);

            /*
             * ⭐ গেট পাসে মাল বেরোনো (সুইচ `sales.invoice_at_goods_issue`, মালিক, ৪ অক্টোবর ২০২৬) — "এখনই নিয়ে যাবেন" ছাড়া
             * সব বিক্রিতে চালান মাল কেবল আটকায়, বিল খসড়ায় বাঁধা থাকে; বেরোনো আর বিল গেট পাসে ([[GoodsIssue]])।
             */
            $atGate = $this->issuesAtGate($data);

            // ⓘ দুই দিকেই লেখা — চালান এখন সুইচ থেকে নিজে চালু হয়ে আসে, তাই "এখনই নিয়ে যাবেন" হলে বন্ধ করতে হয়
            $challan->update(['issue_at_gate' => $atGate]);

            // ⛔ D1: উৎসের DO-র টাকা দেয়ালে আর গোনা নয় — এই চালানই এখন সেই টাকা ([[CreditExposure::forSourceDeliveryOrder()]])
            $challan = CreditExposure::forSourceDeliveryOrder(
                $source instanceof \App\Modules\Sales\Models\DeliveryOrder ? (int) $source->getKey() : null,
                fn () => $this->challans->confirm($challan->fresh(['lines']), $deposit, DeliveryOrderStock::reservationsOf($source)), // ⓘ গ১১: DO-র নিজের আটকানো এই বিক্রিরই
            );

            // ফ্রি ও উপহার — চালান নিশ্চিত হওয়ার পর, ফ্রি ভাণ্ডার থেকে (গেট পাসের চালানে গেট পাসে — [[issueFreeAtGate()]])
            if (! $atGate) {
                $this->moveFreeStock($challan->fresh(['lines.product', 'giftLines.product']), $warehouse);
            }

            /*
             * ⓘ রাখা খসড়া পাকা হলে বিলটা **সেই একই কাগজ** — নতুন সারি বসে,
             * পর্দার ছবিটা মুছে যায়। ⚠️ ছবি না মুছলে পাকা বিলটা "পেন্ডিং"
             * তালিকায় থেকে যেত, আর আবার খোলা যেত।
             */
            if ($parked !== null) {
                // ⓘ সারি উপরে বসে গেছে; নিশ্চিত চালান থেকে আবার লেখা — দাম-পরিমাণ হুবহু, কেবল নিশ্চিত অবস্থায়
                $invoice = $this->invoices->update($parked, $invoiceHeader, $this->invoiceLines($challan, $data));
                $invoice->update(['counter_draft' => null]);
            } else {
                // ⓘ উপরে বাঁধা খসড়াটাই — নিশ্চিত চালান থেকে আবার লেখা, নম্বর একই
                $invoice = $this->invoices->update($draft, $invoiceHeader, $this->invoiceLines($challan, $data));
            }

            /*
             * ⚠️ গোনা টাকাটা **নিশ্চিত করার আগে** জানা দরকার, পরে নয়।
             *
             * ⓘ ৭ সেপ্টেম্বরের সারাই: আগে ধারের সীমার যাচাই বিলের **পুরো**
             * অঙ্ক দেখত — যেন পুরোটাই বাকি — অথচ ক্রেতা তখন কাউন্টারে টাকা
             * গুনে দাঁড়িয়ে।
             */
            // ⓘ গেট পাসের চালানে বিল এখন খসড়াই — পাকা হয় মাল বেরোলে, একই নম্বরে ([[GoodsIssue::issue()]])
            if (! $atGate) {
                // ⛔ D1: বিল পাকা করার দেয়ালেও উৎসের DO নিজেকে গোনে না — DO "বিল হয়েছে" দাগ পায় এর পরে ([[settleSource()]])
                $invoice = CreditExposure::forSourceDeliveryOrder(
                    $source instanceof \App\Modules\Sales\Models\DeliveryOrder ? (int) $source->getKey() : null,
                    fn () => $this->invoices->confirm($invoice, $deposit),
                );
            }

            /* ⭐ ধাপ চ — ইনভয়েস আর চালান একসাথে, আর একই লেনদেনে উৎস "বিল হয়েছে" ([[settleSource()]]) */
            if ($source !== null && $counted !== null) {
                $this->stampSource($invoice, $source);
                $this->settleSource($source, $counted, $challan, $invoice);
            }

            /* ⭐ পর্দার ছবি থাকে — মাল পৌঁছানো পর্যন্ত বিক্রিটা Pending-এর "ডেলিভারির অপেক্ষায়"
               ভাগে কাউন্টারেই কেবল দেখার জন্য খোলে (মালিকের অনুমোদিত নকশা, ২৮ সেপ্টেম্বর ২০২৬) */
            $invoice->update(['counter_screen' => $this->screenOf($data)]);

            /*
             * ⭐ প্রতিটা ডিপোজিট একটা রসিদ ভাউচার, পুরো টাকায় — ১৯ সেপ্টেম্বর ২০২৬।
             *
             * ── মালিকের সিদ্ধান্ত ─────────────────────────────────────────────
             * *"কাউন্টারের সব ডিপোজিট সবসময় রসিদ ভাউচার… অগ্রিম আলাদাভাবে
             * থাকবে না, এতে সমন্বয়ের ঝামেলা থাকে। যা টাকা জমা বা উত্তোলন হয়
             * তা ব্যাংক লেজারের মতো Dr Cr হবে — জমা উত্তোলন, দেনা পাওনা।"*
             * আর: *"অগ্রিম শুধু অফিস ইউজ অনলি।"*
             *
             * ⓘ তাই বিলের চেয়ে বেশি দিলে বাড়তিটা কোথাও "অগ্রিম" হয়ে আলাদা
             * বসে না — গ্রাহকের খাতায় ক্রেডিট হয়ে থাকে, পরের বিলে নিজেই কাটে।
             * বিলের বকেয়া শূন্যের নিচে নামে না ([[SalesInvoice::dueAmount()]])।
             *
             * ⛔ আগে কী ভাঙা ছিল: বাড়তিটা বার্তায় "ফেরত" বলে দেখাত, অথচ
             * খাতায় পুরোটাই বসত — ক্যাশিয়ার ফেরত দিলে টাকা দুইবার গোনা হত।
             *
             * ⓘ এক রকমের কাগজ, তাই ভাউচার তালিকার "Sales Added Deposit"
             * ট্যাবে সব কাউন্টার-ডিপোজিট — সই লাগুক বা না লাগুক।
             */
            foreach ($this->depositRows($data) as $row) {
                $this->postCounterVoucher(
                    $this->counterVoucher($row, $customer, $invoice, $challan, $trxDate),
                );
            }


            // ⭐ "এখনই নিয়ে যাবেন" — এক চাপে গেট পাস আর "পৌঁছেছে" (মালিক, ৪ অক্টোবর ২০২৬; [[handOverIfTakenNow()]])
            $this->handOverIfTakenNow($challan, $data, $customer);

            $total = (string) $invoice->total;

            return [
                'challan' => $challan->fresh(['lines', 'giftLines']),
                'invoice' => $invoice->fresh(['lines']),

                // ⓘ বিলের চেয়ে যা বেশি জমা পড়ল — গ্রাহকের খাতায় রইল, ফেরত নয়
                'extra' => bccomp($deposit, $total, 4) > 0 ? bcsub($deposit, $total, 4) : '0.0000',

                // ⓘ পুরনো চাবি — আদায়ের কাগজ আর নেই, তাই আটকানোও নেই; সই [[hold()]]-এ
                'held' => [],
            ];
        });
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    /**
     * কাউন্টারের কোনো ডিপোজিটে সই লাগবে কি?
     *
     * ⓘ প্রতিটা সারি আলাদা করে — ছকের সীমা একেকটা ভাউচারের অঙ্কে খাটে,
     * মোট অঙ্কে নয়। ⚠️ মোট ধরলে দুইটা ছোট ডিপোজিট মিলে সীমা পেরোত,
     * অথচ কোনো ভাউচারই সই চাইত না, আর বিক্রয় অকারণে আটকে থাকত।
     */
    /**
     * বিক্রেতা নিজে খসড়া চেয়েছেন কি না।
     *
     * ⓘ ঘরটা একটা লুকানো ইনপুট, আর "খসড়া রাখুন" বোতামটা চাপার
     * মুহূর্তে ওটা ভরে যায় — দুইটা বোতাম, একটাই ফর্ম।
     *
     * ⚠️ `'1'` ছাড়া আর কোনো মানকে হ্যাঁ ধরা হয় না। ⛔ `! empty()`
     * লিখলে `'0'`-ও খসড়া বোঝাত, আর তখন "নিশ্চিত করুন" চাপলেও বিলটা
     * খসড়া থেকে যেত — আর সেটা দেখতে হুবহু সফল সংরক্ষণের মতো।
     */
    private function wantsDraft(array $data): bool
    {
        return ($data['save_as_draft'] ?? '') === '1';
    }

    private function counterDepositNeedsApproval(array $data): bool
    {
        foreach ($this->depositRows($data) as $row) {
            /*
             * ⛔ নিজের বাক্সে নগদ সই চায় না — মালিকের নিয়ম, ২১ সেপ্টেম্বর ২০২৬:
             * *"cash e sudu tar nijer cash accounts e taka nite parbe tai app er
             * dorkar nai"* ([[VoucherApproval::stopping()]] `landsInCash`)।
             *
             * ⚠️ এই প্রশ্নটা ছক দেখত, টাকা কোথায় নামছে দেখত না — অথচ ভাউচারের
             * পাহারা নগদকে ছেড়ে দেয়। ⛔ ফল ছিল একটা মরা খসড়া: বিক্রয় আটকে
             * থাকত, অথচ সইয়ের কোনো অনুরোধই যেত না, আর "শেষ করুন" সই ছাড়াই
             * পার হত। ⓘ তাই দুই প্রশ্ন একই খাত দেখে ([[moneyAccountOf()]])।
             */
            if ($this->landsInCash($row)) {
                continue;
            }

            if ($this->approvalEngine->requires(
                VoucherApproval::MODULE,
                VoucherApproval::COUNTER_DEPOSIT,
                (string) $row['amount'],
                class_basename(Voucher::class),
            )) {
                return true;
            }
        }

        return false;
    }

    /**
     * এই জমার টাকা কি নগদ খাতে নামবে — [[VoucherApproval::stopping()]]-এর
     * `landsInCash`-এর আগাম উত্তর, একই খাত ধরে ([[moneyAccountOf()]])।
     *
     * @param  array<string, mixed>  $row
     */
    private function landsInCash(array $row): bool
    {
        if (($row['kind'] ?? null) === 'cheque') {
            return false;
        }

        return (bool) Account::query()->find($this->moneyAccountOf($row))?->isCash();
    }

    /**
     * জমার টাকা কোন খাতে নামে — এক জায়গায়।
     *
     * ⓘ চেক হলে ১১০৪ হাতে-চেক খাত, নাহলে সারির খাত, আর খাত না বললে প্রধান
     * টিলের নগদ। ⚠️ ভাউচার বানানো ([[counterVoucher()]]) আর সইয়ের আগাম প্রশ্ন
     * ([[counterDepositNeedsApproval()]]) দুইটাই এটা পড়ে — ⛔ দুই জায়গায় আলাদা
     * লিখলে একদিন প্রশ্নটা এক খাত দেখত আর ভাউচার আরেক খাতে নামত।
     *
     * @param  array<string, mixed>  $row
     */
    private function moneyAccountOf(array $row): int
    {
        return ($row['kind'] ?? null) === 'cheque'
            ? (int) $this->chequesInHandAccount()->id
            : (int) (($row['account_id'] ?? null) ?: $this->tills->ensurePrimaryTill()->account_id);
    }

    /**
     * সই লাগবে, বা বিক্রেতা নিজে খসড়া রাখছেন — চালান আর বিল দুইটাই খসড়া।
     *
     * ── ⚠️ কী হয় আর কী হয় না ─────────────────────────────────────────
     * ✓ চালান ও তার সারি, উপহার, বিল — সব লেখা থাকে, খসড়া অবস্থায়।
     * ✗ মাল বের হয় না, ফ্রি মাল নড়ে না, খাতায় কিছু বসে না, ছাপা হয় না।
     *
     * ── ⭐ দুইটা মুখ ────────────────────────────────────────────────────
     * ⓵ `asDraft` — "খসড়া রাখুন" (মালিকের নকশা, ২৬ সেপ্টেম্বর ২০২৬)।
     *   ⛔ কোনো সই চাওয়া হয় না, কোনো ভাউচার তৈরি হয় না। পর্দাটা হুবহু
     *   বিলে থাকে (`counter_draft`), আর পাকা হয় **একই পর্দায়** ফিরে এসে
     *   ([[complete()]] `resume_invoice_id`)।
     * ⓶ সই লাগবে — প্রতিটা ডিপোজিট একটা **রসিদ ভাউচার** (খসড়া), বিলের
     *   সাথে বাঁধা, আর অনুমোদনের অনুরোধ। বাকিটা [[finishHeld()]] করে।
     *
     * ⓘ রাখা খসড়া থেকে এলে ([[parkedFor()]]) একই চালান ও বিল হালনাগাদ হয়
     * — নম্বর বদলায় না।
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $gifts
     * @return array{challan: DeliveryChallan, invoice: SalesInvoice, extra: string, held: list<mixed>, awaiting: list<Voucher>, parked: bool}
     */
    private function hold(array $data, array $lines, array $gifts, Customer $customer, Warehouse $warehouse, bool $asDraft): array
    {
        return DB::transaction(function () use ($data, $lines, $gifts, $customer, $warehouse, $asDraft) {
            /*
             * ⛔ গ্রাহকের সারিতে তালা — লেনদেনের প্রথম কাজ, [[sellNow()]]-এর মতোই (Sales লাইন-ধরা নিরীক্ষা, ১৩ অক্টোবর ২০২৬)।
             * ⚠️ আগে খসড়া/সইয়ের পথে তালা ছিল না: দুই ক্লিক দুইজনেই "খোলা খসড়া নেই" দেখে দুইটা খসড়া বানাত, আর নিচের সীমার
             * দেয়াল দুইজনেই পুরনো বকেয়া দেখে পার হত।
             */
            $this->credit->lockCustomer($customer);

            $trxDate = $data['trx_date'] ?? now()->toDateString();

            $parked = $this->parkedFor($data, $customer);
            $this->assertNoOtherOpenDraft($customer, $parked);

            // ⭐ উৎস থেকে এলে খসড়াতেও একই পাহারা — অনুমোদিতের বেশি খসড়াতেও নয়; পাকা হয় পরে ([[finishHeld()]])
            $source = $this->sourceFor($data, $parked);
            $counted = $source === null ? null : $this->guardSource($source, $lines, $customer, $warehouse, $parked);

            $challan = $this->challanFor($parked, $data, $lines, $customer, $warehouse, $trxDate);

            $this->stampExtras($challan, $data, $lines);
            $this->writeGifts($challan, $gifts, $warehouse);

            $invoiceHeader = [
                'customer_id' => $customer->id,
                'warehouse_id' => $warehouse->id,
                // ⛔ বিল চালানের শাখায় (RCV-0143, ec, ১৯ অক্টোবর ২০২৬)
                'branch_id' => $challan->branch_id,
                'trx_date' => $trxDate,
                'due_on' => $this->dueOn($data, $customer),
                'document_no' => trim((string) ($data['invoice_no'] ?? '')) ?: null,
                'narration' => $data['narration'] ?? null,
                ...$this->billFigures($data),
            ];

            // ⓘ খসড়া চালানের বিল — কেবল এই চালানের জন্য ছাড় ([[SalesInvoiceService::createForHeldCounterSale()]])
            $invoice = $parked === null
                ? $this->invoices->createForHeldCounterSale(
                    $invoiceHeader,
                    $this->invoiceLines($challan->fresh(['lines']), $data),
                    (int) $challan->id,
                )
                : $this->invoices->updateForHeldCounterSale(
                    $parked,
                    $invoiceHeader,
                    $this->invoiceLines($challan->fresh(['lines']), $data),
                    (int) $challan->id,
                );

            // ⛔ "খসড়া রাখুন"-ও একই দেয়াল — পাকা বিলের হুবহু কার্ট খসড়া হয়ে বসলে পরে দ্বিতীয় বিল হত (INV-0006 → DRF-0012)
            $this->refuseARepeatBill($data, $challan, $invoice, $customer);

            /*
             * ⓘ খসড়ায় সীমার দেয়াল নেই — মালিকের নির্দেশ, ২৬ সেপ্টেম্বর
             * ২০২৬ (রাতে): *"bill atkanor kotha cilo conf/নিশ্চিত করুন e
             * kintu খসড়া hobe"*।
             *
             * ⚠️ একই দিন সকালে উল্টোটা লেখা ছিল ("সীমার বাইরে খসড়াও না")।
             * ⭐ এখনকার নিয়ম: খসড়া রাখা যায়, আর রাখা খসড়া **সীমা আটকে
             * রাখে** ([[CreditExposure::pending()]] খসড়া বিল গোনে)। ⛔ দেয়াল
             * পাকা করার মুহূর্তে — চালান নিশ্চিত হয় [[DeliveryChallanService::confirm()]]-এ।
             */
            /* ⭐ খসড়া বিল উৎস মনে রাখে — পাকা হলে ওটাকেই "বিল হয়েছে" লেখা হয়; ডিপো কম দিলে আটকানো মালও কমে */
            if ($source !== null && $counted !== null) {
                $this->stampSource($invoice, $source);

                /*
                 * ⛔ খসড়ায় আটকানো মাল কমে না — Sales লাইন-ধরা নিরীক্ষা, ১৩ অক্টোবর ২০২৬। ⚠️ কমানো একমুখী
                 * ([[CounterSaleSource::resizeCounterStock()]]): খসড়া বাতিল হলে বা পরে পুরোটা পাকা হলে ঘাটতি থেকে যেত।
                 * ⓘ পাকা হওয়ার মুহূর্তে [[settleSource()]] নিজেই কমায়; সইয়ের অপেক্ষার পথ আগের মতো।
                 */
                if (! $asDraft) {
                    $this->resizeSourceStock($source, $counted);
                }
            }

            if ($asDraft) {
                $invoice->update(['counter_draft' => $this->screenOf($data)]);

                return [
                    'challan' => $challan->fresh(['lines', 'giftLines']),
                    'invoice' => $invoice->fresh(['lines']),
                    'extra' => '0.0000',
                    'held' => [],
                    'awaiting' => [],
                    'parked' => true,
                ];
            }

            /*
             * ⛔ সইয়ের পথে সীমার দেয়াল — সই চাওয়ার **আগে**, ৩ অক্টোবর ২০২৬ (abos-bb-এর ধরা)।
             *
             * ⓘ জমার সই বা মার্জিনের আগাম অনুমোদন লাগলে বিক্রি এখানে আসে, [[sellNow()]]-এ নয় — আর আগে দেয়াল আসত কেবল
             * শেষ সইয়ের পরে ([[finishHeld()]])। ⚠️ মালিকের নিয়ম: সীমার "না" অনুমোদনের আগে — নইলে সীমা পার হওয়া বিক্রি
             * সইয়ের সারিতে দাঁড়াত। মাপ বাঁধা খসড়া বিলের মোট (ছাড়ের পরে), গোনা টাকাসহ; খসড়া নিজেকে গোনে না।
             * ⓘ "খসড়া রাখুন" উপরেই ফিরে গেছে — ওখানে দেয়াল নেই (মালিকের ধারা §৫: টাকা আসতে দেরি হলে খসড়া)।
             */
            // ⛔ D1 এখানেও: উৎসের DO নিজেকে গোনে না, আর আদেশের যে অংশ এই চালানে, তা "গেছে" (`exceptChallanId`) — নইলে সইয়ের পথে
            // যাওয়া বিক্রিতে একই টাকা দুবার (Mac-এর পালা, ১৮ অক্টোবর ২০২৬: অবশিষ্ট ৪০ হাজার, কাগজ ৬০ হাজার)
            CreditExposure::forSourceDeliveryOrder(
                $source instanceof \App\Modules\Sales\Models\DeliveryOrder ? (int) $source->getKey() : null,
                fn () => $this->credit->assertRoom(
                    customer: $customer,
                    adding: (string) $invoice->fresh()->total,
                    payingNow: $this->depositTotal($data),
                    exceptInvoiceId: (int) $invoice->id,
                    exceptChallanId: (int) $challan->id,
                    paper: CreditPaper::of('counter', $invoice),
                ),
            );

            /* ⓘ সইয়ের পথে গেলে আর খসড়া নয় — শেষ হয় শেষ সইয়ের পরে। ⭐ পর্দার ছবিটা
               `counter_screen`-এ: কাউন্টারে কেবল দেখা যায়, আর ফিরিয়ে আনলে আবার খসড়া
               ([[withdrawHeld()]])। ⛔ `counter_draft`-এ নয় — ওটা থাকলে সই ছাড়াই বদলানো যেত। */
            $invoice->update(['counter_draft' => null, 'counter_screen' => $this->screenOf($data)]);

            $awaiting = [];

            foreach ($this->depositRows($data) as $row) {
                $voucher = $this->counterVoucher($row, $customer, $invoice, $challan, $trxDate);

                // ⓘ অনুরোধটা এখানেই — সীমার নিচের ভাউচার কিছুই চায় না
                $this->voucherApproval->stopping($voucher);

                $awaiting[] = $voucher;
            }

            return [
                'challan' => $challan->fresh(['lines', 'giftLines']),
                'invoice' => $invoice->fresh(['lines']),
                'extra' => '0.0000',
                'held' => [],
                'awaiting' => $awaiting,
                'parked' => false,
            ];
        });
    }

    /**
     * ⭐ রাখা খসড়াটা — পর্দা যদি সেটা থেকে এসে থাকে।
     *
     * ⛔ চারটা পাহারা, আর প্রতিটা আলাদা ভুল ঠেকায়:
     * ⓵ কোম্পানি ও শাখা — মডেলের নিজের স্কোপ; অন্যের খসড়া "নেই"।
     * ⓶ এখনো খসড়া — দুইবার চাপলে দ্বিতীয়টা পাকা বিল আবার লিখতে পারত না।
     * ⓷ কাউন্টারের রাখা খসড়া (`counter_draft` আছে) — অন্য পথের খসড়া
     *   (সইয়ের অপেক্ষা, সাধারণ বিল) এখান দিয়ে বদলানো যায় না।
     * ⓸ একই ক্রেতা — ⚠️ পর্দায় ক্রেতা বদলে ফেললে অন্যের নামের কাগজে
     *   অন্যের মাল বসত।
     *
     * ⓘ `lockForUpdate` — লেনদেনের ভিতরে ডাকা হয়, তাই দুইটা কাউন্টার একই
     * খসড়া একসাথে পাকা করতে পারে না।
     *
     * @param  array<string, mixed>  $data
     */
    private function parkedFor(array $data, Customer $customer): ?SalesInvoice
    {
        $id = (int) ($data['resume_invoice_id'] ?? 0);

        if ($id <= 0) {
            return null;
        }

        $invoice = SalesInvoice::query()->lockForUpdate()->find($id);

        if ($invoice === null || $invoice->status !== 'draft' || $invoice->counter_draft === null) {
            throw ValidationException::withMessages([
                'resume_invoice_id' => __('sales::validation.parked_draft_gone'),
            ]);
        }

        if ((int) $invoice->customer_id !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'customer_id' => __('sales::validation.parked_draft_other_customer', ['no' => $invoice->document_no]),
            ]);
        }

        return $invoice;
    }

    /**
     * ⛔ একজন ক্রেতার একটাই খোলা খসড়া — মালিকের নির্দেশ, ২৬ সেপ্টেম্বর ২০২৬:
     * *"ei khosora bill conf na hole r ekta bill entry nibe na tar name age
     * bill conf korbe noy batil korbe noy edite korbe"*।
     *
     * ⓘ খসড়াটাই খোলা থাকলে (পেন্ডিং থেকে এসেছে) সেটা বাদ — ওটাকেই তো
     * পাকা বা আবার রাখা হচ্ছে। ⚠️ `acrossBranches()`: অন্য শাখার কাউন্টারে
     * রাখা খসড়াও গোনে — ⛔ নাহলে এক শাখায় খসড়া রেখে আরেক শাখায় একই
     * ক্রেতার নতুন বিল হয়ে যেত, আর নিয়মটা কেবল একটা কাউন্টারের হত।
     */
    /**
     * কাউন্টারের খোলা খসড়া — এক নিয়ম, সব জায়গায়।
     *
     * ⭐ মালিকের অভিযোগ, ২৮ সেপ্টেম্বর ২০২৬: লাইভে খসড়া ড্রপডাউনে আসে না, তালিকায়
     * দেখায় না, চালান-ইনভয়েসের তালিকায় বসে থাকে। ⛔ কারণ: নিয়মটা কেবল
     * `counter_draft` দেখত, আর লাইভের চারটা খসড়ার একটাতেও ওটা নেই — কয়েকটা ঐ
     * ঘরের আগের, বাকিগুলো সইয়ের অপেক্ষায় থাকা বিক্রি।
     *
     * ⓘ তাই চিহ্ন নয়, অবস্থা দেখা হয়: বিলটা খসড়া **আর** তার চালানও খসড়া। ⚠️
     * সাধারণ পথে বিল হয় পাকা চালান থেকে, তাই খসড়া-চালানের খসড়া-বিল কেবল কাউন্টারেরই।
     *
     * @param  \Illuminate\Database\Eloquent\Builder<SalesInvoice>|null  $query
     * @return \Illuminate\Database\Eloquent\Builder<SalesInvoice>
     */
    public static function openCounterDrafts($query = null)
    {
        return ($query ?? SalesInvoice::query())
            ->where('sal_invoices.status', DocumentStatus::DRAFT)
            ->whereHas('lines.challanLine.challan', fn ($c) => $c->where('status', DocumentStatus::DRAFT));
    }

    /**
     * খোলা **আর সক্রিয়** খসড়া — নিষ্ক্রিয়গুলো বাদ; Pending ড্রপডাউন আর "একটাই খসড়া"
     * নিয়মের জন্য ([[pauseDraft()]])।
     *
     * @param  \Illuminate\Database\Eloquent\Builder<SalesInvoice>|null  $query
     * @return \Illuminate\Database\Eloquent\Builder<SalesInvoice>
     */
    /**
     * সইয়ের অপেক্ষায় কি না — এক কোয়েরিতে, সারি ধরে ([[isHeldForSignature()]]-এর SQL রূপ)।
     *
     * ⭐ মালিকের নির্দেশ, ২৮ সেপ্টেম্বর ২০২৬: নিশ্চিত করে সইয়ে পাঠানো বিক্রি খসড়া
     * নয় (*"etato maratok vul"*)। ⓘ তিন জায়গায় সই চাওয়া হতে পারে — চালান, বিল,
     * আর বিলের বিপরীতে কাউন্টারের জমা।
     *
     * @param  \Illuminate\Database\Eloquent\Builder<SalesInvoice>  $query
     * @return \Illuminate\Database\Eloquent\Builder<SalesInvoice>
     */
    public static function whereHeld($query, bool $held = true)
    {
        $exists = fn ($q) => $q->selectRaw('1')->from('approvals as ap')
            ->where('ap.status', \App\Models\Approval::PENDING)
            ->where(fn ($w) => $w
                ->where(fn ($c) => $c->where('ap.approvable_type', DeliveryChallan::class)
                    ->whereIn('ap.approvable_id', fn ($s) => $s->select('cl.delivery_challan_id')
                        ->from('sal_invoice_lines as il')
                        ->join('sal_challan_lines as cl', 'cl.id', '=', 'il.delivery_challan_line_id')
                        ->whereColumn('il.sales_invoice_id', 'sal_invoices.id')))
                ->orWhere(fn ($c) => $c->where('ap.approvable_type', SalesInvoice::class)
                    ->whereColumn('ap.approvable_id', 'sal_invoices.id')));

        /*
         * ⭐ জমা-ভাউচারের অপেক্ষা ভাউচারের নিজের উত্তর থেকে ([[CounterDepositWait::awaitingIds()]]) — বাসি অনুরোধ অপেক্ষা নয়, বোর্ডের
         * পথের হুবহু (CO, ২০ ডিসেম্বর ২০২৬)। ⛔ আগে এখানে নিজে `pending` গোনা হত, তাই বাসি অনুরোধেও বিলটা "সইয়ের অপেক্ষায়" আটকে থাকত।
         */
        $awaiting = app(CounterDepositWait::class)->awaitingIds();
        $deposit = fn ($q) => $q->selectRaw('1')->from('vouchers as v')
            ->where('v.against_type', SalesInvoice::drillSourceType())
            ->whereColumn('v.against_id', 'sal_invoices.id')
            ->whereIn('v.id', $awaiting === [] ? [0] : $awaiting);

        return $held
            ? $query->where(fn ($w) => $w->whereExists($exists)->orWhereExists($deposit))
            : $query->whereNotExists($exists)->whereNotExists($deposit);
    }

    /**
     * সত্যিকারের খসড়া — কাউন্টারে রাখা, সইয়ে যায়নি। ⓘ তালিকার "খসড়া" ট্যাব ও Pending-এর
     * "খসড়া" ভাগ।
     *
     * @return \Illuminate\Database\Eloquent\Builder<SalesInvoice>
     */
    public static function trueDrafts($query = null)
    {
        return self::whereHeld(self::openCounterDrafts($query), false);
    }

    /** নিশ্চিত করে সইয়ে পাঠানো — "অনুমোদনের অপেক্ষায়" ট্যাব ও Pending-এর ভাগ। */
    public static function awaitingApproval($query = null)
    {
        return self::whereHeld(self::openCounterDrafts($query), true);
    }

    /**
     * কাউন্টারের পাকা বিক্রি, মাল এখনো পৌঁছায়নি — Pending-এর তৃতীয় ভাগ।
     *
     * ⓘ "পৌঁছেছে" মানে চালানের ডেলিভারির ধাপ DELIVERED ([[DeliveryOrderTabs]]-এর একই নিয়ম);
     * কেবল পর্দার ছবি থাকা বিক্রি — ছবি ছাড়া পুরনোগুলোর কাউন্টারে দেখানোর কিছু নেই।
     *
     * @return \Illuminate\Database\Eloquent\Builder<SalesInvoice>
     */
    public static function awaitingDelivery($query = null)
    {
        return ($query ?? SalesInvoice::query())
            ->whereIn('sal_invoices.status', DocumentStatus::POSTED)
            ->whereNotNull('sal_invoices.counter_screen')
            ->whereHas('lines.challanLine.challan', fn ($c) => $c
                ->whereIn('sal_challans.status', DocumentStatus::POSTED)
                ->whereNotExists(fn ($d) => $d->selectRaw('1')->from('sal_delivery_states as ds')
                    ->whereColumn('ds.delivery_challan_id', 'sal_challans.id')
                    ->where('ds.stage', DeliveryStage::DELIVERED)));
    }

    public static function activeCounterDrafts($query = null)
    {
        return self::openCounterDrafts($query)->whereNull('sal_invoices.draft_paused_at');
    }

    /** এই খসড়া কি সইয়ের অপেক্ষায় — চালান, বিল, বা তার বিপরীতে কাউন্টারের জমা। */
    public static function isHeldForSignature(SalesInvoice $invoice): bool
    {
        return self::pendingApprovalsOf($invoice)->isNotEmpty();
    }

    /**
     * এই বিক্রির ঝুলে থাকা সই-অনুরোধগুলো — চালান, বিল, আর বিলের বিপরীতে কাউন্টারের জমা।
     * ⓘ এক জায়গায়, কারণ তিনজন একই প্রশ্ন করে: [[isHeldForSignature()]], অনুমোদনের পাতার
     * ঠিকানা, আর [[withdrawHeld()]]।
     *
     * @return \Illuminate\Support\Collection<int, Approval>
     */
    public static function pendingApprovalsOf(SalesInvoice $invoice): \Illuminate\Support\Collection
    {
        $invoice->loadMissing('lines.challanLine');
        $challanId = (int) ($invoice->lines->first()?->challanLine?->delivery_challan_id ?? 0);

        $own = Approval::query()
            ->where('status', Approval::PENDING)
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('approvable_type', DeliveryChallan::class)->where('approvable_id', $challanId))
                ->orWhere(fn ($w) => $w->where('approvable_type', SalesInvoice::class)->where('approvable_id', $invoice->id)))
            ->get();

        // ⭐ জমা-ভাউচারের অনুরোধ কেবল যদি সত্যিই অপেক্ষায় — বাসি নয় ([[CounterDepositWait]]; [[whereHeld()]]-এর একই উত্তর)
        $wait = app(CounterDepositWait::class);
        $deposits = $wait->requests($wait->vouchersOf([(int) $invoice->id], true), CounterDepositWait::AWAITING);

        return $own->concat($deposits)->sortByDesc('id')->values();
    }

    /**
     * বিলের জমা-ভাউচারের বাসি অনুরোধ — অপেক্ষা নয়, তবু খোলা সারি; ফেরানোর সময় তুলে নেওয়া হয় ([[withdrawHeld()]])।
     *
     * @return \Illuminate\Support\Collection<int, Approval>
     */
    private static function staleDepositRequestsOf(SalesInvoice $invoice): \Illuminate\Support\Collection
    {
        $wait = app(CounterDepositWait::class);

        return $wait->requests($wait->vouchersOf([(int) $invoice->id], true), CounterDepositWait::STALE);
    }

    /**
     * ⭐ সইয়ের অপেক্ষা থেকে খসড়ায় ফেরানো — মালিকের অনুমোদিত নকশা, ২৮ সেপ্টেম্বর ২০২৬:
     * "অনুমোদনের অপেক্ষায়" বিক্রি কাউন্টারে কেবল দেখা যায়; যিনি পাঠিয়েছেন তিনি খসড়ায়
     * ফিরিয়ে আনতে পারেন, তারপর বদলে আবার নিশ্চিত।
     *
     * ⓘ তিন কাজ, একই লেনদেনে: ঝুলে থাকা প্রতিটা সই-অনুরোধ প্রত্যাহার
     * ([[ApprovalEngine::cancel()]]), কাউন্টারের খসড়া জমা-ভাউচার বাতিল (খাতায় কখনো
     * বসেনি, তাই উল্টো এন্ট্রি নেই), আর দেখার ছবিটা আবার খসড়ার ছবি।
     * ⛔ একটা অনুরোধও অন্যের হলে কিছুই নয় — অর্ধেক প্রত্যাহারে বিক্রিটা না খসড়া, না সইয়ের।
     * ⚠️ জমা-ভাউচার থেকে গেলে আবার নিশ্চিত করলে নতুন ভাউচার বসত, আর [[finishHeld()]]
     * দুই সেটই খাতায় তুলত — একই টাকা দুইবার।
     */
    public function withdrawHeld(SalesInvoice $invoice, User $user): void
    {
        DB::transaction(function () use ($invoice, $user) {
            $invoice = SalesInvoice::acrossBranches()->lockForUpdate()->find($invoice->getKey());

            if ($invoice === null
                || $invoice->counter_screen === null
                || ! self::awaitingApproval()->whereKey($invoice->id)->exists()) {
                throw ValidationException::withMessages([
                    'resume_invoice_id' => __('sales::message.held_not_withdrawable'),
                ]);
            }

            $approvals = self::pendingApprovalsOf($invoice);

            if ($approvals->contains(fn (Approval $a) => (int) $a->requested_by !== (int) $user->id)) {
                throw ValidationException::withMessages([
                    'resume_invoice_id' => __('sales::message.held_withdraw_only_requester'),
                ]);
            }

            foreach ($approvals as $approval) {
                $this->approvalEngine->cancel($approval, $user);
            }

            // ⓘ বাসি অনুরোধ কারও অপেক্ষা নয় — লেখকের যাচাই ছাড়াই তুলে নেওয়া, ভাউচারের নিজের পথের মতো ([[ApprovalEngine::withdrawStale()]])
            foreach (self::staleDepositRequestsOf($invoice) as $stale) {
                $this->approvalEngine->withdrawStale($stale);
            }

            foreach ($this->counterVouchers($invoice) as $voucher) {
                $this->vouchers->cancel($voucher, __('sales::message.held_withdrawn_reason'));
            }

            $invoice->update(['counter_draft' => $invoice->counter_screen, 'counter_screen' => null]);
        });
    }

    /**
     * খসড়া নিষ্ক্রিয় — তালিকায় থাকে, কিন্তু সীমা ধরে রাখে না আর নতুন বিল আটকায় না।
     * ⛔ সইয়ের অপেক্ষায় থাকা খসড়া নয় — ওটা অনুমোদনের পাতায় শেষ হয়।
     */
    public function pauseDraft(SalesInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $draft = self::openCounterDrafts()->lockForUpdate()->find($invoice->getKey());

            if ($draft === null || self::isHeldForSignature($draft)) {
                throw ValidationException::withMessages(['draft' => __('sales::validation.draft_not_settable')]);
            }

            $draft->forceFill(['draft_paused_at' => now()])->save();
        });
    }

    /**
     * খসড়া আবার সক্রিয় — ⛔ দুই পাহারা আবার: ক্রেতার আর কোনো সক্রিয় খসড়া নয়, আর
     * বাকির সীমায় জায়গা ([[CreditExposure::assertRoom()]])।
     */
    public function resumeDraft(SalesInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $draft = self::openCounterDrafts()->lockForUpdate()->find($invoice->getKey());

            if ($draft === null || $draft->draft_paused_at === null) {
                throw ValidationException::withMessages(['draft' => __('sales::validation.draft_not_settable')]);
            }

            $customer = Customer::query()->lockForUpdate()->findOrFail($draft->customer_id);

            $this->assertNoOtherOpenDraft($customer, $draft);
            $this->credit->assertRoom($customer, (string) $draft->total, '0', (int) $draft->id);

            $draft->forceFill(['draft_paused_at' => null])->save();
        });
    }

    private function assertNoOtherOpenDraft(Customer $customer, ?SalesInvoice $parked): void
    {
        $open = self::activeCounterDrafts(SalesInvoice::acrossBranches())
            ->where('customer_id', $customer->id)
            ->when($parked !== null, fn ($q) => $q->whereKeyNot($parked->id))
            ->orderBy('id')
            ->first(['id', 'document_no']);

        if ($open !== null) {
            throw ValidationException::withMessages([
                'customer_id' => __('sales::validation.open_draft_blocks_new_bill', ['no' => $open->document_no]),
            ]);
        }
    }

    /**
     * ⛔ একই বিল দুইবার নয় — মালিকের নির্দেশ, ৫ অক্টোবর ২০২৬: *"এভাবে ডাবল যাতে না হয় সেই ব্যবস্থা করো"*।
     *
     * ── কী ঘটেছিল (লাইভ, UB, ৪ অক্টোবর ২০২৬) ──────────────────────────────
     * ১৮:১০:১৪-এ ক্রেতা ৯৭-এর বিল INV-0006 নিশ্চিত হলো (১১ পণ্য, ৪০,৫৯৯.১২, খাতায়)। ১৮:১১:৫৫-এ **হুবহু একই কার্ট**
     * "খসড়া রাখুন"-এ DRF-0012 হলো, আর মালিক সেটা নিশ্চিত করতে যাচ্ছিলেন — হলে ক্রেতা দুইবার বিল পেতেন।
     *
     * ── ⭐ নিয়ম (আন্তর্জাতিক মানের duplicate-document check) ──────────────────
     * একই ক্রেতা, শেষ N মিনিটে (সেটিং `sales.duplicate_bill_minutes`, ডিফল্ট ৩০, ০ = বন্ধ) কাউন্টারের একটা পাঠানো
     * বিল — পাকা, বা সই/গেট পাসের অপেক্ষায় — যার সারিগুলো (পণ্য, লট, পরিমাণ, ফ্রি, দর) আর মোট হুবহু এক: তাহলে থামে,
     * আগের বিলের নম্বর বলে। ⓘ সত্যিকারের পুনরাবৃত্ত বিক্রি বৈধ — বিক্রেতা "আবার করুন" টিক দিলে যায়, আর সিদ্ধান্তটা
     * নতুন বিলের অডিটে বসে, আগেরটার নম্বরসহ।
     *
     * ⚠️ মেলানো চালানের সারি থেকে, bcmath-এর স্থির লেখায়, সাজিয়ে — ভাসমান সংখ্যা নয়, ক্রমও নয়। ⛔ নিজেকে নয়: যে বিল
     * এখন লেখা হচ্ছে (নতুন বা রাখা খসড়া) সে বাদ, আর হাতের খসড়াও (`counter_draft`) — ওটা এখনো কোনো বিক্রি নয়।
     *
     * @param  array<string, mixed>  $data
     */
    private function refuseARepeatBill(array $data, DeliveryChallan $challan, SalesInvoice $invoice, Customer $customer): void
    {
        $minutes = (int) $this->settings->get('sales.duplicate_bill_minutes', 30);

        if ($minutes <= 0) {
            return;
        }

        $mine = self::fingerprintOf($challan->fresh(['lines'])->lines);
        $total = bcadd((string) SalesInvoice::query()->whereKey($invoice->id)->value('total'), '0', 2);
        $since = now()->subMinutes($minutes);

        $candidates = SalesInvoice::acrossBranches()
            ->where('customer_id', $customer->id)
            ->whereKeyNot($invoice->id)
            ->whereNotNull('counter_screen')
            ->whereNull('counter_draft')
            ->whereIn('status', [...DocumentStatus::POSTED, DocumentStatus::DRAFT])
            ->where(fn ($q) => $q->where('created_at', '>=', $since)->orWhere('updated_at', '>=', $since))
            ->orderByDesc('id')
            ->limit(20)
            ->with('lines.challanLine')
            ->get();

        foreach ($candidates as $earlier) {
            if (bcadd((string) $earlier->total, '0', 2) !== $total) {
                continue;
            }

            $challanId = $earlier->lines->first()?->challanLine?->delivery_challan_id;

            if ($challanId === null) {
                continue;
            }

            $theirs = self::fingerprintOf(DeliveryChallan::query()->with('lines')->find($challanId)?->lines ?? collect());

            if ($theirs !== $mine) {
                continue;
            }

            if ((string) ($data[self::REPEAT_FIELD] ?? '') === '1') {
                // ⭐ জেনেশুনে — সিদ্ধান্তটা নতুন বিলের অডিটে, আগের বিলের নম্বরসহ; একই লেনদেন, বিল না হলে অডিটও নেই
                app(\App\Core\Engines\Audit\AuditEngine::class)->record($invoice, self::REPEAT_AUDIT, [
                    'repeat_of' => [null, (string) $earlier->document_no],
                ], __('sales::repeat_bill.audit_reason', ['no' => $earlier->document_no]));

                return;
            }

            throw ValidationException::withMessages([
                self::REPEAT_FIELD => __(
                    in_array($earlier->status, DocumentStatus::POSTED, true) ? 'sales::repeat_bill.refused' : 'sales::repeat_bill.refused_sent',
                    [
                        'no' => $earlier->document_no,
                        'lines' => count(explode("\n", $mine)),
                        'total' => \App\Core\Support\Money::format($total),
                    ],
                ),
            ]);
        }
    }

    /**
     * চালানের সারিগুলোর স্থির ছাপ — পণ্য|লট|পরিমাণ|ফ্রি|দর, bcmath-এ চার ঘর, সাজানো, এক লাইনে একটা।
     *
     * @param  iterable<object>  $lines
     */
    private static function fingerprintOf(iterable $lines): string
    {
        $rows = [];

        foreach ($lines as $line) {
            $rows[] = implode('|', [
                (int) $line->product_id,
                (int) ($line->batch_id ?? 0),
                bcadd((string) ($line->delivered_qty ?? '0'), '0', 4),
                bcadd((string) ($line->free_qty ?? '0'), '0', 4),
                bcadd((string) ($line->rate ?? '0'), '0', 4),
            ]);
        }

        sort($rows, SORT_STRING);

        return implode("\n", $rows);
    }

    /**
     * ⭐ রাখা খসড়া বাতিল — মালিকের তিনটা পথের একটা ("conf … batil … edit")।
     *
     * ⓘ ক্রম: আগে বিল, তারপর চালান। ⚠️ উল্টো করলে চালানের পাহারা
     * ([[DeliveryChallanService::assertNotInvoiced()]]) খসড়া বিলটাকে "বিল হয়ে
     * গেছে" ধরে থামাত। খসড়ায় মাল বা খাতার কিছু নড়েনি, তাই বাতিলে ফেরানোরও
     * কিছু নেই — কাগজ দুইটা কেবল "বাতিল" হয়, মোছা নয়, কারণসহ।
     */
    public function discardParked(SalesInvoice $invoice, string $reason): void
    {
        DB::transaction(function () use ($invoice, $reason) {
            $invoice = SalesInvoice::acrossBranches()->lockForUpdate()->find($invoice->getKey());

            /* ⓘ কাউন্টারের যেকোনো খোলা খসড়া — চিহ্ন থাকুক বা না থাকুক (তালিকার "মুছুন");
               ⛔ সইয়ের অপেক্ষায় থাকলে নয় — ওটা অনুমোদনের পাতায় প্রত্যাহার হয় */
            $open = $invoice !== null && $invoice->status === 'draft'
                && self::openCounterDrafts()->whereKey($invoice->id)->exists();

            if (! $open || self::isHeldForSignature($invoice)) {
                throw ValidationException::withMessages([
                    'resume_invoice_id' => __('sales::validation.parked_draft_gone'),
                ]);
            }

            $invoice->loadMissing('lines.challanLine');
            $challanId = $invoice->lines->first()?->challanLine?->delivery_challan_id;

            $invoice->update(['counter_draft' => null]);
            $this->invoices->cancel($invoice, $reason);

            /*
             * ⭐ উৎস থেকে আসা খসড়া বাতিল — উৎস ডিপো যাচাই থেকে আবার "হিসাবে অনুমোদিত"-এ (সমন্বয়ক, ৩ অক্টোবর ২০২৬)।
             * ⓘ চুক্তিতে ([[CounterSaleSource]]) এই কাজ নেই, আর চুক্তি বদলানো হয়নি — উৎস `leaveDepotCheck()` দিলে তবেই।
             */
            $source = ($invoice->counter_source ?? null) === null ? null : app(CounterSaleSources::class)->forInvoice($invoice);

            if ($source !== null && method_exists($source, 'leaveDepotCheck')) {
                $source->leaveDepotCheck();
            }

            $challan = $challanId === null ? null : DeliveryChallan::query()->find($challanId);

            if ($challan !== null && $challan->status === DocumentStatus::DRAFT) {
                $this->challans->cancel($challan, $reason);
            }
        });
    }

    /**
     * চালানটা — নতুন, নাহলে রাখা খসড়ার চালান হালনাগাদ।
     *
     * ⚠️ রাখা খসড়ার উপহারগুলো আগে মোছা হয় — [[writeGifts()]] কেবল যোগ করে,
     * ⛔ না মুছলে প্রতিবার খুলে রাখলে উপহার দ্বিগুণ হত।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function challanFor(?SalesInvoice $parked, array $data, array $lines, Customer $customer, Warehouse $warehouse, string $trxDate): DeliveryChallan
    {
        $header = [
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'trx_date' => $trxDate,
            'vehicle_no' => $data['vehicle_no'] ?? null,
            'driver_name' => $data['driver_name'] ?? null,
            'driver_phone' => $data['driver_phone'] ?? null,
            'narration' => $data['narration'] ?? null,
            /*
             * ⭐ গেট পাসে বেরোনো কি না — চালান লেখার দিনেই, পরে নয় (হিসাবের নিরীক্ষা, ১৩ অক্টোবর ২০২৬)।
             * ⛔ আগে চালান কোম্পানির সুইচ থেকে জন্মাত, আর "এখনই নিয়ে যাবেন" হলে [[finishHeldAtCounter()]] সইয়ের **পরে** ঘরটা
             * বদলাত — চালানের ছাপ বদলে সই আর ঢাকত না, নতুন অনুরোধ লেনদেনের ভিতরে জন্মে গড়িয়ে মুছত, আর সই-হওয়া বিক্রি চিরকাল
             * "অপেক্ষায়" থাকত। ⓘ এখন সইয়ের আগেই ঠিক মানটা বসে, শেষ করার সময়ের লেখা কিছুই বদলায় না।
             */
            'issue_at_gate' => $this->issuesAtGate($data),
        ];

        if ($parked === null) {
            // ⓘ হাতে লেখা বিক্রি নম্বর — খালি হলে S-সিরিজ ([[SaleNumber::begin()]]); DS সারি ২৯ সেপ্টেম্বর ২০২৬-এ উঠে গেছে
            $header['document_no'] = trim((string) ($data['challan_no'] ?? '')) ?: null;

            // ⭐ উৎস বিক্রয় আদেশ হলে চালান তার সাথে বাঁধা ([[orderTie]], নকশার ধাপ ৬)
            if ($this->orderTie !== null) {
                $header['sales_order_id'] = $this->orderTie['order'];
            }

            return $this->challans->create($header, $this->challanLines($lines));
        }

        $parked->loadMissing('lines.challanLine');
        $challanId = $parked->lines->first()?->challanLine?->delivery_challan_id;

        $challan = $challanId === null ? null : DeliveryChallan::query()->lockForUpdate()->find($challanId);

        if ($challan === null || $challan->status !== DocumentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'resume_invoice_id' => __('sales::validation.parked_draft_gone'),
            ]);
        }

        $challan->giftLines()->delete();

        $challan = $this->challans->update($challan, $header, $this->challanLines($lines));

        // ⓘ সম্পাদনার পথ ঘরটা লেখে না ([[DeliveryChallanService::update()]]) — রাখা খসড়া আবার খুললেও সইয়ের আগে ঠিক মান
        if ((bool) $challan->issue_at_gate !== $header['issue_at_gate']) {
            $challan->update(['issue_at_gate' => $header['issue_at_gate']]);
        }

        return $challan;
    }

    /**
     * পর্দার ছবি — যা বিলে রাখা হয়।
     *
     * ⓘ দুই ভাগ: `screen` কাউন্টারের নিজের অবস্থা (সারি, জমা, ছাড়…), আর
     * `fields` সাধারণ ঘরগুলো (DO, গাড়ি, মন্তব্য…) — যেগুলো Alpine-এর
     * অবস্থায় থাকে না। ⚠️ কেবল সরল মান রাখা হয়; সারি-জমা-উপহারের তালিকা
     * `screen`-এই আছে, দুইবার রাখলে কোনটা সত্যি সেই প্রশ্ন উঠত।
     *
     * @param  array<string, mixed>  $data
     * @return array{screen: array<mixed>, fields: array<string, scalar|null>}
     */
    private function screenOf(array $data): array
    {
        $screen = json_decode((string) ($data['screen_state'] ?? ''), true);

        $fields = array_filter(
            // ⓘ `confirm_duplicate` এক চাপের সিদ্ধান্ত — রাখা খসড়ার ছবিতে থেকে গেলে পরের পাকা করায় নিজে থেকে খাটত
            Arr::except($data, ['screen_state', 'resume_invoice_id', 'save_as_draft', 'confirm_duplicate', 'lines', 'gifts', 'deposits']),
            fn ($value) => $value === null || is_scalar($value),
        );

        return [
            'screen' => is_array($screen) ? $screen : [],
            'fields' => $fields,
        ];
    }

    // ── ⭐ উৎস থেকে কাউন্টারে — বিক্রয়ের কাজের ধারা, ২ অক্টোবর ২০২৬, ধাপ ঙ+চ ([[CounterSaleSource]]) ──────────

    /**
     * এই বিক্রিটা কোন উৎস থেকে — পর্দা বললে (`source`, `source_id`), নাহলে রাখা খসড়া যা মনে রেখেছে।
     *
     * ⛔ রাখা খসড়ার উৎস আর পর্দার উৎস আলাদা হলে থামে — একটা খসড়া এক কাগজেরই। ⛔ উৎস না পেলে (মোছা, বাতিল,
     * অন্য কোম্পানি বা শাখার) থামে — উৎসের নাম নিয়ে এসে উৎস ছাড়া বিক্রি হয় না।
     *
     * @param  array<string, mixed>  $data
     */
    private function sourceFor(array $data, ?SalesInvoice $parked): ?CounterSaleSource
    {
        $this->orderTie = null;
        $sources = app(CounterSaleSources::class);
        $key = trim((string) ($data['source'] ?? ''));
        $id = (int) ($data['source_id'] ?? 0);
        $parkedKey = (string) ($parked?->counter_source ?? '');

        if ($parked !== null && $key !== ''
            && ($key !== $parkedKey || $id !== (int) $parked->counter_source_id)) {
            throw ValidationException::withMessages(['source' => __('sales::counter_source.mismatch')]);
        }

        if ($parked !== null && $parkedKey !== '') {
            return $sources->forInvoice($parked)
                ?? throw ValidationException::withMessages(['source' => __('sales::counter_source.gone')]);
        }

        if ($key === '') {
            return null;
        }

        return $sources->find($key, $id)
            ?? throw ValidationException::withMessages(['source' => __('sales::counter_source.gone')]);
    }

    /**
     * ⛔ উৎসের তিন পাহারা, লেনদেনের ভিতরে, তালা দিয়ে:
     * ⓵ উৎস এখনো কাউন্টারে খোলার মতো ([[CounterSaleSource::assertReadyForCounter()]]) — বিল হয়ে গেলে দ্বিতীয় বিক্রি নয়;
     * ⓶ অন্য কোনো খোলা খসড়া এই উৎস ধরে নেই — এক কাগজ, এক বিল;
     * ⓷ একই ক্রেতা, আর প্রতিটা সারি উৎসের সারি ধরে অনুমোদিতের বেশি নয় ([[countAgainstSource()]])।
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{approved: array<int, string>, used: array<int, string>}
     */
    private function guardSource(CounterSaleSource $source, array $lines, Customer $customer, Warehouse $warehouse, ?SalesInvoice $parked): array
    {
        $source->assertReadyForCounter();

        $sources = app(CounterSaleSources::class);
        $id = $sources->identify($source);
        $screen = $source->counterScreen();

        $other = SalesInvoice::acrossBranches()
            ->where('counter_source', $id['key'])
            ->where('counter_source_id', $id['id'])
            ->where('status', DocumentStatus::DRAFT)
            /*
             * ⓘ গেট পাসের অপেক্ষার বিল খসড়া নয় — তার চালান নিশ্চিত, মাল আটকানো, বিল পাকা হবে গেটে ([[GoodsIssue]])। ⛔ গুনলে
             * প্রথম গাড়ি না ছাড়া পর্যন্ত একই আদেশের পরের কিস্তি খোলাই যেত না (bb-র প্রশ্ন, abos-63-এর রায়, ৪ অক্টোবর ২০২৬)।
             */
            ->whereDoesntHave('lines.challanLine.challan', fn ($c) => $c->where('issue_at_gate', true)
                ->where('status', DocumentStatus::CONFIRMED))
            ->when($parked !== null, fn ($q) => $q->whereKeyNot($parked->id))
            ->first(['id', 'document_no']);

        if ($other !== null) {
            throw ValidationException::withMessages([
                'source' => __('sales::counter_source.taken_by_draft', ['ref' => $screen['ref'], 'no' => $other->document_no]),
            ]);
        }

        $orderId = $source->orderLink();
        $this->orderTie = $orderId === null ? null : ['order' => $orderId, 'lines' => $screen['lines']];

        return $this->fitsSource($screen, $lines, $customer, $warehouse);
    }

    /**
     * ⓘ আগাম যাচাই — তালা ছাড়া, কাগজ বানানোর আগে ([[complete()]])। ⭐ উৎসের "না" আগে আসে: ফ্রির অনুপাত বা লটের
     * প্রশ্ন ওঠার আগেই বিক্রেতা জানেন DO-র বাইরে যাচ্ছেন। আসল পাহারা লেনদেনের ভিতরে ([[guardSource()]])।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function precheckSource(array $data, array $lines, Customer $customer, Warehouse $warehouse): void
    {
        $key = trim((string) ($data['source'] ?? ''));

        if ($key === '') {
            return;
        }

        $source = app(CounterSaleSources::class)->find($key, (int) ($data['source_id'] ?? 0))
            ?? throw ValidationException::withMessages(['source' => __('sales::counter_source.gone')]);

        $this->fitsSource($source->counterScreen(), $lines, $customer, $warehouse);
    }

    /**
     * ⛔ একই ক্রেতা, একই গুদাম (আটকানো মাল ওখানেই — সমন্বয়ক, ৩ অক্টোবর ২০২৬), আর সারিগুলো অনুমোদিতের ভিতরে।
     *
     * @param  array{ref: string, customer_id: int, warehouse_id: int|null, lines: list<array<string, mixed>>}  $screen
     * @param  list<array<string, mixed>>  $lines
     * @return array{approved: array<int, string>, used: array<int, string>}
     */
    private function fitsSource(array $screen, array $lines, Customer $customer, Warehouse $warehouse): array
    {
        if ((int) $screen['customer_id'] !== (int) $customer->id) {
            throw ValidationException::withMessages([
                'customer_id' => __('sales::counter_source.other_customer', ['ref' => $screen['ref']]),
            ]);
        }

        if (($screen['warehouse_id'] ?? null) !== null && (int) $screen['warehouse_id'] !== (int) $warehouse->id) {
            $theirs = Warehouse::query()->find($screen['warehouse_id']);

            throw ValidationException::withMessages([
                'warehouse_id' => __('sales::counter_source.other_warehouse', [
                    'ref' => $screen['ref'],
                    'warehouse' => $theirs?->name() ?? (string) $screen['warehouse_id'],
                ]),
            ]);
        }

        return $this->countAgainstSource($screen, $lines);
    }

    /**
     * বিলের সারি উৎসের সারির বিপরীতে — পরিমাণ পণ্যের এককে (প্যাক নামিয়ে), ফ্রি যেমন আছে; উৎসের সারি ধরে মোট।
     *
     * ⓘ `source_line_id` থাকলে সেই সারি (একই পণ্য হতে হবে)। না থাকলে — বিক্রেতা সারি মুছে কম পরিমাণে আবার
     * বসালে আইডি হারায় — একই পণ্যের উৎস-সারিগুলোতে ক্রমে ভরা, বাকিটা শেষটায় ([[allot()]])।
     * ⛔ উৎসে নেই এমন পণ্য, বা কোনো উৎস-সারির মোট পরিমাণ **বা ফ্রি** অনুমোদিতের বেশি — থামে (সমন্বয়কের নিয়ম,
     * ২ ও ৩ অক্টোবর ২০২৬: বেশি লাগলে DO আবার সুপারভাইজারের কাছে)। ⭐ কম চলে — বাকিটা ব্যাক অর্ডার।
     *
     * @param  array{ref: string, lines: list<array<string, mixed>>}  $screen
     * @param  list<array<string, mixed>>  $lines
     * @return array{approved: array<int, string>, used: array<int, string>}
     */
    private function countAgainstSource(array $screen, array $lines): array
    {
        $approved = [];
        $approvedFree = [];
        $productOf = [];

        foreach ($screen['lines'] as $row) {
            $sid = (int) $row['source_line_id'];
            $approved[$sid] = bcadd((string) $row['qty'], '0', 4);
            $approvedFree[$sid] = bcadd((string) ($row['free_qty'] ?? '0'), '0', 4);
            $productOf[$sid] = (int) $row['product_id'];
        }

        $used = array_fill_keys(array_keys($approved), '0');
        $usedFree = $used;

        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $product = Product::query()->find($productId);
            $qty = $product === null
                ? bcadd((string) $line['qty'], '0', 4)
                : bcadd($this->packed($product, (string) $line['qty'], $line['unit_id'] ?? null)['qty'], '0', 4);
            $free = bcadd((string) (($line['free_qty'] ?? '0') ?: '0'), '0', 4);
            $sid = (int) ($line['source_line_id'] ?? 0);
            $notOnSource = fn () => ValidationException::withMessages(['lines' => __('sales::counter_source.not_on_source', [
                'product' => $product?->name() ?? (string) $productId, 'ref' => $screen['ref'],
            ])]);

            if ($sid > 0) {
                if (! isset($approved[$sid]) || $productOf[$sid] !== $productId) {
                    throw $notOnSource();
                }

                $used[$sid] = bcadd($used[$sid], $qty, 4);
                $usedFree[$sid] = bcadd($usedFree[$sid], $free, 4);

                continue;
            }

            $same = array_keys(array_filter($productOf, fn (int $p) => $p === $productId));

            if ($same === []) {
                throw $notOnSource();
            }

            $this->allot($same, $approved, $used, $qty);
            $this->allot($same, $approvedFree, $usedFree, $free);
        }

        foreach ([[$used, $approved, 'more_than_approved'], [$usedFree, $approvedFree, 'free_more_than_approved']] as [$given, $limit, $word]) {
            foreach ($given as $sid => $qty) {
                if (bccomp($qty, $limit[$sid], 4) > 0) {
                    throw ValidationException::withMessages(['lines' => __('sales::counter_source.'.$word, [
                        'product' => Product::query()->find($productOf[$sid])?->name() ?? (string) $productOf[$sid],
                        'approved' => rtrim(rtrim($limit[$sid], '0'), '.'),
                        'asked' => rtrim(rtrim($qty, '0'), '.'),
                        'ref' => $screen['ref'],
                    ])]);
                }
            }
        }

        return ['approved' => $approved, 'used' => $used];
    }

    /**
     * আইডি ছাড়া সারি — একই পণ্যের উৎস-সারিগুলোতে ক্রমে ভরা; যা না ধরে তা শেষটায় (তখন সেখানে বেশি হয়, আর থামে)।
     *
     * @param  list<int>  $same
     * @param  array<int, string>  $limit
     * @param  array<int, string>  $used
     */
    private function allot(array $same, array $limit, array &$used, string $qty): void
    {
        foreach ($same as $i => $candidate) {
            if (bccomp($qty, '0', 4) <= 0) {
                return;
            }

            $room = bcsub($limit[$candidate], $used[$candidate], 4);
            $take = $i === array_key_last($same) || bccomp($qty, $room, 4) <= 0
                ? $qty
                : (bccomp($room, '0', 4) > 0 ? $room : '0');

            $used[$candidate] = bcadd($used[$candidate], $take, 4);
            $qty = bcsub($qty, $take, 4);
        }
    }

    /** খসড়া বা পাকা বিল উৎস মনে রাখে — `counter_source`, `counter_source_id` */
    private function stampSource(SalesInvoice $invoice, CounterSaleSource $source): void
    {
        $id = app(CounterSaleSources::class)->identify($source);

        $invoice->forceFill(['counter_source' => $id['key'], 'counter_source_id' => $id['id']])->save();
    }

    /**
     * ⭐ ধাপ চ — নিশ্চিতের **একই লেনদেনে**: আটকানো মাল ফেরে (যা বেরোল ততটা "উঠল"), তারপর উৎস "বিল হয়েছে"।
     *
     * ⓘ মজুদের অংশ abos-86-এর [[DeliveryOrderStock]] — কেবল ডেলিভারি অর্ডারের, আর ক্লাসটা না থাকলেও এই পথ চলে
     * (`class_exists`/`method_exists`)। ⛔ [[CounterSaleSource::markInvoiced()]] অন্য বিলে আগে বিল হয়ে থাকলে
     * থামে — তখন পুরো বিক্রি ফেরে।
     *
     * @param  array{approved: array<int, string>, used: array<int, string>}  $counted
     */
    private function settleSource(CounterSaleSource $source, array $counted, DeliveryChallan $challan, SalesInvoice $invoice): void
    {
        $this->resizeSourceStock($source, $counted);

        // ⭐ মজুদের কাজ উৎসের নিজের ([[CounterSaleSource::consumeCounterStock()]], নকশার ধাপ ৬)
        $source->consumeCounterStock($challan->fresh(['lines']));

        $source->markInvoiced($invoice);
    }

    /**
     * ডিপো কম দিল — আটকানো মালও কমে, যাতে বাকিটা অন্য বিক্রিতে যায় (abos-86-এর [[DeliveryOrderStock::resize()]])।
     * ⓘ কেবল যে সারিগুলো কম; বাড়ানো কখনো নয়।
     *
     * @param  array{approved: array<int, string>, used: array<int, string>}  $counted
     */
    private function resizeSourceStock(CounterSaleSource $source, array $counted): void
    {
        // ⓘ কোন উৎসের কোন মজুদ-সেবা — উৎস নিজে জানে; কাউন্টার কেবল কোন সারি কত কম তা বলে (নকশার ধাপ ৬)
        $less = [];

        foreach ($counted['used'] as $sid => $qty) {
            if (bccomp($qty, $counted['approved'][$sid], 4) < 0) {
                $less[$sid] = $qty;
            }
        }

        // ⭐ মজুদের কাজ উৎসের নিজের ([[CounterSaleSource::resizeCounterStock()]], নকশার ধাপ ৬)
        if ($less !== []) {
            $source->resizeCounterStock($less);
        }
    }

    /**
     * সই হয়ে গেছে — এবার বিক্রয়টা শেষ করা।
     *
     * ── ⭐ কেন একটা আলাদা ধাপ, ১৯ সেপ্টেম্বর ২০২৬ ───────────────────────
     * অনুমোদন কেবল "হ্যাঁ" বলে, কাগজ এগোয় না ([[DocumentApproval::stopping()]]
     * -এর মন্তব্য)। ⓘ তাই বিলের পাতায় একটা বোতাম এটা ডাকে: চালান নিশ্চিত
     * (মাল বের হয়), ফ্রি মাল নড়ে, বিল নিশ্চিত, আর ভাউচারগুলো খাতায়।
     *
     * ⚠️ একটাও ভাউচার সইয়ের অপেক্ষায় বা প্রত্যাখ্যাত থাকলে কিছুই হয় না —
     * অর্ধেক বিক্রয় চেয়ে পুরো অপেক্ষা ভালো। ⛔ আর সবটা একটাই লেনদেনে:
     * মাল বের হলো অথচ বিল খসড়া — এমন অবস্থা কোনো মুহূর্তেও থাকে না।
     */
    public function finishHeld(SalesInvoice $invoice): SalesInvoice
    {
        return CreditExposure::atCounter(fn () => $this->finishHeldAtCounter($invoice));
    }

    private function finishHeldAtCounter(SalesInvoice $invoice): SalesInvoice
    {
        $invoice->loadMissing(['lines.challanLine']);

        $vouchers = $this->counterVouchers($invoice);

        /*
         * ⚠️ `$vouchers === []` শর্তটা তোলা হলো — ২৫ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ ওটা ধরে নিত খসড়া হওয়ার একটাই কারণ: সইয়ের অপেক্ষায় একটা
         * জমা। ⓘ কিন্তু "খসড়া রাখুন" বোতামে বানানো কাগজে কোনো জমা নেই,
         * আর তখন এই দরজাটা **চিরকালের জন্য বন্ধ** থাকত — বিলটা খসড়া
         * অবস্থায় আটকে যেত, আর শেষ করার কোনো পথই থাকত না।
         *
         * ⭐ নিচের সবটা শূন্য ভাউচারে নিরাপদ: জমার যোগফল `'0'` হয়,
         * আর পোস্টের লুপটা একবারও চলে না। ⓘ কাজটা তখন যা হওয়ার তাই —
         * চালান নিশ্চিত, ফ্রি মাল নড়ে, বিল নিশ্চিত।
         */
        if ($invoice->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.nothing_held_here', ['no' => $invoice->document_no]),
            ]);
        }

        /*
         * ⛔ রাখা জমায় চেক থাকলে শেষ নয় — চেকলিস্ট (অডিট ২৭ সেপ্টেম্বর) §২, ১ অক্টোবর ২০২৬
         * ([[AHeldSaleFinishedWithAChequeInItTest]])। ⓘ কাউন্টার নতুন চেক নেয় না
         * ([[assertNoChequeAtTheCounter()]]), কিন্তু নিয়মের আগে রাখা খসড়ায় হাতে থাকা চেক (১১০৪) থাকতে
         * পারে — শেষ করলে (হাতে, বা শেষ সই-এ নিজে) সেটা ক্লিয়ারের আগেই গ্রাহকের খাতায় বসত। চেক যায়
         * চেকের খাতা দিয়ে, ক্লিয়ারের পরে।
         */
        foreach ($vouchers as $voucher) {
            if ($this->isChequeDeposit($voucher)) {
                throw ValidationException::withMessages([
                    'deposits' => __('sales::validation.no_cheque_at_counter'),
                ]);
            }
        }

        foreach ($vouchers as $voucher) {
            if ($this->voucherApproval->stopping($voucher) !== null) {
                throw ValidationException::withMessages([
                    'status' => __('sales::validation.deposit_still_waiting', ['no' => $voucher->document_no]),
                ]);
            }
        }

        $challanId = $invoice->lines->first()?->challanLine?->delivery_challan_id;
        $challan = DeliveryChallan::query()->with(['lines', 'warehouse'])->findOrFail($challanId);

        /*
         * ⛔ চালানের সই লেনদেনের **বাইরে** চাওয়া — লাইভে ধরা, ২৮ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ জমার সই শেষে বিক্রি শেষ করতে গেলে চালানের নিজের সইয়ের ছক থাকলে
         * [[DeliveryChallanService::confirm()]] লেনদেনের ভিতরে অনুরোধ লিখে থামত, আর
         * ফেরত-গড়ানোয় অনুরোধটা মুছে যেত — বার্তা বলত "অনুমোদনে পাঠানো হয়েছে", অথচ
         * কারও ইনবক্সে কিছু নেই, আর বিক্রিটা চিরকাল আটকে (INV-0003, INV-0005)। ⭐ একই
         * সারাই [[complete()]]-এর মতো: প্রশ্নটা আগে, বাইরে; সই থাকলে চুপচাপ পেরোয়।
         */
        app(DocumentApproval::class)->assertClear(
            document: $challan,
            module: 'sales',
            action: 'challan',
            field: 'status',
            amount: (string) $challan->total,
            reason: $challan->narration,
        );

        return DB::transaction(function () use ($invoice, $vouchers, $challan) {
            /*
             * ⛔ গ্রাহকের সারিতে তালা — লেনদেনের **প্রথম** কাজ, ২৭ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ InnoDB লেনদেনের প্রথম সাধারণ পড়ায় ছবি তোলে; তালার আগে কিছু পড়া
             * হলে ভিতরের [[CreditExposure::assertRoomLocked()]] পুরনো বকেয়া দেখত,
             * আর দুই কাউন্টার একসাথে সীমা পার করত।
             */
            if ($invoice->customer_id !== null) {
                $this->credit->lockCustomer((int) $invoice->customer_id);
            }

            /*
             * ⭐ উৎস থেকে আসা বিক্রি (DO …) — সই হয়ে গেলেও উৎসটা আবার দেখা, তালা দিয়ে: এখনো খোলার মতো কি না, আর
             * চালানের মাল অনুমোদিতের বেশি নয় (পণ্য ধরে — চালানের সারি উৎসের সারি চেনে না)। ⛔ উৎস হারালে শেষ নয়।
             */
            $source = null;
            $counted = null;

            if (($invoice->counter_source ?? null) !== null) {
                $source = app(CounterSaleSources::class)->forInvoice($invoice);

                if ($source === null) {
                    throw ValidationException::withMessages(['source' => __('sales::counter_source.gone')]);
                }

                $source->assertReadyForCounter();
                $counted = $this->fitsSource($source->counterScreen(), $challan->lines->map(fn ($line) => [
                    'product_id' => (int) $line->product_id,
                    'qty' => (string) $line->delivered_qty,
                    'free_qty' => (string) ($line->free_qty ?? '0'),
                ])->all(), Customer::query()->findOrFail($invoice->customer_id), $challan->warehouse);
            }

            $deposit = array_reduce(
                $vouchers,
                fn (string $sum, Voucher $v) => bcadd($sum, (string) $v->amount, 4),
                '0',
            );

            // ⓘ গোনা টাকাসহ — নইলে নগদে দেওয়া বিক্রয়ও চালানের সীমায় আটকাত
            // ⭐ গেট পাসে মাল বেরোনো — সইয়ের পরেও একই নিয়ম, বাছাটা পর্দার ছবিতে ([[issuesAtGate()]])
            $atGate = $this->issuesAtGate((array) ($invoice->counter_screen['fields'] ?? []));

            // ⓘ দুই দিকেই — উপরের একই কারণে
            $challan->update(['issue_at_gate' => $atGate]);

            // ⛔ D1: উৎসের DO-র টাকা দেয়ালে আর গোনা নয় — এই চালানই এখন সেই টাকা ([[CreditExposure::forSourceDeliveryOrder()]])
            $challan = CreditExposure::forSourceDeliveryOrder(
                $source instanceof \App\Modules\Sales\Models\DeliveryOrder ? (int) $source->getKey() : null,
                fn () => $this->challans->confirm($challan->fresh(['lines']), $deposit, DeliveryOrderStock::reservationsOf($source)), // ⓘ গ১১: DO-র নিজের আটকানো এই বিক্রিরই
            );

            if (! $atGate) {
                $this->moveFreeStock($challan->fresh(['lines.product', 'giftLines.product']), $challan->warehouse);
                // ⛔ D1: বিল পাকা করার দেয়ালেও উৎসের DO নিজেকে গোনে না
                $invoice = CreditExposure::forSourceDeliveryOrder(
                    $source instanceof \App\Modules\Sales\Models\DeliveryOrder ? (int) $source->getKey() : null,
                    fn () => $this->invoices->confirm($invoice->fresh(['lines']), $deposit),
                );
            }

            // ⭐ ধাপ চ — সইয়ের পরে পাকা হলেও উৎস একই লেনদেনে "বিল হয়েছে" ([[settleSource()]])
            if ($source !== null && $counted !== null) {
                $this->settleSource($source, $counted, $challan, $invoice);
            }

            // ⓘ পাকা হলে আর "রাখা খসড়া" নয় — চিহ্ন থেকে গেলে ভবিষ্যতের কোনো তালিকা এটাকে খোলা খসড়া ভাবত
            if ($invoice->counter_draft !== null) {
                $invoice->update(['counter_draft' => null]);
            }

            // ⓘ চেক হলে রেজিস্টারেও — আগে এই পথের চেক রেজিস্টারে উঠতই না
            foreach ($vouchers as $voucher) {
                $this->postCounterVoucher($voucher->fresh());
            }

            // ⭐ সইয়ের পরে পাকা হলেও "এখনই নিয়ে যাবেন" — বাছাটা পর্দার ছবিতে ছিল ([[handOverIfTakenNow()]])
            $this->handOverIfTakenNow($challan, (array) ($invoice->counter_screen['fields'] ?? []), Customer::query()->find($invoice->customer_id));

            return $invoice->fresh(['lines']);
        });
    }

    /**
     * ⭐ "এখনই নিয়ে যাবেন" (Cash Sale) — এক চাপে গেট পাস আর "পৌঁছেছে" (মালিক, ৪ অক্টোবর ২০২৬; D365/SAP কাউন্টারের ধাঁচ)।
     *
     * ⓘ মাল ক্রেতার হাতে, কাউন্টারেই — তাই ডেলিভারির তালিকায় অপেক্ষার কিছু নেই। "পৌঁছেছে"-তে সরাসরি যাওয়াটাই গেট পার হওয়া
     * ([[DeliveryStageService::move()]] — গেট পাস নিজে থেকে, একই লেনদেনে), গ্রহণকারী ক্রেতা নিজে।
     * ⚠️ কেবল `delivery_mode = take_now` স্পষ্ট পাঠানো হলে। মোড না পাঠালে (ফোন, পুরনো পথ) আজকের আচরণ — বিক্রি ডেলিভারির
     * তালিকায় অপেক্ষা করে; ⛔ নইলে ফোনের প্রতিটা বিক্রি হঠাৎ নিজে "পৌঁছেছে" হয়ে যেত। "পরে পাঠানো হবে" আর "পরে নিয়ে যাবেন"
     * অপেক্ষা করে — গেট পাস হয় মাল বেরোনোর দিন।
     *
     * @param  array<string, mixed>  $fields
     */
    /**
     * এই বিক্রি কি গেট পাসে মাল বের করবে — সুইচ চালু, আর মাল "এখনই" যাচ্ছে না (মালিক, ৪ অক্টোবর ২০২৬)।
     * ⓘ "এখনই নিয়ে যাবেন" (Cash Sale) এক চাপে সব — আজকের মতো। মোড না পাঠালে (ফোন, DO) গাড়িতে যাওয়া বিক্রিই ধরা।
     *
     * @param  array<string, mixed>  $fields
     */
    private function issuesAtGate(array $fields): bool
    {
        return (bool) $this->settings->get('sales.invoice_at_goods_issue', false)
            && ($fields['delivery_mode'] ?? null) !== 'take_now';
    }

    /** গেট পাসে ফ্রি আর উপহার বের করা — নিশ্চিতে যা আটকে রাখা হয়েছিল ([[GoodsIssue::issue()]]) */
    public function issueFreeAtGate(DeliveryChallan $challan): void
    {
        $this->moveFreeStock($challan->fresh(['lines.product', 'giftLines.product']), $challan->warehouse);
    }

    private function handOverIfTakenNow(DeliveryChallan $challan, array $fields, ?Customer $customer): void
    {
        if (($fields['delivery_mode'] ?? null) !== 'take_now') {
            return;
        }

        app(DeliveryStageService::class)->move($challan->fresh(), DeliveryStage::DELIVERED, [
            'receiver_name' => (string) ($customer?->name_bn ?: $customer?->name_en),
            'receiver_phone' => (string) ($customer?->phone ?? '') ?: null,
            'note' => __('sales::message.taken_now'),
        ]);
    }

    /**
     * কাউন্টারের একটা ডিপোজিট-সারি থেকে খসড়া রসিদ ভাউচার।
     *
     * ⓘ দুই পথ — সাথে সাথে ([[complete()]]) আর সইয়ের অপেক্ষায় ([[hold()]])
     * — একই ভাউচার বানায়; তফাত কেবল কখন পোস্ট হয়। ⚠️ তাই বানানোটা এক
     * জায়গায়, নাহলে একদিন দুই পথের ভাউচার দুই রকম হত।
     *
     * ⓘ চেক হলে টাকা ১১০৪ হাতে-চেক খাতে, নাহলে সারির খাতে, আর খাত না
     * বললে প্রধান টিলের নগদে — আগের আদায়ের কাগজের নিয়মই।
     *
     * @param  array<string, mixed>  $row
     */
    private function counterVoucher(
        array $row,
        Customer $customer,
        SalesInvoice $invoice,
        DeliveryChallan $challan,
        string $trxDate,
    ): Voucher {
        // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা, ভুল খাতে বা অর্ধেক জাবেদায় নয় ([[StandardChart::accountFor()]])
        $receivable = StandardChart::accountFor(StandardChart::RECEIVABLE);

        $moneyAccount = $this->moneyAccountOf($row);

        // ⛔ দ্বিতীয় দরজা — অন্য কোনো পথে সারি এলেও টাকার খাত ছাড়া ভাউচার নয় (নিরীক্ষা §১.১)
        if (($row['kind'] ?? null) !== 'cheque') {
            app(MoneyAccountRule::class)->assert($moneyAccount, false, 'deposits');
        }

        $narration = $row['narration'] ?? __('sales::message.direct_narration', [
            'no' => $challan->document_no,
        ]);

        return $this->vouchers->create(
            [
                'type' => Voucher::RECEIPT,
                'trx_date' => $trxDate,
                /*
                 * ⛔ কাউন্টারের রসিদ চালানের শাখায় — উপরের শাখা-বাছাই নয়। RCV-0143 / মালিক: *"কোনোভাবেই অন্য শাখায় নয়"*
                 * (ec, ১৯ অক্টোবর ২০২৬)। ⓘ আগে মাল A-র গুদাম থেকে, অথচ নগদ আর পাওনা-কমা B-তে বসত।
                 */
                'branch_id' => $challan->branch_id,
                'party_type' => 'customer',
                'party_id' => $customer->id,
                'instrument' => $row['instrument'] ?? null,
                'instrument_no' => $row['reference'] ?? null,
                'instrument_date' => $row['ref_date'] ?? null,
                'from_bank' => $row['bank_name'] ?? null,
                'narration' => $narration,

                /*
                 * ⭐ তিনটা ঘর কাউন্টারের জমাতেও — ২৫ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ এটাই শেষ জোড়। ⚠️ যাচাই ও সারি দুইটাতে নাম বসিয়েও
                 * এখানে ভুলে গেলে ঘরগুলো **ভাউচারে পৌঁছাত না**, আর
                 * ফর্ম দিব্যি ৩০২ দিত — ব্যর্থতাটা দেখা যেত কেবল
                 * খতিয়ানের সারিটা পড়লে।
                 */
                'moved_at' => $row['moved_at'] ?? null,
                'carried_by' => $row['carried_by'] ?? null,
                'note_counts' => $row['note_counts'] ?? null,
                ...($row['bank'] ?? []),
                'against_type' => SalesInvoice::drillSourceType(),
                'against_id' => $invoice->id,
                'origin' => Voucher::ORIGIN_COUNTER,
            ],
            $this->vouchers->twoLineEntry(
                Voucher::RECEIPT,
                (int) $receivable->id,
                $moneyAccount,
                (string) $row['amount'],
                $narration,

                // ⓘ ব্যাংকের চার্জ — রসিদ ফর্মের একই পথ ([[VoucherController::linesFrom()]])
                isset($row['bank']['charge_amount']) ? (string) $row['bank']['charge_amount'] : null,
            ),
        );
    }

    /**
     * কাউন্টারের ভাউচার খাতায় — আর চেক হলে রেজিস্টারে একটা সারি।
     *
     * ⓘ রেজিস্টারের সারি অ-পোস্টিং: টাকা ভাউচার বসিয়েছে (Dr ১১০৪ / Cr
     * গ্রাহক)। সারিটা চেকের **জীবন** রাখে — পাশ · ফেরত · PDC · একই চেক
     * দুইবার নয় — আর `voucher_id` দিয়ে বাঁধা, যাতে ফেরত এলে ঠিক এই
     * ভাউচারটাই বাতিল হয় ([[ChequeService::bounce()]])।
     *
     * ⚠️ রেজিস্টারে ওঠে **পোস্টের সময়**, খসড়ায় নয় — সই না পাওয়া
     * ডিপোজিটের চেক রেজিস্টারে "হাতে আছে" বলে বসে থাকত।
     */
    private function postCounterVoucher(Voucher $voucher): Voucher
    {
        $voucher = $this->vouchers->post($voucher);
        $voucher->loadMissing('lines.account');

        $isCheque = $voucher->lines->contains(
            fn ($line) => $line->account?->code === StandardChart::CHEQUES_IN_HAND
                && bccomp((string) $line->debit, '0', 4) > 0,
        );

        if ($isCheque) {
            $this->cheques->record([
                'voucher_id' => $voucher->id,
                'party_type' => 'customer',
                'party_id' => $voucher->party_id,
                'cheque_no' => $voucher->instrument_no,
                'cheque_date' => $voucher->instrument_date?->toDateString(),
                'bank_name' => $voucher->from_bank,
                'amount' => (string) $voucher->amount,
                'received_on' => $voucher->trx_date?->toDateString(),
                'narration' => $voucher->narration,
            ]);
        }

        return $voucher;
    }

    /**
     * এই বিলের কাউন্টারের খসড়া ডিপোজিটগুলো।
     *
     * @return list<Voucher>
     */
    public function counterVouchers(SalesInvoice $invoice): array
    {
        // ⓘ প্রশ্নটা এক জায়গায় — [[SalesInvoice::heldCounterDeposits()]]
        return $invoice->heldCounterDeposits()->orderBy('id')->get()->all();
    }

    private function challanLines(array $lines): array
    {
        return array_values(array_map(fn (array $line) => [
            'product_id' => (int) $line['product_id'],
            'delivered_qty' => (string) $line['qty'],
            'rate' => (string) $line['rate'],

            // প্যাকটা চালান পর্যন্ত যায়, আর সেখানেই একবার নামে
            'unit_id' => $line['unit_id'] ?? null,

            /*
             * ⭐ বিক্রেতার বাছা লট — ২৫ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ এখানে না বসালে বাছাইটা **নীরবে হারাত**: সেবা লট চাইত,
             * যাচাই করত, আর তারপর চালানে বসত লট ছাড়া। ⛔ মাল বেরোত FEFO
             * ধরে — অর্থাৎ সম্ভবত **অন্য লট থেকে** — আর কাগজে এক লট,
             * গুদামে আরেকটা।
             *
             * ⓘ লট ধরা নয় এমন পণ্যে `null`, আর সেটাই ঠিক।
             */
            'batch_id' => ($line['batch_id'] ?? '') === '' ? null : (int) $line['batch_id'],

            // ⭐ বিক্রয় আদেশের সারি — পর্দার `source_line_id`, না থাকলে একই পণ্যের প্রথম খোলা সারি ([[orderTie]])
            'sales_order_line_id' => $this->orderLineFor($line),
        ], $lines));
    }

    /**
     * কাউন্টারের এক সারি আদেশের কোন সারি — পর্দা যা বলে, নাহলে একই পণ্যের প্রথম খোলা সারি; আদেশ না থাকলে `null`।
     *
     * @param  array<string, mixed>  $line
     */
    private function orderLineFor(array $line): ?int
    {
        if ($this->orderTie === null) {
            return null;
        }

        $sid = (int) ($line['source_line_id'] ?? 0);

        if ($sid > 0) {
            return $sid;
        }

        foreach ($this->orderTie['lines'] as $row) {
            if ((int) $row['product_id'] === (int) $line['product_id']) {
                return (int) $row['source_line_id'];
            }
        }

        return null;
    }

    /**
     * চালানের লাইন থেকে বিলের লাইন।
     *
     * প্রতিটা বিলের লাইন তার চালানের লাইনের সাথে বাঁধা — নাহলে "মাল গেছে,
     * বিল হয়নি" রিপোর্টটা এই বিক্রিগুলোকে চিরকাল বাকি দেখাত।
     *
     * ফ্রি পরিমাণ বিলে যায় না: ওটার দাম নেই, আর দামহীন সারি বিলে থাকলে
     * গ্রাহক ভাবতেন তার থেকে টাকা নেওয়া হয়েছে।
     *
     * @return list<array<string, mixed>>
     */
    private function invoiceLines(DeliveryChallan $challan, array $data): array
    {
        // ⭐ কাউন্টারের ভ্যাট বাছাই বিলেও — পর্দার একই হার ([[CounterVat]], Sales অডিট ১০ অক্টোবর ২০২৬)
        $vat = CounterVat::rule($data);

        return $challan->lines->map(fn ($line) => array_filter([
            'product_id' => $line->product_id,
            'delivery_challan_line_id' => $line->id,
            'qty' => (string) $line->delivered_qty,
            'rate' => (string) $line->rate,
            'discount' => $this->lineDiscount($line),

            /*
             * প্যাকটা চালান থেকে বিলে যায়, কিন্তু হিসাব আর হয় না।
             *
             * unit_id পাঠালে বিলে দ্বিতীয়বার ভাগ হত — ২ বাক্স ২০০ পিস
             * না হয়ে ২ পিস। তাই কেবল লেখা দুইটা ঘরই যায়, যাতে ক্রেতার
             * হাতের বিলে "২ বাক্স" ছাপা থাকে।
             */
            'entered_qty' => $line->entered_qty,
            'entered_unit_id' => $line->entered_unit_id,
            'vat_rule' => $vat,
        ], fn ($value, $key) => $key !== 'vat_rule' || $value !== null, ARRAY_FILTER_USE_BOTH))->values()->all();
    }

    /** শতাংশ থেকে টাকা — লাইনের ছাড় নমুনায় শতাংশে বসানো হয়। */
    private function lineDiscount(object $line): string
    {
        $percent = (string) ($line->discount_percent ?? '0');

        if (bccomp($percent, '0', 4) <= 0) {
            return '0';
        }

        $base = bcmul((string) $line->delivered_qty, (string) $line->rate, 4);

        return bcdiv(bcmul($base, $percent, 4), '100', 4);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function stampExtras(DeliveryChallan $challan, array $data, array $lines): void
    {
        $challan->update([
            'do_no' => $data['do_no'] ?? null,
            'discount_amount' => $this->money($data['discount_amount'] ?? '0'),
            'discount_reason' => $this->discountReason($data),
            'expense_amount' => $this->money($data['expense_amount'] ?? '0'),
            /*
             * ⚠️ রাউন্ডিং `money()` দিয়ে নয় — ওটা ঋণাত্মক প্রত্যাখ্যান করে।
             *
             * বাকি সব ঘরে ঋণাত্মক মানে ভুল: ঋণাত্মক ছাড়, ঋণাত্মক খরচ বা
             * ঋণাত্মক জমার কোনো মানে নেই। **রাউন্ডিংই একমাত্র ব্যতিক্রম** —
             * ওটার কাজই দুই দিকে পয়সা মেলানো।
             *
             * সীমাটা কন্ট্রোলারে দেখা হয় (কন্ট্রোল প্যানেলের সেটিং থেকে),
             * তাই এখানে কেবল সংখ্যাটা নেওয়া।
             */
            'rounding_amount' => $this->signedMoney($data['rounding_amount'] ?? '0'),
            'deposit_amount' => $this->depositTotal($data),
            'credit_period_days' => $data['credit_period_days'] ?? null,

            /*
             * ⛐ ধরনটাও খাতায় — কেবল তারিখ আর দিনসংখ্যা নয়।
             *
             * ⚠️ দিনসংখ্যাটা ধরনটা বলে না: নগদ আর COD — দুইটাই
             * শূন্য দিন, অথচ একটায় টাকা ড্রয়ারে আর আরেকটায় ভ্যানে।
             * ℹ একইভাবে ৫ তারিখে "মাস শেষ" আর "২৫ দিনের বাকি" —
             * খাতায় হুবহু এক, ব্যবসায় আলাদা।
             *
             * ⭐ ক্রয়ের কাগজে এই কলামটা ১ সেপ্টেম্বর থেকেই আছে;
             * বিক্রয়ে বসল ৫ সেপ্টেম্বর, মালিকের নির্দেশে।
             */
            'payment_term' => ($data['payment_term'] ?? '') !== ''
                ? (string) $data['payment_term']
                : null,

            /*
             * ছয়টা বোতামের ঘরগুলো — ২৯ আগস্ট ২০২৬।
             *
             * ── কেন `?: null`, `?? null` নয় ──────────────────────────
             * ফর্ম খালি ঘরও পাঠায়, খালি স্ট্রিং হিসেবে। `??` কেবল
             * অনুপস্থিত হলে ধরত, তাই ডাটাবেজে খালি স্ট্রিং বসত — আর
             * তখন "লেখা হয়নি" আর "ফাঁকা লেখা হয়েছে" আলাদা করা যেত না।
             */
            'expense_narration' => ($data['expense_narration'] ?? '') ?: null,
            /*
             * ⓘ দুইটাই রাখা হয়, আর দুইটার কাজ আলাদা।
             *
             * `carrier_id` থাকলে ভাড়াটা **তার খাতায় পাওনা** হয়ে জমে —
             * মাস শেষে মেটানোর জন্য। না থাকলে (একবারের ভাড়ার গাড়ি) নামটাই
             * কাগজে থাকে, আর ভাড়া সাধারণ প্রদেয়তে যায়।
             *
             * ⚠️ নামটা মুছে ফেলা হয় না পক্ষ বাছলেও — কাগজে কী ছাপা হয়েছিল
             * সেটা কাগজেরই কথা, আর পক্ষের নাম পরে বদলাতে পারে।
             */
            'carrier_id' => ($data['carrier_id'] ?? '') ?: null,
            'carrier_name' => ($data['carrier_name'] ?? '') ?: null,
            // ⓘ তালিকার বাহকে নম্বর পক্ষের সারিতে — হাতে লেখা নামেরটাই চালানে (মালিক, ৭ নভেম্বর ২০২৬)
            'carrier_phone' => ($data['carrier_id'] ?? '') ? null : ((trim((string) ($data['carrier_phone'] ?? '')) ?: null)),
            /*
             * ⓘ "পরিবহন লাগবে না (ক্রেতার নিজের)" — ধাপ ৫ ([[TransportRule]])। ⚠️ এখানে, চালানের
             * মাথায় নয়: `DeliveryChallanService::create()` ঘর হাতে বাছে, আর মাথায় দিলে টিকটা
             * চুপচাপ হারাত। খসড়াতেও বসে, যাতে পরে পাকা করার দরজা ([[finishHeld()]]) জানে।
             */
            'own_transport' => ($data['own_transport'] ?? '') === '1',
            'transport_cost' => ($data['transport_cost'] ?? '') !== ''
                ? $this->money($data['transport_cost'])
                : null,
            'ship_to' => ($data['ship_to'] ?? '') ?: null,
            'ship_date' => ($data['ship_date'] ?? '') ?: null,

            // ⭐ মাল কীভাবে যাবে · গাড়ি কার · ভাড়া কে দেবে (মালিক, ৪ অক্টোবর ২০২৬) — খালি মানে আজকের আচরণ
            'delivery_mode' => ($data['delivery_mode'] ?? '') ?: null,
            'vehicle_owner' => ($data['vehicle_owner'] ?? '') ?: null,
            'fare_paid_by' => ($data['fare_paid_by'] ?? '') ?: null,

            /*
             * জমার ধরন কেবল টাকা এলেই লেখা হয়।
             *
             * বাছাইয়ের ঘরটার ডিফল্ট "নগদ", তাই টাকা না নিয়েও প্রতিটা
             * চালানে "নগদ" বসে যেত — আর রিপোর্টে হাজারটা শূন্য টাকার
             * নগদ জমা দেখা যেত।
             */
            /*
             * ⚠️ একাধিক জমা এলে চালানের গায়ে একটাই ধরন লেখা যায় না।
             *
             * ঘর দুইটা রয়ে গেছে পুরনো পথের জন্য, কিন্তু **সত্যটা এখন
             * আদায়ের কাগজগুলোতে** — প্রতিটার নিজের উপায়, নিজের খাত,
             * নিজের রেফারেন্স। একটা বিলে নগদ ৫,০০০ আর বিকাশ ১০,০০০ এলে
             * এখানে "নগদ" লিখলে সেটা অর্ধেক মিথ্যা হত।
             */
            'deposit_method' => bccomp($this->depositTotal($data), '0', 4) > 0
                ? (($data['deposit_method'] ?? '') ?: null)
                : null,
            'deposit_ref' => ($data['deposit_ref'] ?? '') ?: null,
        ]);

        /*
         * ⭐ ভাড়া কোন খাত থেকে, কে দিলেন — মালিক, ৭ অক্টোবর ২০২৬ ([[FarePayment]])। ⓘ পর্দা ঘরগুলো পাঠালে নতুন নিয়ম:
         * চালান পাকা হলে পূর্ণাঙ্গ খরচ ভাউচার (বা পরে দিলে বাহকের দেনা), Main Counter আর নিজে থেকে নয়।
         *
         * ⛔ পুরনো পথ নতুন বিক্রিতে বন্ধ — মালিক, ৭ অক্টোবর ২০২৬: *"যা-ই করো, সব জায়গায় একই রকম"* (fe-র ক্রম: ফোনের পরে)।
         * ⓘ ঘর না পাঠালে (পুরনো ফোনের অ্যাপ) আর ভাড়া আমাদের, বাহকও নেই — আগে চালান পাকা হলে টাকা প্রধান টিল থেকে নিজে
         * থেকে কাটত। এখন বিক্রিটাই এখানে থামে, কারণসহ: "কোন খাত থেকে দিলেন, বাছুন"। ⓘ বিক্রি তৈরির দরজায়, পাকা করার
         * জায়গায় নয় — আগে বানানো খসড়া (সইয়ের অপেক্ষায় থাকা কাউন্টারের বিক্রিও) শেষ হতে আটকায় না, পুরনো কাগজের সম্পাদনাও
         * নয়। ⓘ বাহক থাকলে পুরনো পথ বাহকের নামে ২১১৬-এ দেনা — সিদ্ধান্ত খ-এর সাথে মেলে, তাই চলে।
         */
        // ⭐ আমাদের বা ভাড়ার গাড়ি, ভাড়া আমরা দেব — অঙ্ক বাধ্যতামূলক (মালিক, ৭ নভেম্বর ২০২৬, নমুনা "ok"; [[FarePayment::owesAnAmount()]])
        if (app(FarePayment::class)->owesAnAmount($challan->fresh())) {
            throw ValidationException::withMessages(['transport_cost' => __('sales::fare.needs_amount_vehicle')]);
        }

        if (array_key_exists('fare_when', $data) || array_key_exists('fare_account_id', $data)) {
            app(FarePayment::class)->stamp($challan->fresh(), $data);
        } elseif (app(FarePayment::class)->isOurs($challan->fresh()) && $challan->fresh()->carrier_id === null) {
            throw ValidationException::withMessages(['fare_account_id' => __('sales::fare.needs_account')]);
        }

        // ⭐ লোডিং — কাউন্টারও পাঠায় (মালিক, ১৮ নভেম্বর ২০২৬; [[ChallanLoading]]); সুইচ চালু থাকলে চালান পাকার আগে বাধ্যতামূলক
        app(ChallanLoading::class)->stamp($challan->fresh(), $data);

        // ফ্রি পরিমাণ ও লাইনের ছাড় — ক্রম ধরে, কারণ লাইনগুলো ওই ক্রমেই বসেছে
        foreach ($challan->lines()->orderBy('line_no')->get() as $index => $line) {
            $line->update([
                'free_qty' => $this->money($lines[$index]['free_qty'] ?? '0'),
                'discount_percent' => $this->money($lines[$index]['discount_percent'] ?? '0'),
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $gifts
     */
    private function writeGifts(DeliveryChallan $challan, array $gifts, Warehouse $warehouse): void
    {
        $lineNo = 0;

        foreach ($gifts as $gift) {
            $productId = (int) ($gift['product_id'] ?? 0);
            $qty = $this->money($gift['qty'] ?? '0');

            if ($productId <= 0 || bccomp($qty, '0', 4) <= 0) {
                continue;
            }

            $product = Product::query()->find($productId);

            if ($product === null) {
                throw ValidationException::withMessages(['gifts' => __('sales::validation.unknown_product')]);
            }

            // উপহারও প্যাকে যায় — "১ বাক্স ফ্রি"
            $pack = $this->packed($product, $qty, $gift['unit_id'] ?? null);

            DeliveryChallanGiftLine::create([
                'delivery_challan_id' => $challan->id,
                'product_id' => $productId,
                'against_product_id' => ($gift['against_product_id'] ?? null) ?: null,
                'qty' => $pack['qty'],
                'entered_qty' => $pack['entered_qty'],
                'entered_unit_id' => $pack['entered_unit_id'],
                'remarks' => $gift['remarks'] ?? __('sales::message.not_for_sales'),
                'line_no' => ++$lineNo,
            ]);
        }
    }

    /**
     * ফ্রি পরিমাণ ও উপহার ফ্রি ভাণ্ডার থেকে বের করা।
     *
     * চালান নিশ্চিত হওয়ার পরে, কারণ ওই মুহূর্তেই বিক্রির মালটা বেরোয় —
     * ফ্রিটা তার সাথেই যেতে হবে, নাহলে একই গাড়িতে যাওয়া মালের অর্ধেক
     * আজকের খাতায় আর অর্ধেক কালকের খাতায় পড়ত।
     */
    /**
     * ফ্রি মাল অনুপাতের বেশি নয় — মালিকের নিয়ম, ২২ সেপ্টেম্বর ২০২৬।
     *
     * ── ⭐ নিয়মটা ───────────────────────────────────────────────────
     * *"ফ্রি কম দিতে পারবে কিন্তু কোন ভাবেই বেশি দিতে পারবে না।"*
     * ⓘ আর প্রাপ্যটা আসে **যে লটের মাল বেরোচ্ছে** তার অনুপাত থেকে
     * ([[FreeAllowance]])।
     *
     * ── ⚠️ কেন দেয়ালটা এখানে, পর্দায় নয় ────────────────────────────
     * পর্দার ঘরে সীমা বসানো সহজ, কিন্তু বিল এখানে আসতে পারে অন্য পথেও
     * — কাউন্টার, আদেশ থেকে, কিংবা কাল যোগ হওয়া কোনো পর্দা। ⛔ দেয়াল
     * পর্দায় থাকলে **প্রতিটা নতুন পথ একটা করে ফাঁক**।
     *
     * ⓘ পর্দা প্রাপ্যটা আগেই দেখাবে, যাতে কেউ ভুল করে সময় নষ্ট না
     * করেন — কিন্তু সেটা সৌজন্য, দেয়াল নয়।
     *
     * ── ⛔ আর ব্যতিক্রমের কোনো দরজা নেই ─────────────────────────────
     * মালিকের সিদ্ধান্ত: *"কোনো দরজা নেই"*। ⚠️ ম্যানেজারও বাড়াতে
     * পারবেন না। ⓘ একটা খোলা ঘর তিন মাসে অভ্যাস হয়ে যেত, আর তখন
     * নিয়মটা কাগজে থাকত, কাজে নয়।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    /**
     * ⭐ লট ধরা প্রতিটা সারি তার লট বলে, আর একই লট দুইবার নয়।
     *
     * ── ⓘ মালিকের সিদ্ধান্ত, ২৫ সেপ্টেম্বর ২০২৬ ─────────────────────
     * তাঁকে দুইটা বিকল্প দেওয়া হয়েছিল — না বাছলে FEFO চলবে, নাকি বাছা
     * বাধ্যতামূলক। ⚠️ আমি প্রথমটার সুপারিশ করেছিলাম; তিনি দ্বিতীয়টা
     * বেছেছেন।
     *
     * ── ⛔ দেয়ালটা এখানে, পর্দায় নয় ─────────────────────────────────
     * ⓘ পর্দাও আটকায়, কিন্তু সেটা সুবিধা — দেয়াল নয়। ⚠️ অন্য পথে আসা
     * বিল (API, পুরনো খসড়া, কালকের নতুন পর্দা) পর্দার পাহারা দেখে না।
     * ⛔ লট ছাড়া একটা সারি ঢুকে গেলে ফেরত বা রিকলের সুতোটা ছিঁড়ে
     * যেত, আর সেটা ধরা পড়ত কেবল রিকলের দিন।
     *
     * ── ⚠️ দুইটা আলাদা নিয়ম, দুইটা আলাদা বার্তা ────────────────────
     * ⓘ "লট বাছা হয়নি" আর "একই লট দুইবার" আলাদা ভুল, আর বিক্রেতার
     * করণীয়ও আলাদা। ⛔ এক বার্তায় মিশিয়ে দিলে তিনি বুঝতেন না লট
     * **বাছতে** হবে না **বদলাতে** হবে।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function assertEveryTrackedLineNamesItsLot(array $lines): void
    {
        $seen = [];

        foreach ($lines as $line) {
            $product = Product::query()->find($line['product_id'] ?? null);

            if ($product === null || ! $product->track_batch) {
                continue;
            }

            $batchId = (string) ($line['batch_id'] ?? '');

            if ($batchId === '') {
                throw ValidationException::withMessages([
                    'lines' => __('sales::validation.lot_must_be_chosen_for', [
                        'product' => $product->name(),
                    ]),
                ]);
            }

            /*
             * ⓘ চাবিটা পণ্য **আর** লট মিলিয়ে — ⚠️ কেবল লট ধরলে দুইটা
             * আলাদা পণ্যের লট কখনো মিলত না (লট পণ্যের নিজের), তাই
             * পাহারাটা কিছুই ধরত না; আর কেবল পণ্য ধরলে **আলাদা লটের
             * দুইটা সারিও** আটকে যেত — অথচ সেটাই মালিকের চাওয়া।
             */
            $key = $product->id.':'.$batchId;

            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'lines' => __('sales::validation.lot_twice_in_one_bill', [
                        'product' => $product->name(),
                    ]),
                ]);
            }

            $seen[$key] = true;

            /*
             * ⛔ মেয়াদ পেরোনো লট বাছা যায় না — ২৭ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ FEFO নিজে মেয়াদ পেরোনো লট বাদ দেয় ([[BatchAllocator]] `unexpired`)।
             * ⚠️ কিন্তু বাছা লট সরাসরি যায় ([[StockService::issue()]] `batch`) —
             * সেখানে কেবল পরিমাণ দেখা হয়, মেয়াদ নয়। ফ্রি মালও এখন বাছা লট
             * থেকে বেরোয় ([[giveAway()]] `chosen`), তাই ফাঁকটা দুই দিকেই খুলত:
             * পচা মাল বিক্রি, আর পচা মাল "ফ্রি"। ⓘ পর্দা মেয়াদি লট দেখায় না,
             * তবে পর্দা দেয়াল নয় — হাতে বানানো অনুরোধ বা পুরনো ট্যাব আসে।
             * ⭐ ধরা পড়েছে [[FreeGoodsCarryLotsTest]]-এর মেয়াদের দাবিতে।
             */
            $lot = $this->chosenLot($product, $batchId);

            if ($lot !== null && $lot->hasExpired(now())) {
                throw ValidationException::withMessages([
                    'lines' => __('sales::validation.lot_expired_for', [
                        'product' => $product->name(),
                        'lot' => $lot->batch_no,
                    ]),
                ]);
            }
        }
    }

    private function assertFreeStaysWithinTheRatio(array $lines, Warehouse $warehouse): void
    {
        /*
         * ⭐ সুইচ বন্ধ (আন্তর্জাতিক মান) — ফ্রি কেনার লটের অনুপাতে বাঁধা নয় (মালিক, ৪ অক্টোবর ২০২৬, সংস্করণ ২)।
         * ⓘ ফ্রি-ভাণ্ডারের সীমা তবু খাটে — মাল বের করার সময় ([[giveAway()]]), যতটা আছে তার বেশি নয়।
         */
        if (! (bool) $this->settings->get('sales.free_by_lot_ratio', true)) {
            return;
        }

        // ⭐ ফ্রি-ভাণ্ডারের বাইরেও ফ্রি চালু (মালিক, ৪ অক্টোবর ২০২৬) — অনুপাত তখন কেবল পরামর্শ; বাড়তিটা লটের মাল থেকে ([[giveAway()]])
        if ((bool) $this->settings->get('sales.free_beyond_pool', false)) {
            return;
        }

        $allowance = app(FreeAllowance::class);

        foreach ($lines as $line) {
            $free = (string) ($line['free_qty'] ?? '0');

            if (bccomp($free, '0', 4) <= 0) {
                continue;
            }

            $product = Product::query()->find($line['product_id'] ?? null);

            if ($product === null) {
                continue;
            }

            /*
             * ⭐ লট বাছা থাকলে **তারই** অনুপাত — পর্দার প্রশ্নের হুবহু যমজ
             * ([[DirectSaleController::freeAllowed()]] `onLot()`)।
             *
             * ⛔ আগে এখানে সবসময় `on()` — FEFO ধরে প্রথম লটের অনুপাত। ⚠️ লট
             * দুইটার অনুপাত আলাদা হলে পর্দা বলত ৪, দেয়াল থামাত ২-এ (abos-79
             * হাতে গুনে ধরেছেন: লট B ৫০+১০, ২০ বেচলে ৪; FEFO-র লট A ১০০+১০ বলত ২)।
             * ⓘ মালও বেরোয় ঐ লট থেকেই ([[moveFreeStock()]]), তাই প্রাপ্যও তার।
             */
            $lot = $this->chosenLot($product, $line['batch_id'] ?? null);

            $may = $lot !== null
                ? $allowance->onLot($lot, (string) ($line['qty'] ?? '0'))['allowed']
                : $allowance->on($product, $warehouse, (string) ($line['qty'] ?? '0'));

            if (bccomp($free, $may, 4) <= 0) {
                continue;
            }

            throw ValidationException::withMessages([
                'lines' => __('sales::validation.free_beyond_ratio', [
                    'product' => $product->name(),
                    'free' => rtrim(rtrim($free, '0'), '.'),
                    'allowed' => rtrim(rtrim($may, '0'), '.'),
                ]),
            ]);
        }
    }

    private function moveFreeStock(DeliveryChallan $challan, Warehouse $warehouse): void
    {
        foreach ($challan->lines as $line) {
            $free = (string) $line->free_qty;

            if (bccomp($free, '0', 4) <= 0) {
                continue;
            }

            $this->giveAway(
                $challan,
                $warehouse,
                $line->product,
                $free,
                DeliveryChallan::STOCK_SOURCE.':free',
                /*
                 * ⭐ সারির বাছা লট — ফ্রি মালও ঐ লট থেকে। মালিকের নিয়ম: *"যে
                 * স্লট যেভাবে কেনা, সেইভাবে যাবে"*। ⛔ আগে FEFO: কাগজে লট B,
                 * অথচ ফ্রি কার্টন বেরোত লট A থেকে — আর লট A-র রিকলে এমন
                 * গ্রাহকের নাম আসত যিনি ঐ লটের কিছুই পাননি। ⓘ উপহারের কোনো
                 * বাছা লট নেই, তাই সেখানে FEFO-ই থাকে।
                 */
                chosen: $this->chosenLot($line->product, $line->batch_id),
            );
        }

        foreach ($challan->giftLines as $gift) {
            $this->giveAway(
                $challan,
                $warehouse,
                $gift->product,
                (string) $gift->qty,
                DeliveryChallan::STOCK_SOURCE.':gift',
                $gift->remarks,
            );
        }

        // ⓘ নিজের মাল থেকে দেওয়া ফ্রির খরচ — একই লেনদেনে, একবারে ([[giveFromStock()]])
        $this->bookFreeFromStock($challan);
    }

    /**
     * ফ্রি ভাণ্ডার থেকে মাল বের করা — লট ধরা হলে লট বেছে।
     *
     * ── কেন ফ্রি মালেও লট ─────────────────────────────────────────────
     * আগে এটা সরাসরি `move()` ডাকত, লট ছাড়া। ফলে দুইটা জিনিস ঘটত:
     *
     *   ১. **মেয়াদোত্তীর্ণ মাল ফ্রি হয়ে বেরিয়ে যেত।** বিক্রির লাইনে
     *      মেয়াদ আটকাত, ফ্রি-র লাইনে আটকাত না — অথচ কার্টনটা একই।
     *   ২. **রিকলে ওই ক্রেতারা বাদ পড়তেন।** "এই ব্যাচ কার কাছে গেছে"
     *      প্রশ্নের উত্তরে ফ্রি ও উপহারে যাওয়া অংশটা থাকত না, আর
     *      তালিকাটা দেখে মনে হত সবাই ধরা পড়েছে।
     *
     * লট ধরা নয় এমন পণ্যে (চাল, সাবান) আগের মতোই একটা সারি — বরাদ্দের
     * কিছু নেই, বাছারও কিছু নেই।
     */
    private function giveAway(
        DeliveryChallan $challan,
        Warehouse $warehouse,
        Product $product,
        string $qty,
        string $sourceType,
        ?string $narration = null,
        ?Batch $chosen = null,
    ): void {
        /*
         * ⭐ ফ্রি-ভাণ্ডারের বাইরেও ফ্রি — মালিক, ৪ অক্টোবর ২০২৬: *"lote free thakle auto bosbe, na thakle free dite parbe"*
         * (সুইচ `sales.free_beyond_pool`, ডিফল্ট বন্ধ)। ⓘ চালু থাকলে ভাণ্ডারে যতটা আছে ততটা আগের পথে, বাকিটা ঐ লটের নিজের
         * মাল থেকে ([[giveFromStock()]]) — লটের তালা আর "লটে যা আছে তার বেশি নয়" সীমা সেখানেও খাটে।
         */
        if ((bool) $this->settings->get('sales.free_beyond_pool', false)) {
            $pool = $chosen !== null
                ? $this->batches->lockedFreeBalance($chosen, $warehouse)
                : $this->stock->freeAvailableQty($product, $warehouse);
            $fromPool = bccomp($pool, $qty, 4) >= 0 ? $qty : (bccomp($pool, '0', 4) > 0 ? $pool : '0');
            $extra = bcsub($qty, $fromPool, 4);

            if (bccomp($extra, '0', 4) > 0) {
                if (bccomp($fromPool, '0', 4) > 0) {
                    $this->giveFromPool($challan, $warehouse, $product, $fromPool, $sourceType, $narration, $chosen);
                }

                $this->giveFromStock($challan, $warehouse, $product, $extra, $sourceType, $narration, $chosen);

                return;
            }
        }

        $this->giveFromPool($challan, $warehouse, $product, $qty, $sourceType, $narration, $chosen);
    }

    /** @var array<string, string> উৎস-নাম ধরে নিজের মাল থেকে দেওয়া ফ্রির খরচ — শেষে একবারে খাতায় ([[bookFreeFromStock()]]) */
    private array $freeFromStockCost = [];

    /**
     * ফ্রির বাড়তিটা লটের নিজের মাল (তাক) থেকে — একই উৎস-নামে, তাই চালান বাতিল বা সম্পাদনায় আগের পথেই ফেরে।
     *
     * ⓘ খরচ কেবল খরচের স্তর থেকে, বিক্রির একই FIFO-তে; স্তরে না কুলালে থামে, `no_cost_layer` বার্তায় (fe-র সিদ্ধান্ত (গ),
     * ১৩ অক্টোবর ২০২৬; [[GiftIssuer::bookTheCost()]]-এর একই নিয়ম) — মজুদের খাত আর স্তর সবসময় সমান।
     * খাতায় Dr প্রচারের খরচ / Cr মজুদ — ফ্রি আয় নয়, খরচ (IFRS ১৫)।
     */
    private function giveFromStock(
        DeliveryChallan $challan,
        Warehouse $warehouse,
        Product $product,
        string $qty,
        string $sourceType,
        ?string $narration,
        ?Batch $chosen,
    ): void {
        $this->stock->issue(
            product: $product,
            warehouse: $warehouse,
            sourceType: $sourceType,
            sourceId: (int) $challan->id,
            qty: $qty,
            date: $challan->trx_date,
            documentNo: $challan->document_no,
            narration: $narration,
            batch: $chosen,
        );

        $layers = app(\App\Modules\Inventory\Services\CostLayerService::class);

        // ⓘ কেবল স্তর থেকে, FIFO-তে; ঘাটতি থাকলে থামে (fe-র সিদ্ধান্ত (গ), ১৩ অক্টোবর ২০২৬; [[CostLayerService::issueOrPrice()]])
        $cost = $layers->issueOrPrice(
            product: $product,
            qty: $qty,
            sourceType: $sourceType,
            sourceId: (int) $challan->id,
            documentNo: $challan->document_no,
            date: $challan->trx_date,
            batch: $chosen,
        );

        $this->freeFromStockCost[$sourceType] = bcadd($this->freeFromStockCost[$sourceType] ?? '0', $cost, 4);
    }

    /** নিজের মাল থেকে দেওয়া ফ্রির খরচ খাতায় — উৎস-নাম ধরে একবার, Dr প্রচারের খরচ / Cr মজুদ */
    private function bookFreeFromStock(DeliveryChallan $challan): void
    {
        foreach ($this->freeFromStockCost as $sourceType => $cost) {
            if (bccomp($cost, '0', 4) <= 0) {
                continue;
            }

            app(\App\Core\Engines\Posting\PostingEngine::class)->post(
                sourceType: $sourceType,
                sourceId: (int) $challan->id,
                trxDate: $challan->trx_date,
                // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা, ভুল খাতে বা অর্ধেক জাবেদায় নয় ([[StandardChart::accountFor()]])
                lines: [
                    ['account_id' => (int) StandardChart::accountFor(StandardChart::PROMOTION_EXPENSE)->id, 'debit' => $cost,
                        'narration' => __('sales::message.free_from_own_stock', ['no' => $challan->document_no])],
                    ['account_id' => (int) StandardChart::accountFor(StandardChart::INVENTORY)->id, 'credit' => $cost,
                        'narration' => __('sales::message.free_from_own_stock', ['no' => $challan->document_no])],
                ],
                documentNo: $challan->document_no,
                branchId: $challan->branch_id,
            );
        }

        $this->freeFromStockCost = [];
    }

    private function giveFromPool(
        DeliveryChallan $challan,
        Warehouse $warehouse,
        Product $product,
        string $qty,
        string $sourceType,
        ?string $narration = null,
        ?Batch $chosen = null,
    ): void {
        $out = bcmul($qty, '-1', 4);

        /*
         * ⓘ বাছা লট — কেবল ঐ লটের ফ্রি ভাণ্ডার। ⚠️ কম পড়লে থামে, অন্য লট
         * দিয়ে পূরণ করে না: ⛔ পূরণ করলে কাগজের লট আর গুদামের লট আবার
         * আলাদা হত — ঠিক যে ভুলটা সারানো হলো।
         */
        if ($chosen !== null) {
            $have = $this->batches->lockedFreeBalance($chosen, $warehouse); // ⓘ গ১৩: তালাসহ — দুই কাউন্টার একই শেষ ফ্রি কার্টন দিত

            if (bccomp($have, $qty, 4) < 0) {
                throw ValidationException::withMessages([
                    'lines' => __('inventory::validation.free_batch_short', [
                        'product' => $product->name(),
                        'short' => rtrim(rtrim(bcsub($qty, $have, 4), '0'), '.'),
                    ]),
                ]);
            }

            $this->stock->move(
                product: $product,
                warehouse: $warehouse,
                sourceType: $sourceType,
                sourceId: $challan->id,
                date: $challan->trx_date,
                documentNo: $challan->document_no,
                narration: $narration,
                free: $out,
                batch: $chosen,
            );

            return;
        }

        if (! $product->track_batch) {
            $this->stock->move(
                product: $product,
                warehouse: $warehouse,
                sourceType: $sourceType,
                sourceId: $challan->id,
                date: $challan->trx_date,
                documentNo: $challan->document_no,
                narration: $narration,
                free: $out,
            );

            return;
        }

        foreach ($this->batches->allocateFree($product, $warehouse, $qty) as $slice) {
            $this->stock->move(
                product: $product,
                warehouse: $warehouse,
                sourceType: $sourceType,
                sourceId: $challan->id,
                date: $challan->trx_date,
                documentNo: $challan->document_no,
                narration: $narration,
                free: bcmul($slice['qty'], '-1', 4),
                batch: $slice['batch'],
            );
        }
    }

    /**
     * বিলের ছাড় আর রাউন্ডিং — পর্দা যা নিল, বিলেও তাই।
     *
     * ⛔ আগে দুইটাই কেবল চালানে বসত ([[stampExtras()]]), বিলে নয় — পর্দা নিত
     * ১,২০০, বিল বলত ১,২৪২ (পাঁচ-মিলের পরীক্ষা, ২৭ সেপ্টেম্বর ২০২৬)। ⓘ এক
     * জায়গায়, কারণ দুইটা পথ (পাকা আর খসড়া) একই বিল বানায় — ⚠️ একটায়
     * ভুলে গেলে রাখা খসড়া পাকা করার দিন মোট বদলে যেত।
     *
     * ⚠️ খরচ (`expense_amount`) এখানে নেই, ইচ্ছাকৃত: সেটা গ্রাহকের বিলে যাবে
     * কি না মালিকের সিদ্ধান্তের অপেক্ষায়।
     *
     * ⭐ বিলে যোগ করা গাড়িভাড়াও এখানে — "Prepaid & Add" (মালিক, ৪ অক্টোবর ২০২৬): আমরা চালককে দিই, তারপর ক্রেতার
     * বিলে আলাদা লাইনে। ⓘ কেবল `fare_paid_by = us_add_to_bill` হলে; বাকি তিন রকমে বিলে ভাড়া নেই।
     *
     * @param  array<string, mixed>  $data
     * @return array{bill_discount: string, discount_reason: ?string, rounding_amount: string, freight_charge: string}
     */
    private function billFigures(array $data): array
    {
        return [
            'bill_discount' => $this->money($data['discount_amount'] ?? '0'),
            'discount_reason' => $this->discountReason($data),
            // ⭐ ভ্যাটমুক্ত কেন, কোন কাগজে — কেবল বিলে, চালানে নয় ([[CounterVat::exemption()]])
            ...CounterVat::exemption($data),
            'rounding_amount' => $this->signedMoney($data['rounding_amount'] ?? '0'),
            'freight_charge' => ($data['fare_paid_by'] ?? null) === 'us_add_to_bill'
                ? $this->money($data['transport_cost'] ?? '0')
                : '0',
        ];
    }

    /**
     * ⭐ বিলের ছাড়ের কারণ (নতুন কাউন্টার, ২৮ নভেম্বর ২০২৬) — ছাড় থাকলে তবেই; ফাঁকা লেখা = নেই (null), ৩০০ অক্ষর পর্যন্ত।
     *
     * @param  array<string, mixed>  $data
     */
    private function discountReason(array $data): ?string
    {
        $reason = trim((string) ($data['discount_reason'] ?? ''));

        if ($reason === '' || bccomp($this->money($data['discount_amount'] ?? '0'), '0', 4) <= 0) {
            return null;
        }

        return mb_substr($reason, 0, 300);
    }

    /**
     * সারিতে বাছা লট — কেবল ঐ পণ্যের লট হলে, নাহলে `null`।
     *
     * ⓘ অনুপাতের দেয়াল ([[assertFreeStaysWithinTheRatio()]]) আর ফ্রি মালের
     * বেরোনো ([[moveFreeStock()]]) দুইটাই এটা পড়ে — ⛔ দুই জায়গায় আলাদা
     * লিখলে একদিন প্রাপ্য এক লটের আর মাল আরেক লটের হত।
     */
    private function chosenLot(Product $product, mixed $batchId): ?Batch
    {
        $id = (int) ($batchId ?? 0);

        if ($id <= 0 || ! $product->track_batch) {
            return null;
        }

        return Batch::query()->where('product_id', $product->id)->find($id);
    }

    /**
     * পরিশোধের তারিখ — গ্রাহকের নিজের মেয়াদ থেকে, যদি কেউ আলাদা না বলে।
     *
     * শূন্য আর "বলা হয়নি" এক নয়: শূন্য মানে আজই দিতে হবে, আর বলা না হলে
     * গ্রাহকের সাথে যা কথা আছে সেটাই।
     *
     * @param  array<string, mixed>  $data
     */
    /**
     * ⛔ যে পথেই আসুক (লেখা তারিখ, দিনের সংখ্যা, মাসের শেষ) — ফল গ্রাহকের বাকির দিনের ভিতরে (পূর্ণ নিরীক্ষা §৫, [[DueWithinTerms]])।
     * ⓘ সম্পাদনায় খসড়ার আগের তারিখ রাখা যায় ($kept)।
     *
     * ⓘ দ্বিতীয় স্তর, বাইরে থেকে দেখা যায় না (মিউট্যান্ট g27_2 বাঁচে, ইচ্ছা করে — fe, ২১ অক্টোবর ২০২৬): এখানে বাদ দিলেও
     * কোনো দরজা বিলের সেবার যাচাই এড়ায় না — প্রতিটা কাউন্টার-বিল [[SalesInvoiceService::create()]] বা [[SalesInvoiceService::update()]]
     * দিয়ে জন্মায়, আর দুইটাই একই গ্রাহকের দিন আর একই বার্তায় [[DueWithinTerms]] ডাকে। দেখা দরজা: ওয়েবের কাউন্টার
     * ([[DirectSaleController]] → complete), ফোনের কাউন্টার ([[DirectSaleApiController]] → complete), ধরা বিক্রি শেষ করা
     * ([[SalesInvoiceController]] → finishHeld), বিক্রি সম্পাদনা ([[SaleEditor]] → complete), আর ধরা/পার্ক করা বিল
     * (createForHeldCounterSale → create, updateForHeldCounterSale → update)। এই স্তর কেবল আগে থামায় — বিক্রি শুরুর আগেই।
     */
    private function dueOn(array $data, Customer $customer, ?string $kept = null): ?string
    {
        $due = $this->dueOnAsAsked($data, $customer);
        DueWithinTerms::check($due, Carbon::parse($data['trx_date'] ?? now()), (int) ($customer->credit_days ?? 0), $kept);

        return $due;
    }

    private function dueOnAsAsked(array $data, Customer $customer): ?string
    {
        /*
         * নির্দিষ্ট তারিখ লেখা থাকলে সেটাই — দিনের সংখ্যা নয়।
         *
         * ── কেন তারিখটা জেতে (৩ সেপ্টেম্বর ২০২৬) ──────────────────────
         * পর্দায় দুইটা ঘর: "কত দিন" আর "কোন তারিখে"। দুইটাই লেখা থাকতে
         * পারে, কারণ একটা লিখলে অন্যটা নিজে থেকে বসে যায়।
         *
         * সংঘর্ষে তারিখটা জেতে, কারণ **ওটাই মানুষটা যা বলেছিলেন**।
         * "১৫ তারিখে দেব" থেকে দিনের সংখ্যা বের করা যায়, কিন্তু ফেরত
         * এসে দিন থেকে তারিখ গুনলে ব্যাক-ডেটেড বিলে ভুল দিনে পড়ত।
         */
        $on = trim((string) ($data['due_on'] ?? ''));

        if ($on !== '') {
            return Carbon::parse($on)->toDateString();
        }

        /*
         * ── ⭐ ধরনটা দিনসংখ্যার আগে ────────────────────────
         *
         * ℹ `month_end` কোনো দিনসংখ্যায় বলা যায় না — ৫ তারিখে সেটা
         * ২৫ দিন, ২৮ তারিখে ২ দিন, আর ফেব্রুয়ারিতে আরও আলাদা।
         * ⛔ `addDays(30)` দিয়ে গুনলে ফেব্রুয়ারির বিল মার্চে গিয়ে পড়ত।
         *
         * ⭐ `endOfMonth()` গোনে **চালানের মাস ধরে**, আজকের মাস নয় —
         * পুরনো তারিখের বিল বসালে ঐ মাসেরই শেষ।
         */
        $from = Carbon::parse($data['trx_date'] ?? now());

        if (($data['payment_term'] ?? '') === 'month_end') {
            return $from->copy()->endOfMonth()->toDateString();
        }

        /*
         * ⭐ নগদ আর COD — দুইটার তারিখই চালানের দিন।
         *
         * ⚠️ তবু দুইটা এক নয়, আর পার্থক্যটা জমার ঘরে: নগদে
         * টাকা ড্রয়ারে ढুকেছে, COD-তে মাল ভ্যানে গেছে আর টাকা
         * ফিরবে ডেলিভারিম্যানের সাথে। ℹ একটা আদায়, আরেকটা পাওনা —
         * তাই ধরনটা আলাদা করে খাতায় বসে (`payment_term`)।
         */
        if (in_array($data['payment_term'] ?? '', ['cash', 'cod'], true)) {
            return $from->toDateString();
        }

        $days = $data['credit_period_days'] ?? null;

        if ($days === null || $days === '') {
            $days = $customer->credit_days;
        }

        $days = (int) $days;

        /*
         * গোনা শুরু হয় **বিলের তারিখ থেকে**, আজ থেকে নয়।
         *
         * আগে `now()` ছিল, আর সেটা কেবল আজকের বিলে ঠিক উত্তর দিত।
         * গতকালের একটা বিল ৩০ দিনের মেয়াদে তুললে মেয়াদটা একদিন বেশি
         * পেত — প্রতিটা ব্যাক-ডেটেড বিলে, নীরবে।
         */
        return $days > 0
            ? $from->copy()->addDays($days)->toDateString()
            : null;
    }

    private function resolveCustomer(mixed $customerId): Customer
    {
        $id = (int) ($customerId ?: $this->settings->get('sales.walkin_customer_id', 0));

        $customer = $id > 0 ? Customer::query()->find($id) : null;

        /*
         * ⭐ কেউ না বাছলে আর নগদ গ্রাহক বসানো না থাকলে — দোকানের নিজের "Walk-in customer" খুঁজে/বানিয়ে বসানো (মালিক, ২১ ডিসেম্বর ২০২৬ রাত:
         *   MGC-র কাউন্টারে প্রথম বিলই "Control Panel-এ বাছুন" বলে থামল)। ⓘ অচেনা কোনো গ্রাহক নয় — আলাদা নামের নিজের গ্রাহক
         *   ([[WalkInCustomer::ensure()]]); নাম বলে বাছা গ্রাহক না পেলে আগের মতোই থামে।
         */
        if ($customer === null && ! $customerId) {
            $customer = app(\App\Modules\Sales\Demo\WalkInCustomer::class)->ensure();
        }

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => __('sales::validation.no_walkin_customer'),
            ]);
        }

        return $customer;
    }

    private function resolveWarehouse(mixed $warehouseId): Warehouse
    {
        // ⭐ প্রধান না থাকলে শাখার একমাত্র চালু গুদাম ([[Warehouse::defaultInView()]], ৬ অক্টোবর ২০২৬)
        $warehouse = blank($warehouseId)
            ? Warehouse::defaultInView()
            : Warehouse::query()->whereKey((int) $warehouseId)->first();

        if ($warehouse === null) {
            throw ValidationException::withMessages([
                // ⓘ গুদাম না বললে কারণটা স্পষ্ট — "প্রধান গুদাম বাছুন", খালি "অচেনা গুদাম" নয়
                'warehouse_id' => blank($warehouseId) ? Warehouse::mainMissingMessage() : __('sales::validation.unknown_warehouse'),
            ]);
        }

        return $warehouse;
    }

    /**
     * টাকার অঙ্ক, চিহ্নসহ — কেবল রাউন্ডিংয়ের জন্য।
     *
     * ── কেন আলাদা মেথড, `money()`-তে শর্ত যোগ করে নয় ────────────────────
     * `money()` ছাড়, খরচ, জমা — সবাই ব্যবহার করে, আর ওদের ঋণাত্মক হওয়ার
     * কোনো মানে নেই। ওখানে একটা "কখনো কখনো ঋণাত্মক চলবে" শর্ত বসালে
     * **একদিন কেউ ভুল জায়গায় ওটা চালু করত**, আর ঋণাত্মক ছাড় মানে বিল
     * বেড়ে যাওয়া — নীরবে।
     *
     * তাই ব্যতিক্রমটা নিজের নামেই থাকল: যে ডাকে সে জানে সে কী চাইছে।
     */
    private function signedMoney(mixed $value): string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '' || ! is_numeric($value)) {
            return '0.0000';
        }

        return bcadd($value, '0', 4);
    }

    /**
     * জমার সারিগুলো — নতুন পথ, আর পুরনোটার সেতু।
     *
     * ── কেন দুইটা পথ ───────────────────────────────────────────────
     * পর্দা এখন `deposits[]` পাঠায়, কিন্তু **পুরনো `deposit` ঘরটা এখনো
     * অন্য জায়গা থেকে আসতে পারে** — এবং টেস্টও ওই আকারে লেখা। একটাকে
     * আরেকটার আকারে অনুবাদ করে দিলে নিচের কোডে আর দুইটা পথ থাকে না,
     * তাই ভুলের জায়গাও একটাই।
     *
     * ⚠️ দুইটা একসাথে এলে `deposits` জেতে — ওটাই বিস্তারিত, আর
     * বিস্তারিতটাই সত্য।
     *
     * ── `kind` আর `bank_name` ডকব্লক থেকে বাদ পড়েছিল ────────────────
     * দুইটাই নিচে বসানো হয়, আর দুইটাই ব্যবহৃত হয় — `kind` দিয়ে চেক
     * শনাক্ত হয় (`$isCheque`), আর `bank_name` চেক-রেজিস্টারে যায়।
     *
     * ⛔ অনুপস্থিতিটা নিরীহ ছিল না: স্ট্যাটিক বিশ্লেষক ডকব্লক বিশ্বাস করে
     * বলত `($row['kind'] ?? null) === 'cheque'` **সবসময় মিথ্যা**, অর্থাৎ
     * চেকের পুরো পথটা মৃত। রানটাইমে সেটা সত্য নয়, কিন্তু যে-ই ঐ অভিযোগটা
     * বিশ্বাস করে `kind` মুছে দিত, তার হাতে দুইটা জিনিস **নীরবে** বন্ধ
     * হত: চেকের টাকা ১১০৪-এ (হাতে চেক) যাওয়া, আর চেক-রেজিস্টারের সারি।
     * ⚠️ দুইটার একটাও কোনো ত্রুটি দেখাত না — কেবল টাকা ভুল খাতে বসত।
     *
     * ⓘ তবে নীরবে নয়: `DirectSaleChequeTest::test_a_cheque_sale_lands_in_
     * cheques_in_hand_and_registers()` ঠিক ঐ দুইটাই মাপে — ১১০৪-এর জের আর
     * রেজিস্টারের সারি। ডকব্লক ভুল ছিল, পাহারা নয়।
     *
     * @param  array<string, mixed>  $data
     * @return list<array{amount: string, account_id: mixed, kind: ?string, instrument: ?string, reference: ?string, ref_date: ?string, bank_name: ?string, narration: ?string}>
     */
    /**
     * নোটের গোনা — কেবল যেগুলো সত্যিই গোনা হয়েছে।
     *
     * ── ⓘ কেন শূন্যগুলো ফেলে দেওয়া হয় ──────────────────────────────
     * পর্দা দশটা ঘরই পাঠায় (১০০০ থেকে ১ পর্যন্ত), আর বিক্রেতা সাধারণত
     * দুই-তিনটা ভরেন। ⛔ সব রেখে দিলে প্রতিটা নগদ জমার সাথে দশটা `0`
     * খতিয়ানে বসত।
     *
     * ⚠️ আর কিছুই গোনা না হলে উত্তর `null`, খালি অ্যারে নয় — কলামটা
     * `json` আর `nullable`, তাই `[]` বসালে "গোনা হয়েছে, কিছু পাওয়া
     * যায়নি" বলে পড়া যেত। ⓘ দুইটা আলাদা কথা।
     *
     * @return array<string, int>|null
     */
    private function notesOf(mixed $notes): ?array
    {
        if (! is_array($notes)) {
            return null;
        }

        $kept = [];

        foreach ($notes as $face => $count) {
            $n = (int) $count;

            if ($n > 0) {
                $kept[(string) $face] = $n;
            }
        }

        return $kept === [] ? null : $kept;
    }

    /** রাখা জমার ভাউচারটা চেক কি না — হাতে থাকা চেকের খাতে (১১০৪) ডেবিট, বা মাধ্যম চেক। */
    private function isChequeDeposit(Voucher $voucher): bool
    {
        $voucher->loadMissing('lines.account');

        return strtolower((string) $voucher->instrument) === 'cheque'
            || $voucher->lines->contains(fn ($line) => $line->account?->code === StandardChart::CHEQUES_IN_HAND
                && bccomp((string) $line->debit, '0', 4) > 0);
    }

    /**
     * ⛔ কাউন্টারে চেক নেওয়া যায় না — মালিকের নির্দেশ, ২৬ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ তাঁর কথা: *"counter e cheek newar option thakbe na, cheek sudu
     * accounts e nite parbe, taw accounts e joma hole ledger e bosbe, tar
     * age noy"*।
     *
     * ⚠️ কারণটা বাকির সীমা: কাউন্টারে চেককে টাকা ধরলে বিল সীমার ভিতরে
     * দেখাত, মাল বেরিয়ে যেত — আর চেক ফেরত এলে ঠিক সেই আটকে যাওয়া
     * টাকাটাই জন্মাত যা ৩.৮২% মার্জিনে কয়েক বছরের লাভ মুছে দেয়।
     *
     * ⓘ পর্দা চেকের উপায় দেখায়ই না; এটা দ্বিতীয় দরজা — হাতে বানানো
     * অনুরোধ বা পুরনো ট্যাবের জন্য। দুই পথই দেখা হয়: `deposits[]` সারি,
     * আর পুরনো একক-জমার `deposit_method` কোড।
     *
     * @param  array<string, mixed>  $data
     */
    private function assertNoChequeAtTheCounter(array $data): void
    {
        $cheque = collect($this->depositRows($data))
            ->contains(fn (array $row) => ($row['kind'] ?? null) === 'cheque');

        $legacy = trim((string) ($data['deposit_method'] ?? ''));

        /*
         * ⚠️ পুরনো ঘরে আক্ষরিক `cheque`-ও চেক — abos-20 ধরেছেন, ২৭ সেপ্টেম্বর
         * ২০২৬। ⓘ ডেমোতে চেকের পদ্ধতির কোড `CHQ`, তাই কোড ধরে খুঁজলে
         * `cheque` কিছুই পেত না, আর বিক্রয়টা পরের দরজায় (ভাউচারের পাহারা)
         * গিয়ে এমন ঘরের ভুল নিয়ে ফিরত যেটা কাউন্টারের ফর্মে নেই।
         */
        if (! $cheque && $legacy !== '') {
            $cheque = strtolower($legacy) === 'cheque'
                || PaymentMethod::query()->where('code', $legacy)->value('kind') === 'cheque';
        }

        if ($cheque) {
            throw ValidationException::withMessages([
                'deposits' => __('sales::validation.no_cheque_at_counter'),
            ]);
        }
    }

    /**
     * কাউন্টারের জমার খাত — ফাঁকা হলে ফাঁকাই (ভাউচার তখন প্রধান টিল নেয়), নাহলে
     * কেবল টাকার খাত ([[MoneyAccountRule]])।
     */
    private function depositAccount(mixed $accountId): ?int
    {
        if (blank($accountId)) {
            return null;
        }

        return (int) app(MoneyAccountRule::class)->assert((int) $accountId, false, 'deposits')->id;
    }

    private function depositRows(array $data): array
    {
        $rows = [];

        /*
         * উপায়ের সারিগুলো একবারে তোলা — সারিপ্রতি একটা কোয়েরি নয়।
         *
         * ⚠️ কোড আর খাত **সার্ভারেই** বের করা হয়, পর্দা যা পাঠিয়েছে তা
         * নয়। পর্দার পাঠানো নাম বিশ্বাস করলে যে কেউ অনুরোধ বানিয়ে
         * "নগদ" লিখে বিকাশের খাতে টাকা বসিয়ে দিতে পারত।
         */
        $methods = PaymentMethod::query()
            ->whereIn('id', collect($data['deposits'] ?? [])
                ->pluck('payment_method_id')->filter()->unique()->all())
            // ⓘ নামও — অমিলের বার্তা পদ্ধতির নাম বলে ([[MethodFitsAccount::message()]])
            ->get(['id', 'code', 'account_id', 'kind', 'name_en', 'name_bn'])
            ->keyBy('id');

        foreach ($data['deposits'] ?? [] as $i => $row) {
            $amount = $this->money($row['amount'] ?? '0');

            // খালি সারি পর্দাতেও বাদ যায়; এখানে দ্বিতীয় দরজা
            if (bccomp($amount, '0', 4) <= 0) {
                continue;
            }

            $method = $methods->get($row['payment_method_id'] ?? null);
            $accountId = $this->depositAccount(($row['account_id'] ?? null) ?: $method?->account_id);

            /*
             * ⛔ পদ্ধতি আর খাত মেলে — "নগদ" পদ্ধতিতে বিকাশের খাত নয় (২৮ সেপ্টেম্বর ২০২৬)।
             * ⓘ দুইটাই টাকার খাত, তাই টাকার খাতের পাহারা পেরোত; রসিদে "নগদ" আর টাকা বিকাশে —
             * ক্যাশ গোনা আর বিকাশের জের দুইটাই ভুল। নিয়ম এক জায়গায়: [[MethodFitsAccount]]।
             */
            if ($method !== null && $accountId !== null) {
                app(MethodFitsAccount::class)->assert(Account::query()->findOrFail($accountId), $method, 'deposits.'.$i.'.account_id');
            }

            $rows[] = [
                'amount' => $amount,
                /*
                 * খাত বাছা না থাকলে উপায়ের নিজের খাত — আর সেটাও না
                 * থাকলে `null`, যেটা [[counterVoucher()]] প্রধান টিলের নগদে
                 * পাঠায়। ⓘ শেষ ধাপটা কেবল নগদের জন্য ঠিক, তাই উপায়ের
                 * সারিতে খাত বসানো **সেটআপের কাজ**, কোডের নয়।
                 */
                /*
                 * ⛔ কেবল টাকার খাত — পূর্ণ নিরীক্ষা §১.১, ২৭ সেপ্টেম্বর ২০২৬।
                 * ⚠️ আগে যেকোনো খাত "জমা" হতে পারত (খরচের খাতও), আর তাতে বকেয়া
                 * মুছে বাকির সীমার দেয়াল পার হত। ⓘ নিয়মটা আদায়েরটাই ([[MoneyAccountRule]])।
                 */
                'account_id' => $accountId,
                // ধরন — চেক হলে টাকা ১১০৪-এ যায় ও একটা রেজিস্টার-সারি হয়
                'kind' => $method?->kind,
                'instrument' => $method?->code,
                'reference' => ($row['reference'] ?? '') ?: null,
                'ref_date' => ($row['ref_date'] ?? '') ?: null,
                // চেকের ব্যাংকের নাম — কেবল চেকের সারিতে অর্থপূর্ণ
                'bank_name' => ($row['bank_name'] ?? '') ?: null,
                'narration' => ($row['narration'] ?? '') ?: null,

                /*
                 * ⭐ আদায় ভাউচারের তিনটা ঘর — ২৫ সেপ্টেম্বর ২০২৬।
                 *
                 * ⚠️ এই তালিকাটা **হাতে বাছা**, তাই নাম না বসালে ঘরটা
                 * নীরবে হারায়। ⓘ abos-13 আজ ঠিক এই আকারে একটা ভাঙা
                 * জোড় পেয়েছেন: `batch_id` `fillable`-এ ছিল, যাচাইও
                 * হত, তবু সারিতে বসত না — আর মাল বেরোত অন্য লট থেকে।
                 */
                'moved_at' => ($row['moved_at'] ?? '') ?: null,
                'carried_by' => ($row['carried_by'] ?? null) ?: null,

                /*
                 * ⓘ শূন্য গোনাগুলো ফেলে দেওয়া হয়।
                 *
                 * ⚠️ পর্দা দশটা ঘরই পাঠায়, বেশিরভাগ খালি। ⛔ সব রেখে
                 * দিলে প্রতিটা নগদ জমার সাথে দশটা `0` খতিয়ানে বসত, আর
                 * "৫০০ টাকার নোট কয়টা এসেছিল" প্রশ্নের উত্তর খুঁজতে
                 * গিয়ে শূন্যের সারি পেরোতে হত।
                 */
                'note_counts' => $this->notesOf($row['note_counts'] ?? null),

                // ⭐ ব্যাংক/মোবাইলের বিস্তারিত — রসিদ ভাউচারের হুবহু ঘর (২৭ সেপ্টেম্বর ২০২৬)
                'bank' => array_filter(
                    array_intersect_key($row, array_flip(self::BANK_DETAIL_FIELDS)),
                    fn ($value) => $value !== null && $value !== '',
                ),
            ];
        }

        if ($rows !== []) {
            return $rows;
        }

        $single = $this->money($data['deposit'] ?? '0');

        if (bccomp($single, '0', 4) <= 0) {
            return [];
        }

        return [[
            'amount' => $single,
            'account_id' => $data['account_id'] ?? null,
            // পুরনো একক-জমার পথ — এখানে method_id নেই, তাই ধরন জানা যায় না;
            // চেক-রেজিস্টার কেবল deposits[] সারিগুলো থেকে হয়
            'kind' => null,
            'instrument' => ($data['deposit_method'] ?? '') ?: null,
            'reference' => ($data['deposit_ref'] ?? '') ?: null,
            'ref_date' => null,
            'bank_name' => null,
            'narration' => null,
        ]];
    }

    /**
     * সব জমার যোগফল — চালানের গায়ে যেটা বসে।
     *
     * ⓘ `depositRows()` দিয়েই গোনা হয়, আলাদা করে নয় — নইলে একদিন
     * যোগফল আর কাগজগুলো আলাদা হয়ে যেত, আর কোনটা সত্যি তা বলার উপায়
     * থাকত না।
     *
     * @param  array<string, mixed>  $data
     */
    private function depositTotal(array $data): string
    {
        $sum = '0.0000';

        foreach ($this->depositRows($data) as $row) {
            $sum = bcadd($sum, $row['amount'], 4);
        }

        return $sum;
    }

    /**
     * "হাতে চেক" (১১০৪) খাত — চেকের টাকা এখানেই বসে।
     *
     * প্রতিটা কোম্পানির ছকে StandardChart এটা বসায়, তাই সচরাচর পাওয়া
     * যায়; না পেলে চুপ করে অন্য খাতে বসিয়ে দেওয়ার চেয়ে থেমে বলে দেওয়াই
     * ভালো — নইলে চেকের টাকা ভুল জায়গায় গিয়ে রেওয়ামিল মিলত, কারণ বোঝা যেত না।
     */
    // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা, ভুল খাতে বা অর্ধেক জাবেদায় নয় ([[StandardChart::accountFor()]])
    private function chequesInHandAccount(): Account
    {
        return StandardChart::accountFor(StandardChart::CHEQUES_IN_HAND);
    }

    private function money(mixed $value): string
    {
        $value = trim((string) ($value ?? ''));

        if ($value === '') {
            return '0.0000';
        }

        if (! is_numeric($value) || bccomp($value, '0', 4) < 0) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.negative_amount')]);
        }

        return bcadd($value, '0', 4);
    }

    /**
     * পর্দার জন্য একটা পণ্যের ছয়টা সংখ্যা।
     *
     * নমুনা দাবি করে Main / Free / Reserved / Available সরাসরি দেখা যাবে।
     * ফাঁকটা আসল: যিনি "Available ৭৪৬" দেখেন তিনি জানেন না তার মধ্যে কতটা
     * অন্য অর্ডারে ধরা — আর ওটা জানতে হলে অন্য পর্দায় যেতে হত।
     *
     * @return array<string, string>
     */
    public function stockPanel(Product $product, ?Warehouse $warehouse = null): array
    {
        return $this->stock->statesFor($product, $warehouse ?? $this->resolveWarehouse(null));
    }
}
