<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Concerns\ReadsTheRowUnderLock;
use App\Core\Contracts\RecipeBook;
use App\Core\Contracts\SalesOffers;
use App\Core\Contracts\SalesOrderFreight;
use App\Core\Contracts\SalesOrderHolds;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Approval\DocumentFingerprint;
use App\Core\Engines\Approval\HeldForApproval;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Engines\Posting\PostingEngine;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\FinancialYear;
use App\Models\IssuedNumber;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\CostLayerUse;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\PrintedPriceCeiling;
use App\Modules\Inventory\Services\ProductVariants;
use App\Modules\Inventory\Services\ReadsPackedQuantities;
use App\Modules\Inventory\Services\SellableHere;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\DeliveryChallanLine;
use App\Modules\Sales\Models\PricingRule;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\CounterOffers;
use App\Modules\Sales\Support\CreditPaper;
use App\Modules\Sales\Support\DueWithinTerms;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * বিক্রয় বিল — টাকা পাওনা হলো।
 *
 * ── দুইটা দাখিলা, একই সাথে ────────────────────────────────────────────
 *     Dr  প্রাপ্য হিসাব (1110, গ্রাহকের নামে)
 *     Cr  বিক্রয় (4100)  ও  প্রদেয় ভ্যাট (2120)
 *
 *     Dr  বিক্রীত পণ্যের ব্যয় (5100)
 *     Cr  মজুদ পণ্য (1120)
 *
 * দ্বিতীয়টা বাদ দিলে লাভ-ক্ষতির হিসাবে আয় থাকত কিন্তু তার পেছনের খরচ
 * থাকত না, আর মুনাফা পুরো বিক্রয়মূল্যের সমান দেখাত। আর ব্যালেন্স শিটে
 * মজুদ কমত না — অর্থাৎ যে মাল বেচা হয়ে গেছে সেটাও সম্পদ হিসেবে থাকত।
 *
 * ── স্টক এখানে নড়ে কি না ──────────────────────────────────────────────
 * চালান ধরে বিল হলে মাল আগেই বেরিয়ে গেছে, তাই স্টক নড়ে না। কিন্তু
 * কাউন্টার বিক্রিতে চালান থাকে না — তখন বিলই মাল নামায়। দুইটা পথ, একই
 * ফল: বিলের সময় মালটা গুদামে নেই।
 */
final class SalesInvoiceService
{
    use CalculatesSalesLines;
    use ReadsPackedQuantities;
    use ReadsTheRowUnderLock;

    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly PostingEngine $posting,
        private readonly StockService $stock,
        private readonly RecipeBook $recipes,
        private readonly CostLayerService $costs,
        private readonly SettingsService $settings,
        private readonly ApprovalEngine $approvals,
        private readonly CreditExposure $credit,
    ) {}

    /**
     * ধারের সীমা ছাড়িয়ে গেলে বিলটা বসে না।
     *
     * ── ⛔ কী ভাঙা ছিল, ৭ সেপ্টেম্বর ২০২৬ ───────────────────────────
     * এই মন্তব্যটাই আগে লেখা ছিল: *"সীমাটা **বাকির** সীমা। টাকা হাতে
     * দিয়ে মাল নিলে কারও ধার বাড়ে না।"* ⚠️ **কিন্তু কোডে ওটা ছিল না** —
     * `wouldExceedCreditLimit()`-এ যেত বিলের **পুরো** অঙ্ক, আর কাউন্টারে
     * গোনা টাকাটা বসত তার **পরে**। ⓘ অর্থাৎ নিয়মটা মন্তব্যে ছিল, কোডে নয়।
     *
     * মন্তব্যের শেষ লাইনটা নিজেই স্বীকারোক্তি ছিল: *"নগদ বিক্রিতেও এক
     * মুহূর্তের জন্য পাওনা জন্মায়। সেটা সামলাতে `block_over_limit` বন্ধ
     * রাখার পথ খোলা আছে।"* ⛔ কিন্তু ওটা সামলানো নয় — **পুরো নিয়মটা বন্ধ
     * করে দেওয়া**। একটা পাহারা যাকে কাজ করতে দিলে নগদ বিক্রিও আটকায়,
     * সে পাহারা কেউ চালু রাখেন না।
     *
     * ── ⚠️ কেন এটা আজ ধরা পড়ল ──────────────────────────────────────
     * মালিকের নিয়ম: *"লিমিট নাই, বিল হবে না।"* ⓘ সেটা চালু হয়
     * `customer.zero_limit_blocks` সুইচে। কিন্তু সুইচটা টিপলে শূন্য মানে
     * শূন্য — আর তখন **পুরো টাকা হাতে দিয়েও** কেউ মাল নিতে পারতেন না,
     * কারণ যাচাইটা দেখত বিলের অঙ্ক, পরিশোধের নয়। ⛔ ডিপোর কাউন্টার আর
     * POS দুইটাই বন্ধ হয়ে যেত, আর সুইচটা কোনোদিন টেপাই যেত না।
     *
     * ── ⭐ এখন ──────────────────────────────────────────────────────
     * যাচাইটা দেখে **যতটুকু বাকি থাকছে** — বিল বাদ এই মুহূর্তে গোনা টাকা।
     * ⓘ নগদে পুরো দাম দিলে বাকির অঙ্ক শূন্য, তাই সীমার প্রশ্নই ওঠে না;
     * আধা দিলে কেবল **বাকি অর্ধেকটা** সীমার সাথে মেলে।
     *
     * @param  string  $payingNow  এই বিলের সাথেই যে টাকা গোনা হচ্ছে।
     *                             ⚠️ ডিফল্ট `'0'` ইচ্ছাকৃত: যে পথ টাকার
     *                             কথা বলে না, সেটা পুরোপুরি বাকি বিল —
     *                             আর সেখানে আগের আচরণই সঠিক।
     */
    private function assertWithinCreditLimit(SalesInvoice $invoice, string $payingNow = '0'): void
    {
        $customer = $invoice->customer;

        if ($customer === null) {
            return;
        }

        /*
         * ⛔ দেয়ালটা এখন [[CreditExposure]]-এ — ২৬ সেপ্টেম্বর ২০২৬।
         *
         * ── ⓘ তিনটা জিনিস বদলাল, তিনটাই মালিকের নির্দেশে ──────────────
         *   ⓵ ব্যবহৃত সীমা = খাতার বকেয়া **+ বিল না হওয়া চালান + খসড়া
         *     বিল**। ⛔ আগে কেবল খাতা দেখা হত, তাই তিনটা ডিও আলাদা করে
         *     সীমার ভিতরে দেখাত অথচ মাল বেরোত তিনগুণ।
         *   ⓶ কোনো চাবিতে পার হয় না — `overrideCreditLimit` তোলা হয়েছে।
         *     *"emon ki malikero"*, আর ২৬ সেপ্টেম্বর মালিক **ক** বাছলেন:
         *     সুপার অ্যাডমিনেরও কোনো দরজা নেই।
         *   ⓷ দুইটা সুইচের জায়গায় একটা: `customer.credit_limit_enabled`।
         *     `block_over_limit` মানে ছিল "পার হতে দাও", আর সেটাই নিয়ম
         *     ভাঙার দ্বিতীয় দরজা ছিল।
         *
         * ⓘ এই বিল নিজেকে গোনে না (`exceptInvoiceId`) — খসড়া অবস্থায় সে
         * নিজেই সীমা আটকে রেখেছিল, নিশ্চিত করার সময় সেই টাকাটাই এখানে
         * `total` হয়ে আসে।
         */
        $this->credit->assertRoom(
            customer: $customer,
            adding: (string) $invoice->total,
            payingNow: $this->money($payingNow),
            exceptInvoiceId: (int) $invoice->id,
            paper: CreditPaper::of('invoice', $invoice),
        );
    }

    /**
     * ছাড়ের অনুমোদন — নিশ্চিত করার আগে।
     *
     * ── কেন নিশ্চিত করার সময়ে, তৈরির সময়ে নয় ───────────────────────
     * খসড়া বিল কোনো হিসাবে নেই; ওটা বদলানো যায়, মুছেও ফেলা যায়। ছাড়
     * তখনো কারও ক্ষতি করেনি। ক্ষতিটা হয় নিশ্চিত করার মুহূর্তে — তখনই
     * আয় কমে বসে। তাই পাহারাটা ঠিক সেখানেই।
     *
     * ── কেন এখানে ব্যতিক্রম ছোঁড়া হয় ───────────────────────────────
     * অনুরোধটা তৈরি হয় আর বিলটা খসড়া হয়েই থাকে। অনুমোদনকারী "হ্যাঁ"
     * বললে ব্যবহারকারী আবার নিশ্চিত চাপেন, আর এবার পথটা খোলা থাকে।
     * নিজে থেকে নিশ্চিত হয়ে যাওয়াটা ভুল হত: অনুমোদনের পর মালটা তখনো
     * গুদামে আছে কি না সেটা আবার দেখা দরকার।
     *
     * ── কেন public ─────────────────────────────────────────────────
     * কাউন্টার (`PosService`) বিল তৈরি ও নিশ্চিত করা একসাথে করে, আর
     * সেটা তার নিজের লেনদেনে। ভেতর থেকে ডাকলে এই পাহারার ব্যতিক্রমটা
     * ওই বাইরের লেনদেনকে ফিরিয়ে নিত — অর্থাৎ উপরে যে সাবধানতাটা নেওয়া
     * হয়েছে, সেটা এক স্তর উপরে গিয়ে অকেজো হয়ে যেত। তাই কাউন্টার
     * লেনদেন খোলার **আগেই** নিজে ডেকে নেয়।
     */
    public function assertDiscountApproved(SalesInvoice $invoice): void
    {
        // ⛔ সীমার উপরের ছাড় সই চাওয়ার আগেই ফেরে — সই দিয়ে সীমা পেরোনো যায় না ([[DiscountCap]], ৫ অক্টোবর ২০২৬)
        app(DiscountCap::class)->assertWithin($invoice);

        $discount = $this->discountAwaitingSignature($invoice);

        if (bccomp($discount, '0', 4) <= 0) {
            return;
        }

        /*
         * সিদ্ধান্ত হয়ে থাকলে সেটাই মানা হয়, নতুন অনুরোধ নয়।
         *
         * এটা না দেখলে অনুমোদনের পরেও পরের "নিশ্চিত"-এ আরেকটা নতুন
         * অনুরোধ তৈরি হত — বিলটা কোনোদিন খাতায় বসত না, আর অনুমোদনকারী
         * একই ছাড় বারবার অনুমোদন করে যেতেন।
         */
        $decided = $this->approvals->latestFor($invoice, 'discount');

        /*
         * ⛔ সই যত টাকার, ছাড় তার বেশি হলে আবার সই — a4-এর অডিট, ৬ অক্টোবর ২০২৬: ১০০ টাকায় সই নিয়ে খসড়া বদলে ৫,০০০ ছাড়ে
         * নিশ্চিত করা যেত। ⓘ অঙ্ক হুবহু মিললে সেই সই-ই চলে; না মিললে (বেশি বা কম — [[Approval::covers()]]-এর কারণ দেখো) নিচে নতুন অনুরোধ, বিল খসড়ায়।
         */
        /*
         * ⭐ সই কেবল সেই বিলের — হিসাবের নিরীক্ষা, ১৩ অক্টোবর ২০২৬ ([[ADiscountSignatureCoversOnlyItsBillTest]])।
         * ⛔ আগে কেবল অঙ্ক মেলানো হত: ১০০ বস্তার বিলে ১,০০০ টাকা ছাড়ের সই নিয়ে খসড়াটা ২ বস্তা, অন্য পণ্য বা অন্য গ্রাহক করে
         * একই ১,০০০ ছাড়ে নিশ্চিত করা যেত। ⓘ এখন গ্রাহক, গুদাম, সারি (পণ্য, পরিমাণ, দর, ছাড়) আর মোটের ছাপও মেলে
         * ([[discountFingerprint()]]); ছাপ ছাড়া পুরনো সই আগের মতো কেবল অঙ্কে ([[Approval::stillCovers()]])।
         */
        $hash = $this->discountFingerprint($invoice);

        if ($decided?->status === Approval::APPROVED && $decided->stillCovers($discount, $hash)) {
            return;
        }

        /*
         * ⛔ "না" কেবল সেই অঙ্কের — পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬ (বিক্রয় ৬; [[ARejectedDiscountCanAskAgainWhenItChangesTest]])।
         * ⓘ আগে যেকোনো প্রত্যাখ্যাত সই বিলটা চিরকাল আটকাত: সইকারী "এত ছাড় নয়" বলার পর ছাড় কমিয়েও আর নতুন সই চাওয়া যেত না।
         * এখন একই অঙ্ক আবার এলে আগের মতো "নামঞ্জুর"; অঙ্ক বদলালে নিচে নতুন অনুরোধ — সইকারী আবার দেখেন।
         */
        /*
         * ⓘ অপেক্ষার অনুরোধটা আগের কার্টের হলে (রাখা বিল খুলে কার্ট বদলানো) সেটা তুলে নতুন অনুরোধ — নাহলে কাউন্টারে ম্যানেজার
         * সই দিতেন পুরনো কার্টে, আর ছাপ না মেলায় বিল আবার আটকাত ([[ApprovalEngine::withdrawStale()]], ১৩ অক্টোবর ২০২৬)।
         */
        if ($decided?->status === Approval::PENDING && $decided->state_hash !== null && ! hash_equals((string) $decided->state_hash, $hash)) {
            $this->approvals->withdrawStale($decided);
        }

        /*
         * ⭐ বন্ধ মানে বন্ধ — রাখা বিল নিজে ছাড়া পায় (মালিক, ২২ ডিসেম্বর ২০২৬, ছোট কাজ ৭)। ⓘ অনুমোদন চালু থাকতে যে বিল সইয়ের অপেক্ষায়
         *   রাখা হয়েছিল, কোম্পানি পরে ছক বন্ধ করলে ক্যাশিয়ার "তুলুন" চেপে বিল শেষ করেন (নিচে `request()` বন্ধ ছকে কিছু চায় না);
         *   ⛔ আগের অপেক্ষার অনুরোধটা সইকারীর তালিকায় ঝুলে থাকত, পাকা বিলের উপর সই চাইত — তাই সেটা "বাতিল" হয়ে যায়।
         */
        if ($decided?->status === Approval::PENDING && $this->approvals->isSwitchedOff('sales', 'discount')) {
            $this->approvals->withdrawStale($decided);
        }

        if ($decided?->status === Approval::REJECTED && $decided->covers($discount)) {
            throw ValidationException::withMessages([
                'discount' => __('sales::validation.discount_rejected'),
            ]);
        }

        $approval = $this->approvals->request(
            document: $invoice,
            module: 'sales',
            action: 'discount',
            amount: $discount,
            // ⓘ কোন সইয়ের জায়গা নিল — সইকারী একই বিল দ্বিতীয়বার দেখে কারণ পড়েন ([[DocumentApproval::stopping()]]-এর একই নিয়ম)
            payload: array_filter([
                DocumentFingerprint::SKIPPED => self::NOT_THE_DISCOUNT,
                'supersedes' => $decided?->status === Approval::APPROVED ? (int) $decided->id : null,
                'was_amount' => $decided?->status === Approval::APPROVED && $decided->amount !== null ? (string) $decided->amount : null,
            ], fn ($v) => $v !== null),
            stateHash: $hash,
            // ⓘ শর্ত মাপার ঘর আগের মতোই ফাঁকা — নাহলে উপরের `payload` দিয়ে ছকের শর্ত মাপা হত ([[ApprovalEngine::request()]])
            matchOn: [],
            reason: $invoice->narration,
        );

        /*
         * ⛔ ছক নেই বা বন্ধ — তবু ছাড় যায় না (fail-closed; সমন্বয়ক, ২ অক্টোবর ২০২৬)। মালিকের নিয়ম সব কোম্পানির:
         * সই ছাড়া কোনো ছাড় নয়। ⓘ আগে এখানে `return` — ছক না থাকলে ছাড় চুপচাপ খাতায় উঠত, আর লাইভে দুই কোম্পানির
         * কোনো ছাড়ের ছকই ছিল না। [[OwnerSignsDiscounts]] প্রতিটা কোম্পানিতে ছক বসায়; এটা তার পিছনের দেয়াল।
         */
        /*
         * ⭐ কোম্পানি নিজে ছাড়ের ছক বন্ধ রেখেছে (ছকের সারি আছে, বন্ধ) — তখন ছাড় সই ছাড়াই যায় (মালিক, ২১ ডিসেম্বর ২০২৬ রাত, MGC:
         *   "অ্যাপ্রুভাল বন্ধ থাকার পরেও অনুমোদন লাগে কেন"; Managio-তে সব ছক বন্ধ, মালিকের ১৫ ডিসেম্বরের সিদ্ধান্ত)। ⛔ ছকের সারিই নেই
         *   (কখনো বসানো হয়নি) — আগের মতো থামে (fail-closed)।
         */
        if ($approval === null && $this->approvals->isSwitchedOff('sales', 'discount')) {
            return;
        }

        if ($approval === null) {
            throw ValidationException::withMessages([
                'discount' => __('sales::validation.discount_no_signer'),
            ]);
        }

        /*
         * ⓘ HeldForApproval (ValidationException-ই) — কাউন্টার এটা চেনে: বিক্রিটা খসড়ায় রেখে অনুরোধ লেনদেনের
         * বাইরে আবার লেখে ([[DirectSaleService::holdForDiscount()]])। ⛔ নাহলে ফেরত-গড়ানোয় অনুরোধটা মুছত, অথচ
         * পর্দা বলত "অনুরোধ পাঠানো হয়েছে"।
         */
        throw HeldForApproval::on($invoice, 'discount', __('sales::validation.discount_awaiting'));
    }

    /**
     * বিলের যে ঘরগুলো ছাড়ের সইয়ের অংশ নয় — যন্ত্র বা পর্দা বসায়, মানুষের সিদ্ধান্ত নয় (১৩ অক্টোবর ২০২৬)।
     *
     * ⓘ কাউন্টারের পর্দার ছবি (`counter_draft`, `counter_screen`) রাখা-ফেরানোয় বদলায়; `parked_at`, `idempotency_key` POS-এর
     * নিজের; তারিখ আর বছর গেট পাসের দিনে যন্ত্র বসায় ([[GoodsIssue::issue()]]); `cost_of_goods` নিশ্চিতের সময় গোনা।
     * ⛔ এগুলো ধরলে সই-হওয়া বিক্রি গেট পাসে বা শেষ সইয়ের পরে আবার সই চাইত, আর লেনদেনের ভিতরে চাওয়া অনুরোধ গড়িয়ে মুছত।
     *
     * @var list<string>
     */
    private const NOT_THE_DISCOUNT = ['counter_draft', 'counter_screen', 'parked_at', 'idempotency_key', 'trx_date', 'financial_year_id', 'cost_of_goods'];

    /** ছাড়ের সইয়ের ছাপ — গ্রাহক, গুদাম, শাখা, ছাড়, মোট আর প্রতিটা সারি; [[NOT_THE_DISCOUNT]] বাদে */
    public function discountFingerprint(SalesInvoice $invoice): string
    {
        return app(DocumentFingerprint::class)->without($invoice, self::NOT_THE_DISCOUNT);
    }

    /**
     * কত টাকার ছাড় সই চায় — সারির ছাড় (অফার বাদে) + বিলের মাথার ছাড় + ৳০.৫০-এর বেশি রাউন্ডিং।
     *
     * ⓘ [[assertDiscountApproved()]] থেকে হুবহু তোলা (৪ অক্টোবর ২০২৬), কারণ "নিশ্চিত করুন"-এর আগের সারাংশও
     * ([[SalesPaperOverview]]) ঠিক এই অঙ্কটাই বলে — ⛔ ঐ পাহারা নিজে সইয়ের অনুরোধ লেখে, তাই সারাংশ তাকে ডাকতে পারে না,
     * আর দ্বিতীয় একটা হিসাব লিখলে একদিন সারাংশ আর পাহারা আলাদা অঙ্ক বলত।
     */
    public function discountAwaitingSignature(SalesInvoice $invoice): string
    {
        /*
         * ⛔ অফারের ছাড়ও সই চায় — মালিক, ৫ অক্টোবর ২০২৬ (সমন্বয়কের মাধ্যমে): "অফার-ছাড়ে সই মালিক দেবেন"।
         * ⓘ আগে (২৯ সেপ্টেম্বর, অডিট §১১) অফারের ভাগ বাদ যেত — অফার চালুর সময়ের সই-ই যথেষ্ট ধরা হত। এখন সারির পুরো
         * ছাড় (অফারসহ) প্রতিটা বিলে মালিকের সইয়ের অপেক্ষায়; ১ অক্টোবরের "স্কিম/অফারের ফ্রি মাল" ছাড় আগের মতোই বাইরে।
         */
        $discount = (string) ($invoice->discount ?? '0');

        /*
         * ⛔ বিলের মাথার ছাড়ও একই সইয়ে — চূড়ান্ত অডিট (গ), ১ অক্টোবর ২০২৬।
         *
         * ⓘ `discount` কেবল সারির ছাড়; মাথার ছাড় আলাদা ঘরে (`bill_discount`) আর এখানে গোনা হত না। ফলে সারিতে
         * ১,৫০০ ছাড় সই চাইত, অথচ একই ১,৫০০ বিলের নিচে লিখলে কারও সই ছাড়াই খাতায় উঠত — সই এড়াতে কেবল ঘর বদলানো।
         * ⭐ এখন দুটো যোগ করে একই সীমা, একই ছক, একই সুইচ (ছক বন্ধ থাকলে আগের মতোই কিছু থামে না)।
         */
        $discount = bcadd($discount, (string) ($invoice->bill_discount ?? '0'), 4);

        /*
         * ⛔ রাউন্ডিং ৳০.৫০-এর বেশি হলে সেটাও ছাড় — মালিক, ১ অক্টোবর ২০২৬: *"রাউন্ডিং 0.5 mane 50 poisa porzonto
         * accept"*। ⓘ দুই দিকেই (কমানো বা বাড়ানো) — বড় রাউন্ডিং দিয়ে ছাড় লুকানোর পথটাই বন্ধ।
         */
        $rounding = ltrim((string) ($invoice->rounding_amount ?? '0'), '-');

        if (bccomp($rounding, '0.5', 4) > 0) {
            $discount = bcadd($discount, $rounding, 4);
        }

        return $discount;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    /**
     * কাউন্টারে আটকে থাকা বিক্রয়ের বিল — ঠিক একটা খসড়া চালানের সারি থেকে।
     *
     * ── ⭐ কেন একটা আলাদা দরজা, ১৯ সেপ্টেম্বর ২০২৬ ───────────────────────
     * সাধারণ নিয়ম: খসড়া চালানের বিল হয় না — যে মাল দেওয়াই হয়নি তার দাম
     * চাওয়া যায় না ([[resolveChallanLine()]])। ⭐ নিয়মটা ঠিক, আর ঢিলা হয়নি।
     *
     * ⓘ কিন্তু কাউন্টারের ডিপোজিটে সই লাগলে মালিকের নিয়মে **সবকিছু**
     * অপেক্ষা করে: চালান আর বিল দুইটাই খসড়া, আর দুইটা একসাথে নিশ্চিত হয়
     * ([[DirectSaleService::finishHeld()]])। ⚠️ তাই এখানে ছাড় **কেবল এই এক
     * চালানের জন্য**, যেটা একই লেনদেনে এইমাত্র তৈরি — অন্য কোনো খসড়া চালান
     * থেকে বিল করা আগের মতোই আটকায়। ⛔ `finally` ছাড়টা সবসময় বন্ধ করে, ব্যতিক্রম
     * এলেও — নাহলে পরের ডাকে দরজাটা খোলা থেকে যেত।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function createForHeldCounterSale(array $data, array $lines, int $draftChallanId): SalesInvoice
    {
        $this->heldChallanId = $draftChallanId;

        try {
            return $this->create($data, $lines);
        } finally {
            $this->heldChallanId = null;
        }
    }

    /**
     * রাখা খসড়া আবার লেখা — একই খসড়া চালানের ছাড়ে ([[createForHeldCounterSale()]]-এর জোড়া)।
     *
     * ⓘ কাউন্টারে "পেন্ডিং" থেকে খুলে আবার "খসড়া রাখুন" চাপলে চালানটা
     * তখনো খসড়া — ⚠️ সাধারণ [[update()]] খসড়া চালানের সারি নেয় না, আর
     * সেটাই ঠিক নিয়ম। ⛔ ছাড়টা কেবল এই এক চালানের, আর `finally` বন্ধ করে।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function updateForHeldCounterSale(SalesInvoice $invoice, array $data, array $lines, int $draftChallanId): SalesInvoice
    {
        $this->heldChallanId = $draftChallanId;

        try {
            return $this->update($invoice, $data, $lines);
        } finally {
            $this->heldChallanId = null;
        }
    }

    /** ⓘ [[createForHeldCounterSale()]] চলাকালীন কেবল — বাকি সময় খালি। */
    private ?int $heldChallanId = null;

    /** ⓘ [[wholeTaka()]] চলাকালীন কেবল — কাউন্টারের বিল, রাউন্ডিং খাতা নিজে কষে। */
    private bool $wholeTaka = false;

    /**
     * ⭐ কাউন্টারের বিল পূর্ণ টাকায় — রাউন্ডিং সার্ভার নিজে কষে: round(মোট) − মোট, ৫০ পয়সা ওপরে, ৪৯ নিচে
     * (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬)। ⛔ ব্রাউজারের অঙ্ক এখানে খাটে না — মোট ভ্যাট, ছাড় আর খরচের পরে, তার ওপর।
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    public function wholeTaka(callable $work): mixed
    {
        $this->wholeTaka = true;

        try {
            return $work();
        } finally {
            $this->wholeTaka = false;
        }
    }

    /** ⓘ পূর্ণ টাকায় যেতে কত লাগে — পয়সায়, bcmath-এ; ধনাত্মক মোটে ৫০ পয়সা ওপরে */
    public static function roundingFor(string $total): string
    {
        // ⓘ আগে পয়সায় গোল (৪ ঘরের লেজ), তারপর টাকায়; ফল = পূর্ণ টাকা − মোট, যাতে মোট + ফল ঠিক পূর্ণ টাকা
        $half = bccomp($total, '0', 4) < 0 ? '-0.5' : '0.5';
        $paisa = bcadd(bcmul($total, '100', 4), $half, 0);
        $taka = bcdiv(bcadd($paisa, bccomp($paisa, '0', 0) < 0 ? '-50' : '50', 0), '100', 0);

        return bcsub($taka, $total, 4);
    }

    public function create(array $data, array $lines): SalesInvoice
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.no_lines')]);
        }

        // ⛔ রঙ-আছে মূল মডেলের লাইন নয় — রংটা বাছতে হয় ([[ProductVariants::refuseModels()]])
        app(ProductVariants::class)->refuseModels($lines);

        return DB::transaction(function () use ($data, $lines) {
            $trxDate = Carbon::parse($data['trx_date'] ?? now());
            $year = $this->resolveFinancialYear($trxDate);

            /*
             * নম্বরটা হাতে লেখা হলে সেটাই — মালিকের নির্দেশ, ৩ সেপ্টেম্বর ২০২৬।
             *
             * ── কেন সিরিজটা তখন ছোঁয়া হয় না ────────────────────────────
             * কেউ নিজের নম্বর দিলে `next()` ডাকা মানে সিরিজের একটা নম্বর
             * খরচ হয়ে যাওয়া, অথচ ওটা কোথাও ব্যবহারই হত না — সিরিজে একটা
             * ফাঁক, প্রতিটা হাতে-লেখা বিলে একটা করে।
             *
             * ⚠️ অনন্যতা এখানেই দেখা হয়, আর ট্রানজেকশনের **ভেতরে**:
             * বাইরে দেখলে দুইটা কাউন্টার একই নম্বর নিয়ে দুইজনেই পাশ করে
             * যেত। তবু শেষ পাহারা ডাটাবেসের ইউনিক ইনডেক্স — এই যাচাইটা
             * কেবল মানুষকে একটা পড়ার মতো বার্তা দেয়, ৫০০ পাতার বদলে।
             */
            $given = trim((string) ($data['document_no'] ?? ''));

            if ($given !== '') {
                // ⛔ গোটা কোম্পানিতে, শাখার দেয়াল ছাড়া — পুনঃঅডিট ৯ অক্টোবর ২০২৬, বিক্রয় ৫ ([[AManualBillNumberIsCheckedAcrossTheCompanyTest]]);
                // ⓘ আগে কেবল নিজের শাখায় দেখা হত, অন্য শাখার একই নম্বর ইউনিক ইনডেক্সে ধাক্কা খেয়ে ৫০০ দিত (ক্রয়ের দিক আগেই এভাবে)
                $taken = SalesInvoice::acrossBranches()
                    ->where('document_no', $given)
                    ->exists();

                if ($taken) {
                    throw ValidationException::withMessages([
                        'invoice_no' => __('sales::validation.invoice_no_taken', ['no' => $given]),
                    ]);
                }
            }

            /*
             * ⚠️ পর্দার ভরে রাখা নম্বর "হাতে লেখা" নয় — ওটা সিরিজেরই।
             *
             * ── যা ঘটছিল (মাপা, ৩ সেপ্টেম্বর ২০২৬) ──────────────────────
             * কাউন্টারের ঘরটা `preview()` দিয়ে আগে থেকে ভরা থাকে।
             * ব্যবহারকারী কিছু না বদলে সেভ করলে এই লাইনটা ওটাকে হাতে-লেখা
             * ধরে নিত, **আর সিরিজ এক ধাপও এগোত না**। ফল দিনের দ্বিতীয়
             * বিক্রয়েই: একই নম্বর আবার, আর ঘর খালি করলে `next()`-ও সেই
             * নম্বরই দিত — **ডাটাবেসের ইউনিক ইনডেক্সে ৫০০**।
             *
             * ⓘ সত্যিকারের হাতে-লেখা নম্বরে আচরণ আগের মতোই — সিরিজ ছোঁয়া
             * হয় না, কারণ পুরনো কাগজের নম্বর বসালে সিরিজে ফাঁক পড়া উচিত নয়।
             */
            /*
             * ⭐ একটা বিক্রির একটাই নম্বর (মালিক, ২৯ সেপ্টেম্বর ২০২৬): চালান থেকে বিল হলে চালানের
             * বিক্রির নম্বর — S-0012, একই বিক্রির দ্বিতীয় বিল S-0012/2। ⓘ চালান ছাড়া বিল
             * (সরাসরি অফিসের বিল) নিজেই নতুন বিক্রি; হাতে লেখা নম্বর তখন আগের মতোই চলে।
             */
            /*
             * ⭐ ২ অক্টোবর ২০২৬ থেকে: চালানের বিক্রির নম্বর থাকলে সেটা (INV-0154 ↔ CHA-0154); চালান খসড়া হলে, বা
             * চালান ছাড়া বিলে, খসড়া DRF নম্বর — আসল নম্বর নিশ্চিতে ([[giveTheSaleItsNumber()]])। হাতে লেখা নম্বর জন্মেই চূড়ান্ত।
             */
            $warehouseId = $data['warehouse_id'] ?? $this->defaultWarehouse()?->id;
            $branchId = $this->branchOfTheBill($data, $warehouseId === null ? null : (int) $warehouseId, $lines);

            $numbers = app(SaleNumber::class);
            $saleNo = $this->saleNumberOfLines($lines)
                ?? ($this->hasChallanLines($lines) || ! $numbers->isHandWritten($given) ? null : $numbers->begin(SalesInvoice::class, $given, $branchId));
            $documentNo = $saleNo !== null
                ? $numbers->forPaper(SalesInvoice::class, $saleNo)
                : $numbers->draft($branchId);

            $invoice = SalesInvoice::create([
                'company_id' => CompanyContext::id(),
                'branch_id' => $branchId,
                'financial_year_id' => $year->id,
                'document_no' => $documentNo,
                'sale_no' => $saleNo,
                'customer_id' => $data['customer_id'],
                'warehouse_id' => $warehouseId,
                'trx_date' => $trxDate->toDateString(),
                'due_on' => $this->dueOn($data, $trxDate, (int) $data['customer_id']),
                'narration' => $data['narration'] ?? null,

                /*
                 * ⓘ সারি বসানোর আগে, কারণ [[replaceLines()]] মোট গুনতে
                 * গিয়ে এই ঘরটাই পড়ে। ⚠️ পরে বসালে প্রথম হিসাবটা
                 * রাউন্ডিং ছাড়া বসত।
                 */
                'rounding_amount' => $data['rounding_amount'] ?? '0',
                'bill_discount' => $data['bill_discount'] ?? '0',
                // ⭐ বিলের ছাড়ের কারণ (নতুন কাউন্টার, ২৮ নভেম্বর ২০২৬)
                'discount_reason' => $data['discount_reason'] ?? null,
                'vat_exempt_reason' => $data['vat_exempt_reason'] ?? null,
                'vat_exempt_ref' => $data['vat_exempt_ref'] ?? null,
                // ⭐ বিলে যোগ করা গাড়িভাড়া ("Prepaid & Add", ৪ অক্টোবর ২০২৬) — মোটের ভিতরে ([[replaceLines()]])
                // ⭐ D4 (20 Dec 2026): কাউন্টার না বললে, অনলাইন অর্ডারের জোনের ডেলিভারি চার্জ — বিক্রয় আদেশের প্রথম বিলে, একবারই ([[orderFreight()]])
                'freight_charge' => $data['freight_charge'] ?? $this->orderFreight($lines),
                // ⭐ হাতের বিলের নম্বর ([[PosController::manualBill()]]) — আগে এখানে বসত না, তাই কাউন্টার পাঠালেও বিলে থাকত না (Mac fa20)
                'manual_no' => $data['manual_no'] ?? null,
                'status' => DocumentStatus::DRAFT,
                'created_by' => auth()->id(),
            ]);

            $this->replaceLines($invoice, $lines);

            IssuedNumber::query()
                ->where('document_no', $documentNo)
                ->whereNull('source_id')
                ->update([
                    'source_type' => SalesInvoice::drillSourceType(),
                    'source_id' => $invoice->id,
                ]);

            return $invoice->fresh(['lines']);
        });
    }

    /**
     * ⭐ বিলের মেয়াদ — লেখা থাকলে সেটাই, নইলে গ্রাহকের নিজের বাকির দিন থেকে (মালিকের উত্তর ২, ১১ অক্টোবর ২০২৬; বাকি নিয়ন্ত্রণ ধাপ ২.২)।
     *
     * ⛔ আগে কেবল কাউন্টার মেয়াদ বসাত ([[DirectSaleService::dueOn()]]); অফিসের বিল, চালান থেকে বিল আর রওনার বিল
     * ([[DispatchBill]] — DO, ফোন আর পোর্টালের অর্ডার এই পথেই বিল হয়) মেয়াদ খালি রাখত, আর খালি মেয়াদ মানে বিলের দিনই
     * মেয়াদ ([[CreditExposure::openBills()]]) — ৩০ দিনের বাকির গ্রাহক পরদিনই "মেয়াদ পেরোনো"-তে আটকাতেন।
     * ⭐ এখন প্রতিটা বিল এই এক দরজা দিয়ে জন্মায়, তাই সবার মেয়াদ একই নিয়মে: বিলের দিন + গ্রাহকের বাকির দিন।
     * ⓘ বাকির দিন ০ হলে খালি — আগের মতোই বিলের দিনে মেয়াদ।
     *
     * @param  array<string, mixed>  $data
     */
    private function dueOn(array $data, Carbon $trxDate, int $customerId, ?string $kept = null): ?string
    {
        // ⓘ কেবল দিনের সংখ্যা — দেয়াল (ডিলার, শাখা) এখানে প্রশ্ন নয়, গ্রাহক আগেই কাগজে বসেছেন; কোম্পানি তবু নিজের
        $days = (int) (Customer::query()->withoutGlobalScopes()
            ->where('company_id', CompanyContext::id())
            ->whereKey($customerId)
            ->value('credit_days') ?? 0);

        if (filled($data['due_on'] ?? null)) {
            // ⛔ লেখা তারিখও গ্রাহকের বাকির দিনের ভিতরে (পূর্ণ নিরীক্ষা §৫, [[DueWithinTerms]])
            DueWithinTerms::check((string) $data['due_on'], $trxDate, $days, $kept);

            return (string) $data['due_on'];
        }

        return $days > 0 ? $trxDate->copy()->addDays($days)->toDateString() : null;
    }

    /**
     * ⛔ বিলের শাখা = তার নোঙরের শাখা, উপরের শাখা-বাছাই নয় — RCV-0143 / মালিক: *"কোনোভাবেই অন্য শাখায় নয়"* (ec, ১৯ অক্টোবর ২০২৬)।
     *
     * ⓘ আগে বিল নিত উপরের শাখা: A-র ট্যাবে খোলা ফর্ম, আরেক ট্যাবে উপরে B বাছা, জমা দিলে বিল, তার নম্বর আর খাতার সারি B-তে —
     * অথচ মাল বেরোল A-র গুদাম থেকে। ⭐ এখন ক্রম: ডাকা সেবা নিজে শাখা বললে সেটা ([[DispatchBill]] চালানের শাখা দেয়) →
     * চালানের সারি থেকে বিল হলে চালানের শাখা → বিলের গুদামের শাখা → কিছু না থাকলে আগের মতো উপরের শাখা।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    private function branchOfTheBill(array $data, ?int $warehouseId, array $lines): ?int
    {
        if (filled($data['branch_id'] ?? null)) {
            return (int) $data['branch_id'];
        }

        $challanLines = collect($lines)->pluck('delivery_challan_line_id')->filter()->map(fn ($id) => (int) $id)->values()->all();

        $branch = $challanLines === [] ? null : DeliveryChallan::query()->withoutGlobalScopes()
            ->where('company_id', CompanyContext::id())
            ->whereIn('id', DeliveryChallanLine::query()->withoutGlobalScopes()->whereIn('id', $challanLines)->select('delivery_challan_id'))
            ->whereNotNull('branch_id')
            ->value('branch_id');

        $branch ??= $warehouseId === null ? null : Warehouse::query()->withoutGlobalScopes()
            ->where('company_id', CompanyContext::id())
            ->whereKey($warehouseId)
            ->value('branch_id');

        $branch ??= CompanyContext::branchId();

        return $branch === null ? null : (int) $branch;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $lines
     */
    public function update(SalesInvoice $invoice, array $data, array $lines): SalesInvoice
    {
        $this->assertEditable($invoice);

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.no_lines')]);
        }

        // ⛔ রঙ-আছে মূল মডেলের লাইন নয় — রংটা বাছতে হয় ([[ProductVariants::refuseModels()]])
        app(ProductVariants::class)->refuseModels($lines);

        return DB::transaction(function () use ($invoice, $data, $lines) {
            /*
             * ⛔ তালার ভিতরে অবস্থা আবার — নিশ্চিত/বাতিলের মতোই (Sales লাইন-ধরা নিরীক্ষা, ১৩ অক্টোবর ২০২৬)। ⚠️ আগে "খসড়া কি না"
             * দেখা হত হাতের কপি থেকে: এক ট্যাবে নিশ্চিত আর আরেক ট্যাবে সম্পাদনা একসাথে হলে সম্পাদনা পাকা কাগজের সারি আর অঙ্ক
             * বদলে দিত — খাতা এক কথা, কাগজ আরেক।
             */
            $this->lockFresh($invoice);
            $this->assertEditable($invoice);

            $trxDate = Carbon::parse($data['trx_date'] ?? $invoice->trx_date);

            $invoice->update([
                'trx_date' => $trxDate->toDateString(),
                // ⛔ বিলের নিজের গ্রাহক — সম্পাদনায় গ্রাহক বদলায় না, তাই অন্য গ্রাহকের বাকির দিন নয় (Sales লাইন-ধরা নিরীক্ষা, ১৩ অক্টোবর ২০২৬)
                'due_on' => $this->dueOn($data, $trxDate, (int) $invoice->customer_id, $invoice->due_on?->toDateString()),
                'narration' => $data['narration'] ?? null,
                'financial_year_id' => $this->resolveFinancialYear($trxDate)->id,

                /*
                 * ⚠️ চাবিটা না এলে **আগেরটাই থাকে**, শূন্য নয়।
                 *
                 * ⓘ ধরে-রাখা বিল তোলার সময় ([[PosService::resume]]) পর্দা
                 * মাথার সব ঘর ফেরত পাঠায় না। ⛔ `?? '0'` লিখলে কাউন্টারে
                 * মেলানো পয়সাটা তোলার পর নীরবে মুছে যেত, আর মোট বদলে
                 * যেত এমনভাবে যে কেউ কারণ খুঁজে পেত না।
                 */
                'rounding_amount' => $data['rounding_amount'] ?? $invoice->rounding_amount,

                // ⓘ রাউন্ডিংয়ের একই কারণে: চাবি না এলে আগেরটাই থাকে
                'bill_discount' => $data['bill_discount'] ?? $invoice->bill_discount,
                'discount_reason' => array_key_exists('discount_reason', $data) ? $data['discount_reason'] : $invoice->discount_reason,
                'vat_exempt_reason' => array_key_exists('vat_exempt_reason', $data) ? $data['vat_exempt_reason'] : $invoice->vat_exempt_reason,
                'vat_exempt_ref' => array_key_exists('vat_exempt_ref', $data) ? $data['vat_exempt_ref'] : $invoice->vat_exempt_ref,
                'freight_charge' => $data['freight_charge'] ?? $invoice->freight_charge,
                // ⭐ হাতের বিলের নম্বর — ধরে-রাখা বিল তুলে বেচলেও বসে; না এলে আগেরটাই
                'manual_no' => $data['manual_no'] ?? $invoice->manual_no,
            ]);

            /*
             * ⭐ বিলের নিজের সারিতে বসা অফার (কাউন্টার) — সারি নতুন করে বসার আগে উল্টানো।
             * ⚠️ পুরনো সারির আইডিতে বাঁধা অফার নইলে অনাথ থাকত: ছাদের টাকা "খরচ" ধরে থাকত এমন সারিতে যেটা আর নেই
             *   (চালানের একই কারণ, [[ChallanOffers::reverseAll()]])। ⓘ নতুন সারিতে পর্দা আবার পাঠায় ([[replaceLines()]] `offers`)।
             */
            app(SalesOffers::class)->reverseAll(SalesInvoice::drillSourceType(), (int) $invoice->id);

            $this->replaceLines($invoice, $lines);

            return $invoice->fresh(['lines']);
        });
    }

    /**
     * ⭐ অন্য পর্দায় দাম-ঠিক-হওয়া রাখা বিল (যেমন বিউটি, [[\App\Core\Contracts\BillPricedElsewhere]]) কাউন্টারে শেষ হওয়ার আগে — কেবল
     *   তারিখ, বছর, বাকির দিন আর হাতের নম্বর; সারি যেমন আছে তেমন।
     * ⛔ [[update()]] নয়: সেটা সারি মুছে নতুন লেখে আর বিলের সব অফার উল্টায় — বিউটির স্বাগত কুপনের ব্যবহার মুছে যেত অথচ ছাড়টা
     *   দামেই থাকত (কুপন আবার খাটত)। ⓘ রাউন্ডিং চালু থাকলে ([[wholeTaka()]]) মোট নতুন তারিখেও পূর্ণ টাকায় — শেষ ধাপটা এখানেই।
     *
     * @param  array<string, mixed>  $data
     */
    public function keepPricedLines(SalesInvoice $invoice, array $data): SalesInvoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $this->lockFresh($invoice);
            $this->assertEditable($invoice);

            $trxDate = Carbon::parse($data['trx_date'] ?? $invoice->trx_date);
            $head = [
                'trx_date' => $trxDate->toDateString(),
                'due_on' => $this->dueOn($data, $trxDate, (int) $invoice->customer_id, $invoice->due_on?->toDateString()),
                'financial_year_id' => $this->resolveFinancialYear($trxDate)->id,
                'manual_no' => $data['manual_no'] ?? $invoice->manual_no,
            ];
            if ($this->wholeTaka) {
                $before = bcsub((string) $invoice->total, (string) ($invoice->rounding_amount ?? '0'), 4);
                $head['rounding_amount'] = self::roundingFor($before);
                $head['total'] = bcadd($before, $head['rounding_amount'], 4);
            }
            $invoice->update($head);

            return $invoice->fresh(['lines']);
        });
    }

    /**
     * বিলটা খাতায় বসানো — আয়, প্রাপ্য, আর বিক্রীত পণ্যের ব্যয়।
     */
    /**
     * @param  string  $payingNow  এই বিলের সাথেই কাউন্টারে গোনা টাকা।
     *                             ⓘ কেবল ধারের সীমা মাপতে ব্যবহৃত — আদায়ের
     *                             কাগজ এটা বসায় না, সেটা ডাকা পক্ষের কাজ।
     *                             ⚠️ ঘরটা না দিলে বিলটা পুরোপুরি বাকি ধরা হয়।
     */
    public function confirm(SalesInvoice $invoice, string $payingNow = '0'): SalesInvoice
    {
        if ($invoice->status !== DocumentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.only_draft_confirms', ['no' => $invoice->document_no]),
            ]);
        }

        // ⭐ গাড়ি ভাড়া বসানো বাকি থাকলে বিল নিশ্চিত হয় না (মালিক, ৭ নভেম্বর ২০২৬, নমুনা "ok"; [[FarePayment::owesAnAmount()]])
        app(FarePayment::class)->assertInvoiceFareSet($invoice);

        /*
         * ⛔ কাউন্টারে আটকে থাকা বিক্রয় এই দরজা দিয়ে নিশ্চিত হয় না — ১৯ সেপ্টেম্বর।
         *
         * ⚠️ এখানে নিশ্চিত হলে বিলটা খাতায় বসত, অথচ চালান খসড়াই থাকত (মাল
         * বের হওয়ার হিসাব নেই) আর ডিপোজিটের ভাউচার খাতায় উঠত না — অর্থাৎ
         * অনুমোদনের পুরো নিয়মটা এক চাপে এড়িয়ে যাওয়া যেত।
         *
         * ⓘ ঠিক পথটা [[DirectSaleService::finishHeld()]], আর সে চালানটা **আগে**
         * নিশ্চিত করে তারপর এখানে আসে — তাই তখন এই পাহারা বাধা দেয় না।
         */
        /*
         * ⚠️ শর্তটা ২৫ সেপ্টেম্বর ২০২৬-এ সংশোধিত।
         *
         * আগে লেখা ছিল `isHeldAtCounter() && challanStillDraft()` — অর্থাৎ
         * **জমা সইয়ের অপেক্ষায় আছে কি**, সেটাও দেখা হত। ⛔ কিন্তু কাউন্টারের
         * "খসড়া রাখুন" বোতামে বানানো কাগজে কোনো জমাই নেই, তাই প্রথম শর্তটা
         * মিথ্যা হত আর বিলটা এই দরজা দিয়েই নিশ্চিত হয়ে যেত।
         *
         * ⓘ ফলটা ঠিক উপরের মন্তব্যে লেখা বিপদটাই: **বিল খাতায় বসত, চালান
         * খসড়াই থাকত** — কাগজে বিক্রি, গুদামে মাল।
         *
         * ⭐ চালান খসড়া থাকা মানেই মাল বেরোয়নি; জমা থাক বা না থাক, সেটা
         * আলাদা প্রশ্ন। তাই শর্তটা এখন একটাই।
         */
        if ($this->challanStillDraft($invoice)) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.held_use_finish', ['no' => $invoice->document_no]),
            ]);
        }

        $invoice->loadMissing(['lines.product', 'lines.challanLine', 'warehouse', 'customer']);

        if ($invoice->lines->isEmpty()) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.no_lines')]);
        }

        /*
         * ⚠️ ধরে রাখা বিল হলে আটকানো মালটা আগে ছাড়ো।
         *
         * নিচে `floor` কমানো হয় — মাল সত্যিই বেরিয়ে যায়। সংরক্ষণটা
         * তখনো রয়ে গেলে হিসাবটা দাঁড়াত:
         *
         *   floor      −১০   বিক্রি হয়ে গেছে
         *   reserved   +১০   রয়ে গেছে
         *   available  −২০   ← যা কোনোদিন সত্যি ছিল না
         *
         * অর্থাৎ **মাল বিক্রি হয়ে যাওয়ার পরেও আটকে থাকত, চিরকাল** —
         * আর কেউ ধরতে পারত না, কারণ কোথাও কিছু ভাঙত না; কেবল
         * "বিক্রয়যোগ্য" সংখ্যাটা রোজ একটু একটু করে মিথ্যা হত।
         *
         * ⛔ আগে শর্ত ছিল `parked_at`-এ — কিন্তু ফিরিয়ে আনলে (`resume`) ওটা মুছে যায়, তাই আবার খুলে বেচা বিলের
         * সংরক্ষণ চিরকাল থেকে যেত (অডিট গ১২, ৪ অক্টোবর ২০২৬)। ⭐ এখন সবসময় ডাকা হয়: এই বিলের নামে খাতায় যতটা
         * ধরা আছে ততটাই ফেরে, কিছু না থাকলে কিছুই নয় ([[ParkedStockReservation::release()]])।
         */
        app(ParkedStockReservation::class)->release($invoice);

        /*
         * লেনদেনের বাইরে, ইচ্ছাকৃতভাবে।
         *
         * ভেতরে রাখলে ব্যতিক্রমটা অনুরোধের সারিটাও রোল-ব্যাক করত —
         * অর্থাৎ প্রতিবার নিশ্চিত চাপলে একটা নতুন অনুরোধ তৈরি হয়ে
         * সাথে সাথে মুছে যেত, আর অনুমোদনকারীর তালিকায় কোনোদিন কিছু
         * আসত না।
         */
        /*
         * ধারের সীমা — মাল বেরোনোর ঠিক আগে।
         *
         * ── কী ভাঙা ছিল ─────────────────────────────────────────────
         * সীমাটা দেখা হত **কেবল বিক্রয় আদেশে**। কিন্তু ডিপোতে বেশিরভাগ
         * বিল আদেশ ছাড়াই হয় — কাউন্টারে, সরাসরি বিক্রয়ে, বা চালান
         * থেকে। ফলে যে গ্রাহকের সীমা পেরিয়ে গেছে তাঁকেও দিব্যি বাকিতে
         * মাল দেওয়া যেত, আর সীমাটা কেবল ওই এক পথেই সত্যি ছিল।
         *
         * এখানেই দেখা হয়, কারণ **এখানেই মাল বেরোয় আর পাওনা জন্মায়** —
         * খসড়া বিলে কারও কিছু যায় আসে না।
         */
        $this->assertWithinCreditLimit($invoice, $payingNow);

        $this->assertDiscountApproved($invoice);

        /*
         * ⛔ মার্জিনের দেয়াল আবার — বিলে দর বা ছাড় চালানের চেয়ে কমলে (NEXUS §৩২)।
         * ⓘ চালানের দরে পাশ করা বিক্রি বিলে নেমে গেলে এখানেই ধরা পড়ে ([[MarginGuard]])।
         */
        app(MarginGuard::class)->assertMargin($invoice);

        return DB::transaction(function () use ($invoice, $payingNow) {
            /*
             * ⛔ ধারের সীমা আবার — এবার গ্রাহকের সারিতে তালা দিয়ে, ২৭ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ উপরের [[assertWithinCreditLimit()]] লেনদেনের বাইরে: দুই কাউন্টার
             * একই মুহূর্তে একই গ্রাহকের বিল নিশ্চিত করলে দুইজনেই পুরনো ছবি
             * দেখত। ⭐ এখানে তালা পড়ে, আর সীমা-বকেয়া তাজা সারি থেকে
             * ([[CreditExposure::assertRoomLocked()]])।
             *
             * ⚠️ লেনদেনের **প্রথম** কাজ — আগে কিছু পড়লে InnoDB-র ছবি পুরনো
             * থাকত। ⛔ যুক্তিগুলো হুবহু উপরের মতো, `exceptInvoiceId` সহ —
             * খসড়া অবস্থায় এই বিল নিজেই সীমা আটকে রেখেছিল।
             */
            if ($invoice->customer !== null) {
                $this->credit->assertRoomLocked(
                    customer: $invoice->customer,
                    adding: (string) $invoice->total,
                    payingNow: $this->money($payingNow),
                    exceptInvoiceId: (int) $invoice->id,
                    paper: CreditPaper::of('invoice', $invoice),
                );
            }

            /*
             * ⛔ বিলের সারিতেও তালা, অবস্থা তাজা — abos-63-এর তালিকা (abos-bb-র নিরীক্ষার বাকি), ২ অক্টোবর ২০২৬
             * ([[TheSameBillWasConfirmedFromTwoTabsTest]])। ⓘ উপরের "খসড়া কি না" হাতের কপি থেকে, লেনদেনের বাইরে:
             * দুই ট্যাব থেকে একই বিল নিশ্চিত হলে দ্বিতীয়টাও ঢুকত আর মাল আবার বের করতে যেত — খাতার দরজা শেষে
             * আটকাত, কিন্তু ভাঙা পাতায়। ⚠️ গ্রাহকের তালার **পরে** — সীমার তালা লেনদেনের প্রথম পড়া থাকতেই হয়।
             */
            $this->lockFresh($invoice);

            if ($invoice->status !== DocumentStatus::DRAFT) {
                throw ValidationException::withMessages([
                    'status' => __('sales::validation.only_draft_confirms', ['no' => $invoice->document_no]),
                ]);
            }

            // ⛔ আটকানো (অনলাইন) আদেশের মাল বিলে নয় — তালার ভেতরে ([[SalesOrderHolds]]; Sales কমার্স চেনে না)
            foreach (array_unique($this->ordersOf($invoice)) as $orderId) {
                $reason = app(SalesOrderHolds::class)->heldReason((int) $orderId);

                if ($reason !== null) {
                    throw ValidationException::withMessages([
                        'status' => __('sales::validation.order_held', [
                            'no' => (string) SalesOrder::acrossBranches()->whereKey($orderId)->value('document_no'),
                            'reason' => $reason,
                        ]),
                    ]);
                }
            }

            // ⭐ আসল নম্বর এখন — মাল আর খাতা নিচে এই নম্বরেই লেখা হয়
            $this->giveTheSaleItsNumber($invoice);

            /*
             * চালান ছাড়া লাইনের মাল এখনই বেরোয়।
             *
             * কাউন্টার বিক্রিতে চালান কাটা হয় না — গ্রাহক টাকা দিয়ে মাল
             * নিয়ে চলে যান। তখন বিলই একমাত্র জায়গা যেখানে স্টক নামতে
             * পারে; না নামালে বেচা মাল গুদামে থেকে যেত।
             */
            foreach ($invoice->lines as $line) {
                if ($line->challanLine !== null) {
                    continue;
                }

                // ⭐ সেবা লাইন (মজুরি, ফি) — মাল নেই, তাই কিছু বেরোয় না; আয় আর ভ্যাট নিচে খাতায় স্বাভাবিক (CO সিদ্ধান্ত ক, ১৬ ডিসেম্বর ২০২৬)
                if ($line->product?->isService()) {
                    continue;
                }

                $warehouse = $invoice->warehouse ?? $this->defaultWarehouse();

                /*
                 * রান্না করা খাবার — পণ্যটা নয়, তার উপকরণগুলো কমে।
                 *
                 * ── কেন এখানে, আর কেন `continue` ─────────────────────
                 * "চিকেন বিরিয়ানি" নামে কিছু গুদামে ঢোকে না, তাই তার
                 * নিজের কোনো স্টক নেই। তার সারিতে সাধারণ নিয়মে স্টক
                 * কমাতে গেলে ঋণাত্মক স্টক তৈরি হত — একটা জিনিসের, যা
                 * কোনোদিন কেনাই হয়নি।
                 *
                 * ── হাঁড়িতে-রান্না এখানে আসে না ──────────────────────
                 * `consumesOnSale()` কেবল `to_order`-এ সত্যি। হাঁড়ির
                 * খাবার একটা সত্যিকারের স্টক-আইটেম — উৎপাদনের সময় সে
                 * গুদামে ঢোকে — তাই তার বিক্রি নিচের সাধারণ পথেই যায়,
                 * আর সেটাই ঠিক। দুই জায়গায় কমালে চাল দুইবার খরচ হত।
                 */
                if ($this->recipes->consumesOnSale((int) $line->product->id)) {
                    $this->assertRecipeCanBeCooked($line->product, $warehouse, (string) $line->qty);

                    /*
                     * ⛔ গুদাম ছাড়া রান্না হয় না, আর চুপচাপ এগোনো যায় না।
                     *
                     * ⚠️ আগে `consume()` `Warehouse` টাইপ চাইত, তাই `null`
                     * এলে TypeError হত — কুৎসিত, কিন্তু **জোরে**। এখন
                     * চুক্তিটা `int $warehouseId` চায়, আর `$warehouse?->id`
                     * লিখলে `null` নীরবে `0` হয়ে যেত — অর্থাৎ উপকরণ
                     * কাটা হত একটা অস্তিত্বহীন গুদাম থেকে, আর কেউ জানত না।
                     *
                     * ⓘ তাই শর্তটা স্পষ্ট, আর বার্তাটা ব্যবহারকারীর ভাষায়।
                     */
                    if ($warehouse === null) {
                        throw ValidationException::withMessages([
                            'lines' => __('sales::validation.cooking_needs_a_warehouse', [
                                'product' => $line->product->name(),
                            ]),
                        ]);
                    }

                    $this->recipes->consume(
                        dishId: (int) $line->product->id,
                        servings: (string) $line->qty,
                        warehouseId: (int) $warehouse->id,
                        sourceType: SalesInvoice::STOCK_SOURCE,
                        sourceId: $invoice->id,
                        date: $invoice->trx_date->toDateString(),
                        documentNo: $invoice->document_no,
                    );

                    continue;
                }

                $this->assertEnoughToSell($line->product, $warehouse, (string) $line->qty);

                /*
                 * ⭐ চালানের মতোই লট ধরে — Inventory অডিট গ১০, ৪ অক্টোবর ২০২৬।
                 *
                 * ⛔ আগে `move()` লট ছাড়া: পণ্যের মোট কমত, কোনো লট কমত না, আর লটের ছাপা দামের সীমা কেউ মাপত না।
                 * ⓘ `issue()` লট ধরা পণ্যে আগে-মেয়াদ ক্রমে লট বাছে (চালানের [[DeliveryChallanService::confirm()]]-এর একই ডাক);
                 * লটহীন পণ্যে একটাই সারি, `batch_id` খালি — আগের আচরণ হুবহু।
                 */
                $movements = $this->stock->issue(
                    product: $line->product,
                    warehouse: $warehouse,
                    sourceType: SalesInvoice::STOCK_SOURCE,
                    sourceId: $invoice->id,
                    qty: (string) $line->qty,
                    date: $invoice->trx_date,
                    documentNo: $invoice->document_no,
                );

                $this->assertWithinPrintedPrice($line, $movements);
            }

            $this->takeCostFromLayers($invoice);
            $this->postToLedger($invoice);

            /*
             * ⭐ বিক্রিটা কার — পাকা হওয়ার মুহূর্তের ছবি (মালিক, ২৩ নভেম্বর ২০২৬; [[SalesResponsibility]])।
             * ⓘ `created_by` ছোঁয়া হয় না — ওটা "বিল করেছেন"; অফিসে বিল কাটলেও কৃতিত্ব দায়িত্বের মানুষের।
             * ⓘ আগে থেকে বসানো থাকলে (বাতিলের বদলি বিল মূলের জন কপি করে আনলে) বদলায় না।
             */
            if ($invoice->sales_person_id === null) {
                $invoice->sales_person_id = app(SalesResponsibility::class)->forInvoice($invoice);
            }

            $invoice->update(['status' => DocumentStatus::CONFIRMED]);

            // ⭐ আদেশের বিলের অগ্রগতি — খাতা বসার পরে, একই লেনদেনে (SO+DO ধাপ ৫; [[OrderProgress::refreshOrders()]])
            app(OrderProgress::class)->refreshOrders($this->ordersOf($invoice));

            /*
             * ⛔ আদেশে কাটা টাকার কুপন এই বিলের ক্রেডিট নোটে — পুরো-ERP পুনঃঅডিট, ৯ অক্টোবর ২০২৬ (প্রমোশন ১৮;
             * [[TheOrderCouponReachesTheBillTest]])। ⓘ আগে আদেশের কুপন কখনো খাতায় পৌঁছাত না; বিলের অঙ্কের বেশি নয়।
             */
            app(SalesOffers::class)->carryOrderCoupons($this->ordersOf($invoice), (int) $invoice->id, $invoice->fresh()->noteCreditRoom(null));

            $confirmed = $invoice->fresh(['lines']);

            /*
             * ঘটনাটা লেনদেনের **পরে**, ভেতরে নয়।
             *
             * ── কেন ─────────────────────────────────────────────────
             * ভেতরে ছুড়লে শ্রোতা এমন একটা বিল দেখত যা এখনো কমিট হয়নি।
             * শ্রোতা SMS পাঠালে আর তারপর লেনদেনটা রোল-ব্যাক করলে গ্রাহক
             * একটা বিলের খবর পেতেন যেটার অস্তিত্বই নেই — আর সেটা ফেরত
             * নেওয়ার কোনো উপায় নেই।
             *
             * afterCommit ব্যবহার করা হয়েছে, নিজে হাতে লেনদেনের বাইরে
             * সরিয়ে নয়: confirm() নিজেই নেস্টেড লেনদেনে ডাকা হতে পারে
             * (POS-এ বিল ও আদায় একসাথে), আর তখন "বাইরে" মানে ভুল
             * জায়গা — সবচেয়ে বাইরের লেনদেনটা তখনো খোলা।
             */
            DB::afterCommit(fn () => event(InvoiceConfirmed::from($confirmed)));

            return $confirmed;
        });
    }

    /**
     * ⛔ নিশ্চিত বিল বাতিল বা মোছা যায় না — মালিক, ২ অক্টোবর ২০২৬ ([[docs/বিক্রয়ের কাজের ধারা — ২ অক্টোবর.md]] §৪)।
     *
     * *"ইনভয়েসের পরে … মোছা কখনো নয়"*: গেট পাসের আগে কেবল সম্পাদনা (খাতা উল্টে আবার বসে, নম্বর একই), পরে কেবল
     * ফেরত বা ক্রেডিট নোট, মালিকের সইসহ। ⓘ দেয়ালটা এখানে, সেবায় — কাউন্টার, বিলের পাতা, তালিকার বোতাম,
     * API, সবাই এই পথেই আসে; বোতাম লুকানো কেবল সুবিধা। খসড়া বিল (ধরা কাউন্টার-বিক্রয়সহ) আগের মতোই বাতিল হয়।
     */
    private function assertNotPosted(SalesInvoice $invoice): void
    {
        if ($invoice->status === DocumentStatus::CONFIRMED) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.posted_invoice_stays', ['no' => $invoice->document_no]),
            ]);
        }
    }

    /**
     * বাতিল — কেবল খসড়া ([[assertNotPosted()]]); ধরা মাল ছাড়া পায়।
     */
    public function cancel(SalesInvoice $invoice, string $reason, Carbon|string|null $onDate = null): SalesInvoice
    {
        if ($invoice->status === DocumentStatus::CANCELLED) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.already_cancelled', ['no' => $invoice->document_no]),
            ]);
        }

        $this->assertNotPosted($invoice);

        $invoice->loadMissing(['lines.product', 'lines.challanLine', 'warehouse']);

        $this->assertNotCollected($invoice);
        $this->assertNoLiveReturn($invoice);

        $date = $onDate === null ? now() : Carbon::parse($onDate);

        return DB::transaction(function () use ($invoice, $reason, $date) {
            /*
             * ⛔ সারি আটকে অবস্থাটা আবার পড়া — চূড়ান্ত অডিট, ৩০ সেপ্টেম্বর ২০২৬।
             *
             * আগে "আগেই বাতিল কি না" দেখা হত হাতে ধরা মডেলে, আর ধরা মাল ছাড়া হত লেনদেনের **বাইরে**।
             * দুইবার চাপে দুইটা অনুরোধই খসড়া দেখত আর দুইবার মাল ছাড়ত — `reserved` শূন্যের নিচে নামত,
             * আর কাউন্টার অন্য বিলের জন্য ধরা মাল বেচত। ⓘ এখন দ্বিতীয়জন তালা খোলার অপেক্ষায় থাকে,
             * তারপর বাতিল দেখে ফেরে। পাহারা: [[AParkedBillCancelledTwiceReleasesItsGoodsOnceTest]]।
             */
            $locked = SalesInvoice::acrossBranches()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === DocumentStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => __('sales::validation.already_cancelled', ['no' => $invoice->document_no]),
                ]);
            }

            // ⛔ তালার ভিতরে আবার — হাতে ধরা খসড়ার মধ্যে কেউ নিশ্চিত করে ফেললে
            $this->assertNotPosted($locked);

            /*
             * বাতিল হলে আটকানো মাল ছাড়া পায় — মালিকের নিয়মের অন্য অর্ধেক
             * ("যতক্ষণ না cancel করছি")।
             *
             * ⓘ নিচের ব্লকটা কেবল CONFIRMED বিলের স্টক ফেরায়, আর ধরে রাখা বিল
             * DRAFT অবস্থায় থাকে — দুইটা আলাদা প্রশ্ন, তাই আলাদা জায়গা।
             */
            // ⭐ গ১২ — `parked_at` দেখে নয়: ফিরিয়ে আনা বিলে ওটা মোছা, অথচ সংরক্ষণ তখনো খাতায়; ধরা না থাকলে কিছুই হয় না
            app(ParkedStockReservation::class)->release($invoice);

            if ($locked->status === DocumentStatus::CONFIRMED) {
                $this->unpost($invoice, $date, $reason);
            }

            $invoice->update([
                'status' => DocumentStatus::CANCELLED,
                'cancelled_by' => auth()->id(),
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $invoice->fresh(['lines']);
        });
    }

    /**
     * ⭐ নিশ্চিত বিক্রি সম্পাদনার প্রথম ধাপ — মালিক, ২ অক্টোবর ২০২৬ ([[SaleEditor]])।
     *
     * ⓘ বাতিলের হুবহু উল্টো ([[unpost()]]) — চালান ছাড়া বেরোনো মাল, খরচের স্তর, খাতা — তারপর বিল কাউন্টারের খসড়ার
     * অবস্থায়, নম্বর অক্ষত। ⛔ একা ডাকার জন্য নয়: বিক্রি-সম্পাদকের লেনদেনের ভিতরে, যেখানে পরের ধাপ আবার নিশ্চিত করে।
     */
    public function takeBackForEdit(SalesInvoice $invoice, Carbon $date, string $reason): void
    {
        if ($invoice->status !== DocumentStatus::CONFIRMED) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.edit_only_confirmed', ['no' => $invoice->document_no]),
            ]);
        }

        $invoice->loadMissing(['lines.product', 'lines.challanLine', 'warehouse']);

        $this->unpost($invoice, $date, $reason);

        // ⓘ কাউন্টারের খসড়ার চিহ্ন — পর্দার ছবি; কাউন্টার এটা দেখেই বিলটা "রাখা" বলে চেনে ([[DirectSaleService::parkedFor()]])
        // ⛔ দায়িত্বের ছাপও মোছা — সম্পাদনায় গ্রাহক বা তারিখ বদলাতে পারে, আবার নিশ্চিত করলে নতুন করে বসে ([[SalesResponsibility]], মালিক, 23 Nov 2026)
        $invoice->update(['status' => DocumentStatus::DRAFT, 'counter_draft' => $invoice->counter_screen ?? [], 'sales_person_id' => null]);
    }

    /**
     * ⭐ বাতিল-ইনভয়েসের পথ — মালিক, ৪ অক্টোবর ২০২৬ ([[SalesInvoiceCancellationService]])।
     *
     * ⓘ সম্পাদনার একই উল্টানো ([[unpost()]]), কিন্তু বিল খসড়ায় ফেরে না — বাতিল হয়ে থাকে, আর উল্টো সারিগুলো বাতিল-
     * ইনভয়েসের নিজের নম্বরে (`$paperNo`)। ⛔ একা ডাকার জন্য নয়: বাতিল-ইনভয়েসের লেনদেন আর তালার ভিতরে, যেখানে গেট পাস,
     * আদায় আর ফেরতের পাহারা আগেই দাঁড়িয়েছে।
     */
    public function reverseForCancellation(SalesInvoice $invoice, Carbon $date, string $reason, string $paperNo, ?int $userId): void
    {
        if ($invoice->status !== DocumentStatus::CONFIRMED) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.edit_only_confirmed', ['no' => $invoice->document_no]),
            ]);
        }

        $invoice->loadMissing(['lines.product', 'lines.challanLine', 'warehouse']);

        // ⭐ অফার, উপহার, কুপন আর পয়েন্টও ফেরে — চালানের সাধারণ বাতিলের মতো (পুরো ERP অডিট, প্রমোশন ⛔১, ৬ অক্টোবর ২০২৬)
        app(SalesOffers::class)->reverseAll(SalesInvoice::drillSourceType(), (int) $invoice->id);

        // ⭐ বিল বাতিল — এই বিলের ক্যাশব্যাক/রেফারেলের ক্রেডিট পুরোটা ফেরত, একবারই ([[GiftCardService::clawback()]], ১৮ ডিসেম্বর ২০২৬)
        app(\App\Core\Contracts\CounterGiftCards::class)->clawback($invoice, 'cancel:'.$invoice->id, '1');

        $this->unpost($invoice, $date, $reason, $paperNo);

        $invoice->update([
            'status' => DocumentStatus::CANCELLED,
            'cancelled_by' => $userId,
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
        ]);

        event(\App\Modules\Sales\Events\InvoiceCancelled::from($invoice, $paperNo));

        // ⭐ বাতিল-ইনভয়েসের পথেও (SO+DO ধাপ ৫)
        app(OrderProgress::class)->refreshOrders($this->ordersOf($invoice));
    }

    /**
     * বিলটা যে আদেশ(গুলো)র — বিলের সারি → চালানের সারি → চালানের মাথা বা আদেশ-সারি।
     *
     * @return list<int>
     */
    public function ordersOf(SalesInvoice $invoice): array
    {
        $rows = DB::table('sal_invoice_lines as il')
            ->join('sal_challan_lines as cl', 'cl.id', '=', 'il.delivery_challan_line_id')
            ->join('sal_challans as c', 'c.id', '=', 'cl.delivery_challan_id')
            ->leftJoin('sal_order_lines as ol', 'ol.id', '=', 'cl.sales_order_line_id')
            ->where('il.sales_invoice_id', $invoice->id)
            ->get(['c.sales_order_id as head', 'ol.sales_order_id as line']);

        $ids = [];

        foreach ($rows as $row) {
            foreach ([$row->head, $row->line] as $id) {
                if ($id !== null) {
                    $ids[] = (int) $id;
                }
            }
        }

        return $ids;
    }

    /**
     * নিশ্চিত বিলের সব ছাপ উল্টো — বাতিল আর সম্পাদনা, দুই পথের একই অংশ।
     *
     * @param  string|null  $paperNo  উল্টো সারির কাগজ-নম্বর — বাতিল-ইনভয়েস হলে তারটা; না দিলে বিলেরটা
     */
    private function unpost(SalesInvoice $invoice, Carbon $date, string $reason, ?string $paperNo = null): void
    {
        $this->putTheGoodsBack($invoice, $date, $reason, $paperNo);
        $this->putCostBackInLayers($invoice, $date);

        // a bill paid before in full with no goods left no voucher ([[postCostOnly()]]) - nothing to turn back
        if (bccomp((string) $invoice->total, '0', 4) === 0 && bccomp((string) $invoice->cost_of_goods, '0', 4) <= 0
            && ! \App\Models\LedgerEntry::query()->where('source_type', SalesInvoice::drillSourceType())->where('source_id', $invoice->id)->exists()) {
            return;
        }

        $this->posting->reverse(
            sourceType: SalesInvoice::drillSourceType(),
            sourceId: $invoice->id,
            reversalDate: $date,
            reason: $reason,
            documentNo: $paperNo,
        );
    }

    /**
     * ⭐ বাতিল বিলের মাল FIFO স্তরে ফেরে — যে স্তর থেকে যতটা, যে দামে গিয়েছিল — ২৭ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ কী ঘটত ──────────────────────────────────────────────────────
     * বাতিলে খাতা উল্টাত (Cr ৫১০০ / Dr ১১২০) আর মাল তাকে ফিরত, কিন্তু
     * confirm-এ [[takeCostFromLayers()]] যে স্তর টেনেছিল তা টানাই থেকে যেত।
     * ⓘ হাতে গোনা: সাবান ১০০ @ ৪০, ৮টা বেচে বিল + চালান বাতিল → তাকে ১০০,
     * অথচ স্তরে ৯২ (৩,৬৮০)। ⚠️ মজুদ খাত ৪,০০০ ফিরে পেত, মজুদ রিপোর্ট
     * পেত না — আর চালানটা আবার বিল করলে একই মালের খরচ দুইবার টানা হত।
     *
     * ── কেন আজকের দর বা গড় নয় ──────────────────────────────────────────
     * খাতার উল্টো দাখিলা ঠিক confirm-এর খরচটাই ফেরায়; স্তরও তাই ঠিক
     * সেই টানগুলোই ফেরায় ([[CostLayerService::returnToLayers()]])।
     *
     * ⓘ পণ্য ধরে একবার ডাকা হয়, আর `returnedBy` কেবল **এই** বিলের বাতিল-
     * সারি গোনে — নইলে একই স্তর থেকে টানা অন্য বিলের বাতিল এই বিলের
     * জায়গা খেয়ে ফেলত।
     *
     * ⭐ এই বিলের নামে যে খরচ টানা হয়েছিল আর এখনো ফেরেনি, পণ্য ধরে পুরোটা — Inventory অডিট ম১৬, ৫ অক্টোবর ২০২৬।
     * ⛔ আগে বিলের সারি ধরে গোনা হত আর রান্না করা খাবার বাদ যেত: উপকরণ তাকে ফিরলেও তাদের খরচ স্তরে ফিরত না।
     * ⚠️ তাকে ফেরা মাল ([[putTheGoodsBack()]]) ধরে গোনা যায় না: চালানের সারির মাল চালানের নামে তাকে থাকে, কিন্তু
     * তার খরচ টানা হয়েছিল বিলের নামে ([[takeCostFromLayers()]]) — সেটাও ফেরে। ⓘ সব টানই ফেরে বলে লট আপনিই মেলে:
     * প্রতিটা টান তার নিজের স্তরে ([[CostLayerService::returnToLayers()]])।
     */
    private function putCostBackInLayers(SalesInvoice $invoice, Carbon $date): void
    {
        $outstanding = CostLayerUse::query()
            ->whereIn('source_type', [SalesInvoice::STOCK_SOURCE, SalesInvoice::STOCK_SOURCE.':cancel'])
            ->where('source_id', $invoice->id)
            ->groupBy('product_id')
            ->selectRaw('product_id, COALESCE(SUM(qty), 0) as qty')
            ->pluck('qty', 'product_id');

        foreach ($outstanding as $productId => $qty) {
            if (bccomp((string) $qty, '0', 4) <= 0) {
                continue;
            }

            $this->costs->returnToLayers(
                product: Product::query()->findOrFail((int) $productId),
                qty: bcadd((string) $qty, '0', 4),
                issuedSourceType: SalesInvoice::STOCK_SOURCE,
                issuedSourceId: (int) $invoice->id,
                sourceType: SalesInvoice::STOCK_SOURCE.':cancel',
                sourceId: (int) $invoice->id,
                documentNo: $invoice->document_no,
                date: $date,
                returnedBy: [(int) $invoice->id],
            );
        }
    }

    /**
     * ⭐ বিক্রিতে যা তাক থেকে বেরিয়েছিল ঠিক তা-ই ফেরে — একই পণ্য, একই গুদাম, একই লট (Inventory অডিট ম১৬, ৫ অক্টোবর ২০২৬)।
     *
     * ⛔ আগে বিলের সারি ধরে সারির পণ্যটাই পরিমাণ ধরে ফিরত, লট ছাড়া:
     *   ১. অর্ডারে-রান্না খাবার কোনোদিন গুদামে ঢোকেনি, বিক্রিতে কমেছিল তার উপকরণ — উল্টানোয় খাবারের মজুদ শূন্য থেকে
     *      জন্মাত, আর উপকরণ ফিরত না;
     *   ২. বিক্রি লট ধরে বেরোয় (গ১০), কিন্তু ফেরা লটহীন সারিতে — লট খালিই থাকত, পণ্যের মোট কেবল মিলত।
     * ⓘ এখন এই বিলের নিজের সারি (উৎস + তার ফেরত) পণ্য-গুদাম-লট ধরে যোগ করে যতটা এখনো বাইরে, ততটা ফেরে — সম্পাদনার পরে
     * আবার নিশ্চিত হয়ে আবার উল্টালেও কিছুই দুইবার ফেরে না। চালানের মাল এখানে আসে না: সে চালানের সারি, বিলের নয়।
     */
    private function putTheGoodsBack(SalesInvoice $invoice, Carbon $date, string $reason, ?string $paperNo): void
    {
        $out = StockMovement::query()
            ->whereIn('source_type', [SalesInvoice::STOCK_SOURCE, SalesInvoice::STOCK_SOURCE.':cancel'])
            ->where('source_id', $invoice->id)
            ->groupBy('product_id', 'warehouse_id', 'batch_id')
            ->selectRaw('product_id, warehouse_id, batch_id, COALESCE(SUM(floor_change), 0) as net')
            ->orderBy('product_id')
            ->get();

        foreach ($out as $row) {
            $qty = bcmul((string) $row->net, '-1', 4);

            if (bccomp($qty, '0', 4) <= 0) {
                continue;
            }

            $product = Product::query()->findOrFail((int) $row->product_id);
            $batch = $row->batch_id === null ? null : Batch::query()->findOrFail((int) $row->batch_id);

            $this->stock->move(
                product: $product,
                warehouse: Warehouse::query()->findOrFail((int) $row->warehouse_id),
                sourceType: SalesInvoice::STOCK_SOURCE.':cancel',
                sourceId: $invoice->id,
                floor: $qty,
                date: $date,
                documentNo: $paperNo ?? $invoice->document_no,
                narration: $reason,
                batch: $batch,
            );
        }
    }

    private function postToLedger(SalesInvoice $invoice): void
    {
        $total = (string) $invoice->total;

        if (bccomp($total, '0', 4) <= 0) {
            if (! $this->paidBeforeInFull($invoice)) {
                throw ValidationException::withMessages([
                    'lines' => __('sales::validation.zero_value_invoice'),
                ]);
            }
            $this->postCostOnly($invoice);

            return;
        }

        // ⓘ বিলে যোগ করা গাড়িভাড়া বিক্রয় নয় — নিজের আয়ের খাতে (IFRS ১৫, আমরা মূল পক্ষ; ৪ অক্টোবর ২০২৬)
        $freight = (string) ($invoice->freight_charge ?? '0');
        $net = bcsub(bcsub($total, (string) $invoice->tax, 4), $freight, 4);
        $cost = (string) $invoice->cost_of_goods;

        $lines = [
            [
                'account_id' => $this->account(StandardChart::RECEIVABLE)->id,
                'debit' => $total,
                'party_type' => 'customer',
                'party_id' => $invoice->customer_id,
                'narration' => __('sales::message.receivable', ['no' => $invoice->document_no]),
            ],
            [
                'account_id' => $this->account(StandardChart::SALES)->id,
                'credit' => $net,
                'narration' => __('sales::message.sale', ['no' => $invoice->document_no]),
            ],
        ];

        if (bccomp((string) $invoice->tax, '0', 4) > 0) {
            $lines[] = [
                'account_id' => $this->account(StandardChart::VAT_PAYABLE)->id,
                'credit' => (string) $invoice->tax,
                'narration' => __('sales::message.output_vat', ['no' => $invoice->document_no]),
            ];
        }

        if (bccomp($freight, '0', 4) > 0) {
            $lines[] = [
                'account_id' => $this->account(StandardChart::FREIGHT_INCOME)->id,
                'credit' => $freight,
                'narration' => __('sales::message.freight_charged', ['no' => $invoice->document_no]),
            ];
        }

        /*
         * বিক্রীত পণ্যের ব্যয় — একই পোস্টিং-এ, আলাদা ভাউচারে নয়।
         *
         * আলাদা করলে একটা বসে অন্যটা ব্যর্থ হতে পারত, আর তখন আয় থাকত
         * অথচ খরচ থাকত না — মুনাফা বাস্তবের চেয়ে বেশি দেখাত, আর কেউ
         * টের পেত না।
         */
        if (bccomp($cost, '0', 4) > 0) {
            $lines[] = [
                'account_id' => $this->account(StandardChart::COST_OF_GOODS_SOLD)->id,
                'debit' => $cost,
                'narration' => __('sales::message.cost_of_goods', ['no' => $invoice->document_no]),
            ];
            $lines[] = [
                'account_id' => $this->account(StandardChart::INVENTORY)->id,
                'credit' => $cost,
                'narration' => __('sales::message.stock_out', ['no' => $invoice->document_no]),
            ];
        }

        $this->posting->post(
            sourceType: SalesInvoice::drillSourceType(),
            sourceId: $invoice->id,
            trxDate: $invoice->trx_date,
            lines: $lines,
            documentNo: $invoice->document_no,
            branchId: $invoice->branch_id,
        );
    }

    /**
     * A bill worth nothing reaches the books only when every line was paid before the visit (a package session, a wallet, a
     * member's free session - [[\App\Core\Contracts\BillPricedElsewhere::paidBefore()]]): the income comes when the
     * owning module releases the prepaid liability on InvoiceConfirmed (IFRS 15), so there is no receivable and no sale here.
     * A zero rate typed at the counter, or another module's zero bill, is still refused (Abos CO, 19 Dec 2026).
     */
    private function paidBeforeInFull(SalesInvoice $invoice): bool
    {
        if (bccomp((string) $invoice->total, '0', 4) !== 0) {
            return false;
        }
        $priced = app(\App\Core\Contracts\BillPricedElsewhere::class);
        if ($priced->owner((int) $invoice->id) === null) {
            return false;
        }
        $lines = $invoice->lines()->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return $lines !== [] && array_diff($lines, $priced->paidBefore((int) $invoice->id)) === [];
    }

    /** the goods that left the shelf for a bill paid before (recipe, a package shampoo) still cost something: cost of goods only */
    private function postCostOnly(SalesInvoice $invoice): void
    {
        $cost = (string) $invoice->cost_of_goods;
        if (bccomp($cost, '0', 4) <= 0) {
            return;
        }

        $this->posting->post(
            sourceType: SalesInvoice::drillSourceType(),
            sourceId: $invoice->id,
            trxDate: $invoice->trx_date,
            lines: [
                [
                    'account_id' => $this->account(StandardChart::COST_OF_GOODS_SOLD)->id,
                    'debit' => $cost,
                    'narration' => __('sales::message.cost_of_goods', ['no' => $invoice->document_no]),
                ],
                [
                    'account_id' => $this->account(StandardChart::INVENTORY)->id,
                    'credit' => $cost,
                    'narration' => __('sales::message.stock_out', ['no' => $invoice->document_no]),
                ],
            ],
            documentNo: $invoice->document_no,
            branchId: $invoice->branch_id,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function replaceLines(SalesInvoice $invoice, array $lines): void
    {
        $invoice->lines()->delete();

        $totals = ['subtotal' => '0', 'discount' => '0', 'tax' => '0', 'total' => '0'];

        /*
         * দামের নীতিটা একবার পড়া হয়, প্রতিটা সারিতে নয়।
         *
         * সারি ধরে ধরে পড়লে পঞ্চাশ সারির বিলে পঞ্চাশটা প্রশ্ন যেত,
         * আর উত্তরটা প্রতিবার একই।
         */
        $pricing = PricingRule::current();

        /** @var list<string> $warnings */
        $warnings = [];
        $cost = '0';
        $lineNo = 0;
        $inclusiveLines = [];

        foreach ($lines as $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            $qty = $this->positive($line['qty'] ?? null, 'qty');
            $rate = $this->money($line['rate'] ?? null);

            $product = Product::query()->find($productId);

            if ($product === null) {
                throw ValidationException::withMessages(['lines' => __('sales::validation.unknown_product')]);
            }

            /*
             * "২ বাক্স @ ৮০০" — পরিমাণ আর দর দুইটাই পণ্যের এককে নামে।
             *
             * শুধু পরিমাণ নামালে বিলটা ২০০ × ৮০০ = ১,৬০,০০০ হত। নিচের
             * সবকিছু — মজুদ, স্তর, চালানের মিল — এখান থেকে পণ্যের
             * এককেই চলে, তাই কাউকে আর একক নিয়ে ভাবতে হয় না।
             */
            $pack = $this->packed($product, $qty, $line['unit_id'] ?? null, $rate, $line);
            $qty = $pack['qty'];
            $rate = $pack['rate'];

            $challanLine = $this->resolveChallanLine($invoice, $line['delivery_challan_line_id'] ?? null, $productId, $qty);

            // ⭐ চালান ছাড়া নতুন লাইনের পণ্য সক্রিয় আর এই শাখার (Inventory অডিট ম২৩); চালানের লাইন চালানেই যাচাই হয়েছে
            if ($challanLine === null) {
                app(SellableHere::class)->assert($product, $invoice->branch_id === null ? null : (int) $invoice->branch_id);
            }

            // ভ্যাট না পাঠালে পণ্যের নিজের হার থেকে গোনা — কাউন্টারের পর্দা
            // ভ্যাট দেখাত কিন্তু কখনো পাঠাত না, আর বিলে বসত শূন্য
            /*
             * ⭐ চালানের অফারের ছাড়ের ভাগ — পর্দা পাঠায় না, এখানে প্রতিবার চালান থেকে গোনা হয়
             * ([[ChallanOfferShare]], অডিট §১১, ২৯ সেপ্টেম্বর ২০২৬)।
             * ⓘ সারির `discount` = মানুষের নিজের ছাড় + এই ভাগ; ভাগটা আলাদা ঘরেও থাকে, তাই খসড়া
             * আবার সংরক্ষণে পর্দা কেবল নিজের অংশ পাঠায় আর ভাগ দুইবার যোগ হয় না।
             */
            $promotion = app(ChallanOfferShare::class)->of($challanLine, $qty, (int) $invoice->id);

            // ⭐ কাউন্টারের সারির অফার — আগে ইঞ্জিনের দাম, সারি বসার পরে ইঞ্জিনেই বসানো ([[CounterOffers]])
            $offers = app(CounterOffers::class)->quote($invoice, $product, $qty, $rate, $line, $challanLine !== null);
            $promotion = bcadd($promotion, $offers['worth'], 4);

            // ⓘ কাউন্টারের পুরো-কাগজের ভ্যাট বাছাই ([[CounterVat]]) — কেবল ভেতর থেকে আসে, ফর্মের লেখা নয়
            $standard = ($line['vat_rule'] ?? null) instanceof \App\Modules\MasterData\Models\Tax ? $line['vat_rule'] : $product->tax;
            $figures = $this->lineFigures($qty, $rate, bcadd($this->money($line['discount'] ?? '0'), $promotion, 4), $line['tax'] ?? null, $standard);

            /*
             * দরটা মান দাম থেকে কতটা সরে আছে — নীতিটা যা বলে।
             *
             * ---- কেন এখানে, ছাড়ের অনুমোদনের পাশে নয় ----
             * ছাড়ের অনুমোদন দেখে **বিলের** ছাড়ের ঘরটা। কিন্তু দর কমিয়ে
             * লেখলে ছাড়ের ঘর খালিই থাকে, আর পাহারাটা কিছুই দেখে না —
             * অথচ টাকাটা একইভাবে যায়। ওটাই আজকের ভোঁতা নিয়মের ফাঁক:
             * লোকে ছাড় না দিয়ে দর কমিয়ে লেখে, আর খাতায় ছাড়টা আর
             * দেখাই যায় না।
             *
             * তাই সরে যাওয়াটা মাপা হয় **সারির দরে**, মান দামের সাথে।
             */
            // ⭐ মান দাম = এই গ্রাহকের সেদিনের দর তালিকার দাম, নাহলে পণ্যের দাম ([[SalesPrice]], ৫ অক্টোবর ২০২৬) — পণ্যের এককে, কারণ `$rate` উপরে নেমে গেছে
            $standardPrice = app(SalesPrice::class)->for($invoice->customer, $product, $invoice->trx_date)->price;
            // ⭐ অনলাইন দোকানের অর্ডার: চালান → আদেশের সারি পর্যন্ত বাঁধা হলে মান দাম দোকানের রাখা দর; আদেশে হাতে বদলালে নয় ([[\App\Core\Contracts\OrderLinePricedElsewhere]], CO 20 Dec 2026)
            $standardPrice = ($challanLine?->sales_order_line_id !== null ? app(\App\Core\Contracts\OrderLinePricedElsewhere::class)->agreedRate((int) $challanLine->sales_order_line_id) : null) ?? $standardPrice;

            /*
             * ⭐ পাইকারি বিক্রি (মালিক, MRG ২০ ডিসেম্বর ২০২৬) — কাউন্টারে "পাইকারি বিক্রি" বাছলে মান দাম = পণ্যের পাইকারি দর।
             * ⛔ পাহারা ঢিলা নয়: একই সহনশীলতা, কেবল ভিত্তি-দর বদলায়; পাইকারি দর না থাকলে আগের মান দামই।
             * ⓘ `price_basis` কেবল কাউন্টারের নিয়ন্ত্রক বসায় ([[PosController::wholesaleLines()]]), ফর্মের সারি থেকে নয়।
             */
            if (($line['price_basis'] ?? null) === 'wholesale'
                && $product->wholesale_price !== null
                && bccomp((string) $product->wholesale_price, '0', 4) > 0) {
                $standardPrice = (string) $product->wholesale_price;
            }

            /*
             * প্রতিটা সারিতে নতুন করে শূন্য — লুপের বাইরে নয়।
             *
             * না করলে আগের সারির শতাংশটা পরের সারিতেও বসে যেত: এক
             * পণ্যে দর সরেছে, তার পরের পণ্যে সরেনি, অথচ দুইটাতেই একই
             * ব্যতিক্রম লেখা থাকত। **চোখে ধরা পড়ত না, কারণ সংখ্যাটা
             * বিশ্বাসযোগ্যই দেখাত।**
             */
            $priceVariance = null;
            $drift = $pricing->verdictOn($rate, $standardPrice);

            /*
             * ⭐ দাম অন্য মডিউলের ইঞ্জিনের — বিউটির প্যাকেজ বা সদস্যের ফ্রি সেশন (0), সদস্যের ছাড়, স্বাগত কুপন ([[\App\Core\Contracts\BillPricedElsewhere::pricedLine()]])।
             * ⓘ কেবল সেই মডিউল বিল রাখার সময় সার্ভারের ভেতর থেকে যে সারি জানিয়েছে, পণ্য আর দর হুবহু মিলিয়ে, একবার; অনুরোধের কোনো ঘর এখানে আসে না।
             *   বাকি সব সারি (হাতে বসানো দামও) আগের মতোই নিয়মে আটকায়। মাফের কারণ সারির বর্ণনায়।
             * ⛔ ডেমো, 19 Dec 2026: নিয়ম "নিচে নয়, 0%" থাকায় সেলুনের প্যাকেজ/সদস্যের প্রতিটা বিল কাউন্টারে ফেরত আসত।
             */
            if ($drift !== PricingRule::ALLOW) {
                $pricedBy = app(\App\Core\Contracts\BillPricedElsewhere::class)->pricedLine($productId, $rate);
                if ($pricedBy !== null) {
                    $drift = PricingRule::ALLOW;
                    $said = trim((string) ($line['narration'] ?? ''));
                    $line['narration'] = $said === '' ? $pricedBy : $said.' · '.$pricedBy;
                }
            }

            if ($drift === PricingRule::BLOCK) {
                throw ValidationException::withMessages([
                    'lines' => __('sales::validation.price_out_of_range', [
                        'product' => $product->name(),
                        'tolerance' => rtrim(rtrim(bcadd((string) $pricing->tolerance, '0', 4), '0'), '.'), // ⓘ আগে দশমিক বসিয়ে কাটা: "0" কাটলে কিছুই থাকত না, "%" একা থাকত (মালিকের ছবি, ৩ অক্টোবর ২০২৬); float নয়
                    ]),
                ]);
            }

            if ($drift === PricingRule::WARN) {
                /*
                 * সতর্কতা বিল আটকায় না, কিন্তু হারিয়েও যায় না।
                 *
                 * পর্দায় দেখিয়ে ফেলে দিলে কেউ পরে বলতে পারত না কোন
                 * সারিতে সতর্কতা এসেছিল। সারির বিবরণে লেখা থাকলে
                 * ছয় মাস পরেও কাগজ দেখেই বোঝা যায়।
                 */
                $warnings[] = __('sales::validation.price_out_of_range', [
                    'product' => $product->name(),
                    'tolerance' => rtrim(rtrim(bcadd((string) $pricing->tolerance, '0', 4), '0'), '.'), // ⓘ আগে দশমিক বসিয়ে কাটা: "0" কাটলে কিছুই থাকত না, "%" একা থাকত (মালিকের ছবি, ৩ অক্টোবর ২০২৬); float নয়
                ]);

                /*
                 * আর সতর্কতাটা সারিতেও বসে — এবার সত্যিই।
                 *
                 * উপরের মন্তব্যটা বছরখানেক ধরে দাবি করত "সারির বিবরণে
                 * লেখা থাকলে ছয় মাস পরেও কাগজ দেখেই বোঝা যায়", অথচ
                 * নিচের `session()->flash()` ওটাকে **পরের এক পাতা**
                 * পর্যন্ত বাঁচাত। এখন দাবিটা সত্যি।
                 *
                 * শতাংশটাই রাখা হয়, বাক্য নয় — ছয় মাস পরে পাঠক
                 * ইংরেজিতেও পড়তে পারেন, আর সংখ্যা ছাঁকাও যায়।
                 */
                $priceVariance = $pricing->driftOf($rate, $standardPrice);
            }

            /*
             * খসড়ায় দরটা শূন্য — আসলটা বসে confirm-এ, স্তর থেকে টেনে।
             *
             * ── কেন এখানে একটা আন্দাজ বসানো হয় না ───────────────────
             * আগে এখানে পণ্য-মাস্টারের ক্রয়মূল্য বসত, আর সেটাই ছিল পুরো
             * গোলমালের উৎস: মাল খতিয়ানে ঢুকত চালানের আসল দরে, বেরোত
             * মাস্টারের দরে, আর দুইটা কখনো এক হত না। ১,০০০ টাকার মালের
             * ৪০% বেচে মজুদ খাত থেকে ১৩,৬০০ বেরিয়ে গিয়েছিল।
             *
             * একটা আন্দাজ বসিয়ে রাখলে খসড়ার পর্দায় সেটা "খরচ" বলে
             * দেখা যেত, আর confirm-এর পর অন্য সংখ্যা — কেউ বিশ্বাস করত
             * না কোনটা সত্যি। শূন্য থাকা মানে "এখনো জানা যায়নি", আর
             * সেটাই সত্যি: কোন চালানের মাল যাবে তা তো মাল বেরোনোর আগে
             * জানা যায় না।
             */
            $unitCost = '0';

            $created = SalesInvoiceLine::create([
                'sales_invoice_id' => $invoice->id,
                'product_id' => $productId,
                'delivery_challan_line_id' => $challanLine?->id,
                'qty' => $qty,
                'entered_qty' => $pack['entered_qty'],
                'entered_unit_id' => $pack['entered_unit_id'],
                'rate' => $rate,
                'price_variance' => $priceVariance,
                'discount' => $figures['discount'],
                'promotion_discount' => $promotion,
                'tax' => $figures['tax'],
                'tax_variance' => $figures['tax_variance'],
                'amount' => $figures['amount'],
                'unit_cost' => $unitCost,
                'line_no' => ++$lineNo,
                'narration' => $line['narration'] ?? null,
            ]);

            app(CounterOffers::class)->seat($invoice, $created, $offers);

            $inclusiveLines[(int) $created->id] = (bool) $figures['inclusive'];
            $totals = $this->addToTotals($totals, $figures);
            $cost = bcadd($cost, bcmul($qty, $unitCost, 4), 4);
        }

        /*
         * ⭐ পয়সা মেলানোর অঙ্কটা মোটের ভিতরে — ২৩ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ মালিক: *"রাউন্ডিং শুধু পজ এ"*, তারপর *"পস-এ যোগ করো,
         * সরাসরি বিক্রয়েও থাক"*।
         *
         * ── ⚠️ কেন এখানে, কন্ট্রোলারে নয় ────────────────────────────
         * সারি বদলালেই মোট নতুন করে গোনা হয়। ⛔ রাউন্ডিংটা যদি বাইরে
         * কোথাও যোগ করা হত, তবে একটা সারি যোগ করামাত্র মোট আবার
         * রাউন্ডিং ছাড়া বসে যেত — আর ভুলটা **নীরব**: কাগজে ঘরটা
         * দেখা যেত, কেবল মোটে ধরা থাকত না।
         *
         * ⓘ `$invoice->rounding_amount` মাথার ঘর থেকেই এসেছে, কারণ
         * [[create()]] সারি বসানোর **আগে** মাথাটা লেখে।
         *
         * ⚠️ `bcadd`, যোগ চিহ্ন নয় — আর ঋণাত্মকও বৈধ: রাউন্ডিংয়ের
         * কাজই দুই দিকে মেলানো (৯৯.৬০ → ১০০, আবার ১০০.৪০ → ১০০)।
         */
        $rounding = (string) ($invoice->rounding_amount ?? '0');

        /*
         * ⭐ বিলের ছাড়ও মোটের ভিতরে — ২৭ সেপ্টেম্বর ২০২৬ (পাঁচ-মিলের পরীক্ষা)।
         *
         * ⛔ আগে কাউন্টারের "ছাড়" কেবল চালানে বসত: পর্দা নিত ১,২৪২ − ৪০ − ২ =
         * ১,২০০, অথচ বিলের মোট ১,২৪২ — ক্রেতা পর্দার অঙ্ক দিয়েও ৪২ টাকা বকেয়া।
         * ⓘ রাউন্ডিংয়ের পাশে, একই কারণে: সারি বদলালে মোট নতুন করে গোনা হয়,
         * আর বাইরে বসালে প্রথম হালনাগাদেই ছাড়টা হারাত। খাতা নিজেই মেলে —
         * বিক্রয় = মোট − ভ্যাট ([[postToLedger()]])।
         *
         * ⭐ ভ্যাট বিলের ছাড়ের পরে — মালিক, ১০ অক্টোবর ২০২৬: *"ছাড় বাদ দিয়ে যে দাম, তার উপর ভ্যাট"*
         * ([[VatIsChargedAfterTheBillDiscountTest]])। ⛔ আগে ভ্যাট ছাড়ের আগের দামে বসত, ক্রেতা যে টাকা দেননি তার উপরেও।
         * ⓘ ছাড়টা দামে খাটে, তাই সীমাও ভ্যাটের আগের দাম (+ রাউন্ডিং); ভ্যাট বন্ধ থাকলে অঙ্কটা আগের মতোই।
         */
        $billDiscount = (string) ($invoice->bill_discount ?? '0');
        $beforeVat = bcsub($totals['subtotal'], $totals['discount'], 4);

        if (bccomp($billDiscount, '0', 4) < 0
            || bccomp($billDiscount, bcadd($beforeVat, $rounding, 4), 4) > 0) {
            throw ValidationException::withMessages([
                'discount_amount' => __('sales::validation.bill_discount_over_total', [
                    'no' => $invoice->document_no,
                    'discount' => Money::format($billDiscount),
                    'total' => Money::format(bcadd($beforeVat, $rounding, 4)),
                ]),
            ]);
        }

        $totals = $this->vatAfterBillDiscount($invoice, $totals, $billDiscount, $beforeVat, $inclusiveLines);

        $totals['total'] = bcsub(bcadd($totals['total'], $rounding, 4), $billDiscount, 4);

        // ⛔ হাতের ছাড়ের সীমা — বিল লেখার মুহূর্তেই, খসড়াও বসে না ([[DiscountCap]], ৫ অক্টোবর ২০২৬)
        app(DiscountCap::class)->assertWithin($invoice);

        /*
         * ⭐ বিলে যোগ করা গাড়িভাড়া — মোটের ভিতরে, ছাড়ের পরে (মালিক, ৪ অক্টোবর ২০২৬; "Prepaid & Add")।
         * ⓘ ছাড় ভাড়ায় খাটে না — ছাড় মালের দামে। মোটে থাকায় বাকির সীমাও ভাড়াসহ মাপে, আর খাতায় আলাদা
         * আয়ের খাতে বসে ([[postToLedger()]])।
         */
        $totals['total'] = bcadd($totals['total'], $this->money((string) ($invoice->freight_charge ?? '0')), 4);

        // ⭐ কাউন্টারের বিল — রাউন্ডিং খাতার নিজের হিসাবে, সব কিছুর পরের মোটের ওপর ([[wholeTaka()]])
        if ($this->wholeTaka) {
            $before = bcsub($totals['total'], $rounding, 4);
            $totals['rounding_amount'] = self::roundingFor($before);
            $totals['total'] = bcadd($before, $totals['rounding_amount'], 4);
        }

        $invoice->update([...$totals, 'cost_of_goods' => $cost]);

        /*
         * সতর্কতাগুলো সেশনে — বিলটা বসেছে, কিন্তু কথাটা বলা দরকার।
         *
         * ব্যতিক্রম ছুঁড়লে বিলটা বসত না, আর সেটা "সতর্কতা" নয়,
         * "আটকানো" — ওটার জন্য আলাদা নীতি আছে।
         */
        if ($warnings !== []) {
            session()->flash('price_warnings', array_values(array_unique($warnings)));
        }
    }

    /**
     * ⭐ বিলের ছাড়ের ভাগে ভ্যাট নেই — প্রতিটা সারির ভ্যাট সেই অনুপাতে কমে (মালিক, ১০ অক্টোবর ২০২৬)।
     *
     * ⓘ ছাড়টা সারিগুলোর ভ্যাটের আগের দামের অনুপাতে ভাগ হয়, তাই সারির ভ্যাট × (ছাড় ÷ মোট দাম) কাটা যায় — হারের
     * ভ্যাটে এটা হুবহু "ছাড়ের পরের দামের উপর হার"। সারিতেই লেখা হয়, কারণ ফেরত আর প্রতিবেদন সারির ভ্যাট পড়ে
     * ([[SalesReturnService]], [[SalesReports]])। দামের বাইরের ভ্যাট কমলে মোটও কমে; ভেতরের ভ্যাট দামেই ছিল, মোট বদলায় না।
     *
     * @param  array{subtotal: string, discount: string, tax: string, total: string}  $totals
     * @param  array<int, bool>  $inclusiveLines  সারির id → ভ্যাট দামের ভিতরে কি না, [[lineFigures()]] যা বলেছিল
     * @return array{subtotal: string, discount: string, tax: string, total: string}
     */
    private function vatAfterBillDiscount(SalesInvoice $invoice, array $totals, string $billDiscount, string $beforeVat, array $inclusiveLines): array
    {
        if (bccomp($billDiscount, '0', 4) <= 0 || bccomp($totals['tax'], '0', 4) <= 0 || bccomp($beforeVat, '0', 4) <= 0) {
            return $totals;
        }

        foreach ($invoice->lines()->get() as $line) {
            $tax = (string) $line->tax;

            if (bccomp($tax, '0', 4) <= 0) {
                continue;
            }

            $cut = Money::round(bcdiv(bcmul($tax, $billDiscount, 8), $beforeVat, 8), 4);
            /*
             * ⛔ ভিতরে না বাইরে — সারি গোনার মুহূর্তের কথা, সংরক্ষিত দর থেকে আবার গুনে নয় (১১ অক্টোবর ২০২৬, PR #17 রিভিউ ⛔৪)।
             * ⓘ প্যাকের দর ৬ দশমিকে হয় ([[PackConversion::toStockRate()]]) আর ঘরে বসে ৪-এ: ১ বক্স ১০০০ টাকা = ১২ × ৮৩.৩৩৩৩,
             * তখন amount (৯৯৯.৯৯৯৯) > qty × rate (৯৯৯.৯৯৯৬), আর ভিতরের ভ্যাট "বাইরে" ধরা পড়ে মোট থেকে আরও ~১৩ টাকা কাটত —
             * ক্রেতা কম বিল পেতেন, খাতা তবু মিলত, কেউ টের পেত না।
             */
            $outside = ! ($inclusiveLines[(int) $line->id] ?? false);

            $line->update([
                'tax' => bcsub($tax, $cut, 4),
                'amount' => $outside ? bcsub((string) $line->amount, $cut, 4) : (string) $line->amount,
            ]);

            $totals['tax'] = bcsub($totals['tax'], $cut, 4);
            $totals['total'] = $outside ? bcsub($totals['total'], $cut, 4) : $totals['total'];
        }

        return $totals;
    }

    /**
     * খরচের দর — যে চালানে মালটা ঢুকেছিল সেটার দর, স্তর থেকে টেনে।
     *
     * ── কেন এটা confirm-এ, লাইন তৈরির সময়ে নয় ───────────────────────
     * খসড়া বিল দিনের পর দিন পড়ে থাকতে পারে, আর ততক্ষণে ওই মাল অন্য
     * বিলে বেরিয়ে যেতে পারে। খসড়ার সময় স্তর টানলে মালটা আটকে থাকত
     * অথচ কেউ সেটা বিক্রিই করেনি। স্টক যে মুহূর্তে নামে, দামও ঠিক সেই
     * মুহূর্তেই টানা হয় — দুইটা একই লেনদেনে, তাই কখনো আলাদা হয় না।
     *
     * ── আগে যা ছিল, আর কেন সেটা ভুল ─────────────────────────────────
     * দর আসত পণ্য-মাস্টারে লেখা ক্রয়মূল্য থেকে, আর মাল খতিয়ানে ঢুকত
     * চালানের আসল দরে। জীবন্ত পর্দায় চালিয়ে ধরা পড়েছে: ১,০০০ টাকার ১০
     * বস্তার ৪টা বেচে মজুদ খাত থেকে ১৩,৬০০ বেরিয়ে গিয়েছিল, আর খাতটা
     * ঋণাত্মক হয়ে বসেছিল। বিস্তারিত:
     * docs/Finding — Inventory is valued two different ways.md
     *
     * চালানে-বাঁধা লাইনও এখানে আসে: মালটা চালানের দিন গুদাম থেকে
     * নেমেছে বটে, কিন্তু বিক্রয় হিসেবে খরচ বসে বিলের দিনেই।
     */
    private function takeCostFromLayers(SalesInvoice $invoice): void
    {
        $cost = '0';

        // ⭐ তাক থেকে কোন লট কতটা বেরিয়েছে — খরচও সেই লটের স্তর থেকে ([[lotsThatLeft()]])
        $lots = $this->lotsThatLeft($invoice);

        foreach ($invoice->lines as $line) {
            /*
             * রান্না করা খাবারের খরচ তার **উপকরণের** স্তর থেকে।
             *
             * ── কেন খাবারটার নিজের স্তর নেই ─────────────────────────
             * FIFO স্তর জন্মায় মাল কেনার সময়। "চিকেন বিরিয়ানি" কোনোদিন
             * কেনা হয়নি, তাই তার কোনো স্তরও নেই — আর না থাকাটাই ঠিক।
             *
             * এই যাচাইটা না বসিয়ে প্রথমবার চালাতে গিয়ে বিলটাই আটকে
             * গিয়েছিল: "ক্রয়মূল্যের হিসাব নেই"। পাহারাটা ঠিকই বলেছিল —
             * শুধু প্রশ্নটা ভুল পণ্যকে করা হচ্ছিল।
             *
             * ── কেন নতুন কোনো দর হিসাব করা হয়নি ─────────────────────
             * উপকরণগুলো একটু আগেই `RecipeService` দিয়ে বেরিয়েছে, আর
             * ওদের স্তর টানলে দর ওখান থেকেই আসে। রেসিপিতে আলাদা দর
             * রাখলে ৭ আগস্টের সেই ভুলটাই ফিরত — মাল ঢুকত এক দামে,
             * বেরোত আরেক দামে।
             */
            // ⭐ সেবা লাইনের খরচের স্তর নেই — মাল কেনাই হয়নি; বিক্রিত মালের খরচে শূন্য (CO সিদ্ধান্ত ক, ১৬ ডিসেম্বর ২০২৬)
            if ($line->product?->isService()) {
                $line->update(['unit_cost' => '0']);

                continue;
            }

            if ($this->recipes->consumesOnSale((int) $line->product->id)) {
                $cost = bcadd($cost, $this->cookedCost($invoice, $line), 4);

                continue;
            }

            $taken = $this->costByLot($invoice, $line, $lots);

            /*
             * লাইনের দরটা গড়, কারণ একটা লাইন একাধিক চালান থেকে আসতে
             * পারে — ১৫ বস্তার ১০টা পুরনো দরে, ৫টা নতুন দরে। সারিতে
             * একটাই সংখ্যা দেখানো যায়, তাই গড়ই দেখানো হয়। ভাঙা
             * হিসাবটা হারায় না: প্রতিটা টান আলাদা সারিতে লেখা থাকে,
             * আর ওখান থেকেই চালানে পৌঁছানো যায়।
             */
            $line->update([
                'unit_cost' => bccomp((string) $line->qty, '0', 4) > 0
                    ? bcdiv($taken['cost'], (string) $line->qty, 4)
                    : '0',
            ]);

            $cost = bcadd($cost, $taken['cost'], 4);
        }

        $invoice->update(['cost_of_goods' => $cost]);
        $invoice->refresh();
    }

    /**
     * রান্না করা খাবারের এক সারির খরচ — উপকরণের FIFO স্তর টেনে।
     *
     * ── কেন প্রতিটা উপকরণে আলাদা করে ডাকা হয় ────────────────────────
     * FIFO মানে "যেটা আগে ঢুকেছে সেটা আগে বেরোয়", আর প্রতিটা উপকরণের
     * নিজের ঢোকার ইতিহাস আলাদা। চাল তিন দামে তিনবার কেনা হতে পারে,
     * মাংস একবার। একটা গড় দর বসালে ওই ইতিহাসটাই হারাত।
     *
     * ── সারির `unit_cost` কেন প্লেট ধরে ─────────────────────────────
     * উপকরণগুলোর খরচ যোগ হয়ে দাঁড়ায় গোটা সারির খরচ; তাকে প্লেটের
     * সংখ্যা দিয়ে ভাগ করলে পাওয়া যায় **এক প্লেটে কত টাকার মাল গেল**।
     * ওটাই খাদ্য-খরচের রিপোর্টের মূল সংখ্যা, আর ওটা সারিতেই লেখা
     * থাকলে রিপোর্টকে আর হিসাব কষতে হয় না।
     */
    /**
     * একটা লাইনের খরচ, লট ধরে — চূড়ান্ত অডিট, ৩০ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ যে লট তাক থেকে বেরিয়েছে তার যতটা এই লাইনে পড়ে, ততটা সেই লটের স্তর থেকে; বাকিটা (লটহীন মাল) আগের মতো
     * FIFO-তে। ⛔ লটের স্তরে না কুলালে [[CostLayerService::issue()]] নিজেই FIFO-তে পড়ে আর চিহ্ন রাখে — নীরবে নয়।
     *
     * @param  array<int, array<int, string>>  $lots  পণ্য → [লট → এখনো ভাগ না হওয়া পরিমাণ]; ভাগ হলে কমে
     * @return array{cost: string, uses: list<CostLayerUse>}
     */
    private function costByLot(SalesInvoice $invoice, SalesInvoiceLine $line, array &$lots): array
    {
        $productId = (int) $line->product->id;
        $left = (string) $line->qty;
        $taken = ['cost' => '0', 'uses' => []];

        foreach ($lots[$productId] ?? [] as $batchId => $available) {
            if (bccomp($left, '0', 4) <= 0) {
                break;
            }

            $piece = bccomp($available, $left, 4) >= 0 ? $left : $available;

            if (bccomp($piece, '0', 4) <= 0) {
                continue;
            }

            $taken = $this->addCost($taken, $this->costs->issue(
                product: $line->product,
                qty: $piece,
                sourceType: SalesInvoice::STOCK_SOURCE,
                sourceId: $invoice->id,
                documentNo: $invoice->document_no,
                date: $invoice->trx_date,
                batch: Batch::query()->findOrFail($batchId),
            ));

            $lots[$productId][$batchId] = bcsub($available, $piece, 4);
            $left = bcsub($left, $piece, 4);
        }

        if (bccomp($left, '0', 4) > 0) {
            $taken = $this->addCost($taken, $this->costs->issue(
                product: $line->product,
                qty: $left,
                sourceType: SalesInvoice::STOCK_SOURCE,
                sourceId: $invoice->id,
                documentNo: $invoice->document_no,
                date: $invoice->trx_date,
            ));
        }

        return $taken;
    }

    /**
     * @param  array{cost: string, uses: list<mixed>}  $sum
     * @param  array{cost: string, uses: list<mixed>}  $piece
     * @return array{cost: string, uses: list<mixed>}
     */
    private function addCost(array $sum, array $piece): array
    {
        return ['cost' => bcadd($sum['cost'], $piece['cost'], 4), 'uses' => [...$sum['uses'], ...$piece['uses']]];
    }

    /**
     * এই বিলের মাল তাক থেকে কোন লটে বেরিয়েছে — পণ্য → [লট → পরিমাণ]।
     *
     * ⓘ মাল বেরোয় চালানে (বা চালান-ছাড়া বিলে বিলের নিজের নামে), তাই দুই উৎসই দেখা হয়। একই চালানের অংশ আগে অন্য
     * বিলে গিয়ে থাকলে সেই বিল যে লট থেকে খরচ টেনেছে তা বাদ — নাহলে একই লট দুই বিলে গোনা হত।
     * ⚠️ জানা সীমা: অন্য বিলের টান লটের স্তরে না কুলিয়ে লটহীন স্তরে পড়ে থাকলে সেই অংশ বাদ যায় না — তখন এই বিলটাও
     * লট চায়, না কুলালে FIFO-তে পড়ে, আর চিহ্ন রাখে।
     *
     * @return array<int, array<int, string>>
     */
    private function lotsThatLeft(SalesInvoice $invoice): array
    {
        $challanIds = $invoice->lines
            ->map(fn (SalesInvoiceLine $l) => $l->challanLine?->delivery_challan_id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        /*
         * ⛔ ফেরানো সারিও গোনায় — নিশ্চিত বিক্রি সম্পাদনা, ৩ অক্টোবর ২০২৬ ([[SaleEditor]])।
         * ⓘ সম্পাদনায় মাল ফেরে (`…:cancel`) আর আবার বেরোয় একই নথির নামে; কেবল বেরোনো সারি গুনলে আগের আর নতুন
         * দুই টানই গোনা হত, আর খরচ স্তর থেকে দ্বিগুণ টানত। ⭐ এখন জাল বেরোনো = বেরোনো − ফেরা।
         */
        $sources = fn (string $type) => [$type, $type.':cancel'];

        $out = StockMovement::query()
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->whereIn('source_type', $sources(SalesInvoice::STOCK_SOURCE))->where('source_id', $invoice->id))
                ->when($challanIds !== [], fn ($q) => $q->orWhere(fn ($w) => $w
                    ->whereIn('source_type', $sources(DeliveryChallan::STOCK_SOURCE))->whereIn('source_id', $challanIds))))
            ->whereNotNull('batch_id')
            ->groupBy('product_id', 'batch_id')
            ->havingRaw('SUM(floor_change) < 0')
            ->orderBy('batch_id')
            ->selectRaw('product_id, batch_id, -SUM(floor_change) as qty')
            ->get();

        $lots = [];

        foreach ($out as $row) {
            $lots[(int) $row->product_id][(int) $row->batch_id] = bcadd((string) $row->qty, '0', 4);
        }

        if ($lots === [] || $challanIds === []) {
            return $lots;
        }

        // ⓘ একই চালানের অন্য (বাতিল নয়) বিল যে লট থেকে খরচ টেনেছে
        $others = SalesInvoiceLine::query()
            ->whereHas('challanLine', fn ($q) => $q->whereIn('delivery_challan_id', $challanIds))
            ->where('sales_invoice_id', '<>', $invoice->id)
            ->whereHas('invoice', fn ($q) => $q->where('status', '<>', DocumentStatus::CANCELLED))
            ->distinct()
            ->pluck('sales_invoice_id')
            ->all();

        if ($others === []) {
            return $lots;
        }

        $drawn = DB::table('inv_cost_layer_uses as u')
            ->join('inv_cost_layers as l', 'l.id', '=', 'u.cost_layer_id')
            // ⓘ বিলগুলো কোম্পানি-স্কোপে বাছা, তবু কাঁচা কোয়েরি নিজে বলে কার (কাঁচা-কোয়েরির পাহারা, ৫ অক্টোবর ২০২৬)
            ->where('u.company_id', CompanyContext::id())
            ->where('u.source_type', SalesInvoice::STOCK_SOURCE)
            ->whereIn('u.source_id', $others)
            ->where('u.fallback', false)
            ->whereNotNull('l.batch_id')
            ->groupBy('u.product_id', 'l.batch_id')
            ->selectRaw('u.product_id, l.batch_id, SUM(u.qty) as qty')
            ->get();

        foreach ($drawn as $row) {
            $p = (int) $row->product_id;
            $b = (int) $row->batch_id;

            if (isset($lots[$p][$b])) {
                $rest = bcsub($lots[$p][$b], bcadd((string) $row->qty, '0', 4), 4);
                $lots[$p][$b] = bccomp($rest, '0', 4) > 0 ? $rest : '0.0000';
            }
        }

        return $lots;
    }

    private function cookedCost(SalesInvoice $invoice, SalesInvoiceLine $line): string
    {
        $needs = $this->recipes->needsFor((int) $line->product->id, (string) $line->qty);

        if ($needs === []) {
            return '0';
        }

        $ingredients = $this->ingredientsOf($needs);
        $cost = '0';

        foreach ($needs as $need) {
            $ingredient = $ingredients[$need['product_id']] ?? null;

            /*
             * ⚠️ এখানে ছোঁড়া হয় না, এড়ানো হয় — আর পার্থক্যটা ইচ্ছাকৃত।
             *
             * ⓘ এই পদ্ধতিটা চলে **উপকরণ কেটে নেওয়ার পরে**, কেবল দর
             * গোনার জন্য। এতদূর আসার আগেই [[assertRecipeCanBeCooked()]]
             * প্রতিটা উপকরণ আছে কি না দেখে থেমে গেছে। ⛔ এখানে ছুঁড়লে
             * মাল বেরিয়ে যাওয়ার পর লেনদেনটা ভাঙত।
             */
            if ($ingredient === null) {
                continue;
            }

            $taken = $this->costs->issue(
                product: $ingredient,
                qty: $need['qty'],
                sourceType: SalesInvoice::STOCK_SOURCE,
                sourceId: $invoice->id,
                documentNo: $invoice->document_no,
                date: $invoice->trx_date,
            );

            $cost = bcadd($cost, $taken['cost'], 4);
        }

        $line->update([
            'unit_cost' => bccomp((string) $line->qty, '0', 4) > 0
                ? bcdiv($cost, (string) $line->qty, 4)
                : '0',
        ]);

        return $cost;
    }

    /**
     * উপকরণের আইডিগুলো থেকে পণ্যগুলো — একটাই কোয়েরিতে, আইডি ধরে সাজানো।
     *
     * ── ⭐ কেন এই সেতুটা লাগল, ১৫ সেপ্টেম্বর ২০২৬ ────────────────────
     * [[App\Core\Contracts\RecipeBook]] কেবল আইডি ও অঙ্ক ফেরত দেয়,
     * কোনো মডেল নয় — কারণ চুক্তিটা `app/Core`-এ, আর সেখানে কোনো
     * মডিউলের নাম লেখা যায় না ([[BoundariesTest]])।
     *
     * ⓘ তাই মডেলে ফেরার কাজটা বিক্রয়ের, আর সেটা এখানে এক জায়গায় —
     * দুইটা ডাকার জায়গায় দুইবার লিখলে একদিন একটায় `whereIn` বসত আর
     * অন্যটায় লুপে `find()`।
     *
     * @param  list<array{product_id: int, qty: string}>  $needs
     * @return array<int, Product>
     */
    private function ingredientsOf(array $needs): array
    {
        $ids = array_values(array_unique(array_column($needs, 'product_id')));

        if ($ids === []) {
            return [];
        }

        /** @var array<int, Product> */
        return Product::query()->whereKey($ids)->get()->keyBy('id')->all();
    }

    private function resolveChallanLine(
        SalesInvoice $invoice,
        mixed $challanLineId,
        int $productId,
        string $qty,
    ): ?DeliveryChallanLine {
        if (blank($challanLineId)) {
            if ($this->settings->get('sales.invoice_needs_challan', false)) {
                throw ValidationException::withMessages([
                    'lines' => __('sales::validation.challan_required'),
                ]);
            }

            return null;
        }

        // ⓘ তালা — একই সারিতে একসাথে দুই বিল হলে দ্বিতীয়টা প্রথমটার পরে গোনে, আগে নয়
        $challanLine = DeliveryChallanLine::query()
            ->with('challan')
            ->whereKey((int) $challanLineId)
            ->lockForUpdate()
            ->first();

        if ($challanLine === null || $challanLine->challan === null) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.unknown_challan_line')]);
        }

        // সন্তান-টেবিলে গ্লোবাল স্কোপ নেই, বাবার উপর আছে — তাই এখানে হাতে
        if ((int) $challanLine->challan->company_id !== (int) CompanyContext::id()) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.unknown_challan_line')]);
        }

        /*
         * তুলনাটা int-এ, স্ট্রিক্ট !== দিয়ে নয়।
         *
         * ফর্ম থেকে আসা id একটা স্ট্রিং ("2"), আর ডাটাবেজ থেকে আসাটা int।
         * স্ট্রিক্ট তুলনায় দুইটা কখনো সমান হত না, তাই বৈধ চালানও "অন্য
         * গ্রাহকের" বলে ফেরত যেত — অথচ টেস্টে ধরা পড়ত না, কারণ টেস্ট
         * সরাসরি int পাঠায়। এটা ধরা পড়েছে ব্রাউজারে ফর্মটা ভরে।
         */
        if ((int) $challanLine->challan->customer_id !== (int) $invoice->customer_id) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.challan_other_customer')]);
        }

        // ⓘ ছাড় কেবল কাউন্টারে আটকে রাখা ঐ এক খসড়া চালানে — [[createForHeldCounterSale()]]
        $heldHere = $this->heldChallanId !== null
            && (int) $challanLine->challan->id === $this->heldChallanId
            && $challanLine->challan->status === DocumentStatus::DRAFT;

        if ($challanLine->challan->status !== DocumentStatus::CONFIRMED && ! $heldHere) {
            throw ValidationException::withMessages([
                'lines' => __('sales::validation.challan_not_confirmed', [
                    'no' => $challanLine->challan->document_no,
                ]),
            ]);
        }

        if ((int) $challanLine->product_id !== $productId) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.line_product_mismatch')]);
        }

        // একই চালানের লাইন দুইবার বিল করলে গ্রাহককে একই মালের দাম দুইবার
        // ধরানো হত
        $alreadyInvoiced = $challanLine->invoiceLines()
            ->where('sales_invoice_id', '<>', $invoice->id)
            ->whereHas('invoice', fn ($q) => $q->where('status', '<>', DocumentStatus::CANCELLED))
            ->sharedLock()
            ->sum('qty');

        $wouldBe = bcadd((string) ($alreadyInvoiced ?: '0'), $qty, 4);

        if (bccomp($wouldBe, (string) $challanLine->delivered_qty, 4) > 0) {
            throw ValidationException::withMessages([
                'lines' => __('sales::validation.over_invoiced', [
                    'no' => $challanLine->challan->document_no,
                    'delivered' => rtrim(rtrim((string) $challanLine->delivered_qty, '0'), '.'),
                ]),
            ]);
        }

        return $challanLine;
    }

    /**
     * আদায় হয়ে যাওয়া বিল বাতিল করা যায় না।
     *
     * করলে গ্রাহকের নামে এমন একটা জমা পড়ে থাকত যার কোনো বিল নেই, আর
     * প্রাপ্য ঋণাত্মক হয়ে যেত। আগে আদায়টা বাতিল করতে হবে।
     */
    private function assertNotCollected(SalesInvoice $invoice): void
    {
        if (bccomp($invoice->collectedAmount(), '0', 4) > 0) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.invoice_already_collected', ['no' => $invoice->document_no]),
            ]);
        }
    }

    /**
     * ⭐ নিশ্চিত ফেরত আছে এমন বিল বাতিল হয় না — ২৭ সেপ্টেম্বর ২০২৬।
     *
     * ⛔ বাতিল গোটা বিলটা উল্টায় — ফেরত আসা অংশসহ। অথচ ঐ অংশ ফেরতে একবার
     * উল্টানো হয়ে গেছে: পাওনা, বিক্রয়, খরচ আর স্তর দুইবার ফিরত (হাতে গোনা:
     * ১০ × ১০০ বাকিতে, ৪ ফেরত, বিল বাতিল → গ্রাহক −৪০০, যিনি কিছুই পাবেন না)।
     * ⓘ আগে ফেরতটা বাতিল, তারপর বিল — দুইটাই নিজের নিজের দাখিলা উল্টায়।
     */
    private function assertNoLiveReturn(SalesInvoice $invoice): void
    {
        $return = SalesReturn::query()
            ->where('sales_invoice_id', $invoice->id)
            ->posted()
            ->orderBy('id')
            ->first();

        if ($return !== null) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.invoice_has_live_return', [
                    'no' => $invoice->document_no,
                    'return' => $return->document_no,
                ]),
            ]);
        }
    }

    /**
     * ⭐ চালান-ছাড়া সারির ছাপা দামের সীমা — যে লটগুলো থেকে মাল বেরোল তাদের প্রতিটার (অডিট গ১০, ৪ অক্টোবর ২০২৬)।
     *
     * ⓘ ক্রেতা প্রতি এককে যা দেন, সারির ছাড়ের পরে — চালানের [[DeliveryChallanService::assertWithinPrintedPrice()]]-এর একই মাপ;
     * ⚠️ ছাড় না বাদ দিলে ঋণাত্মক ছাড় বসিয়ে সীমা পেরোনো যেত।
     *
     * @param  iterable<StockMovement>  $movements
     */
    private function assertWithinPrintedPrice(SalesInvoiceLine $line, iterable $movements): void
    {
        $qty = (string) $line->qty;
        $net = bccomp($qty, '0', 4) > 0
            ? bcsub((string) $line->rate, bcdiv((string) ($line->discount ?? '0'), $qty, 6), 6)
            : (string) $line->rate;

        foreach ($movements as $movement) {
            if ($movement->batch !== null) {
                app(PrintedPriceCeiling::class)->assertWithin($movement->batch, $net);
            }
        }
    }

    /**
     * বিক্রয়যোগ্য মালের বেশি বেচা যায় না — কাউন্টারেও নয়।
     *
     * এখানে দেখা হয় Available, শুধু Floor নয়। Floor দেখলে অর্ডারে ধরা বা
     * আটকানো মালও বেচা যেত: কেউ ১০ বস্তা অর্ডার দিয়ে রেখেছেন, আর কাউন্টার
     * সেগুলোই বেচে দিল। তখন ধরে রাখার প্রতিশ্রুতিটার আর কোনো মানে থাকত না,
     * আর ভুলটা ধরা পড়ত মাল দিতে গিয়ে — অর্ডার দেওয়া গ্রাহকের সামনে।
     *
     * StockService নিজে Floor পাহারা দেয়, কিন্তু ওটা ভিন্ন প্রশ্নের উত্তর:
     * "তাকে আছে কি না"। "বেচা যাবে কি না" প্রশ্নটা বিক্রয়ের, তাই উত্তরটাও
     * এখানে।
     */
    private function assertEnoughToSell(Product $product, ?Warehouse $warehouse, string $qty): void
    {
        if ($warehouse === null || $this->settings->get('sales.allow_negative_stock', false)) {
            return;
        }

        $available = $this->stock->availableQty($product, $warehouse);

        if (bccomp($available, $qty, 4) < 0) {
            throw ValidationException::withMessages([
                'lines' => __('sales::validation.not_enough_available', [
                    'product' => $product->name(),
                    'available' => rtrim(rtrim($available, '0'), '.'),
                ]),
            ]);
        }
    }

    /**
     * রেসিপিটা সত্যিই রান্না করা যায় কি না — বিক্রির আগেই।
     *
     * ── কেন নীরবে বিক্রি হতে দেওয়া যায় না ────────────────────────────
     * পরিকল্পনায় এটাই ধাপ ১-এর প্রথম শর্ত: "অসম্পূর্ণ রেসিপির খাবার
     * বিক্রি হলে বলতে হবে"।
     *
     * উপকরণ ছাড়া রেসিপি মানে বিক্রিতে **কিছুই কমে না**। বিল ছাপে, টাকা
     * আসে, পর্দায় কোনো ভুল দেখায় না — আর গুদামের হিসাব নীরবে ভুল হতে
     * থাকে। ধরা পড়ে মাসের শেষে, যখন আর বলা যায় না কোন দিনের কোন
     * বিক্রিতে গোলমাল হয়েছিল।
     *
     * ── কেন উপকরণের স্টকও এখানেই দেখা হয় ────────────────────────────
     * `RecipeService::consume()` ডাকলে `StockService` প্রতিটা উপকরণে
     * আলাদা করে বাধা দিত, আর বার্তাটা হত "চাল কম" — অথচ কাউন্টারে
     * বসা মানুষ চাল বেচছেন না, বিরিয়ানি বেচছেন।
     *
     * এখানে দেখায় বার্তাটা হয় "বিরিয়ানি বানানোর মতো চাল নেই", আর
     * সেটাই তাঁর কাজের ভাষা।
     */
    private function assertRecipeCanBeCooked(
        Product $dish,
        ?Warehouse $warehouse,
        string $servings,
    ): void {
        $needs = $this->recipes->needsFor((int) $dish->id, $servings);

        /*
         * ⚠️ খালি তালিকা এখানে **অসম্পূর্ণ রেসিপি**, "রেসিপি নেই" নয়।
         *
         * ⓘ এই পদ্ধতিটা ডাকাই হয় কেবল `consumesOnSale()` সত্যি হলে —
         * অর্থাৎ রেসিপি আছে, মেড-টু-অর্ডার, তবু কোনো উপকরণ বেরোয়নি।
         * [[App\Core\Contracts\RecipeBook::needsFor()]]-এর ডকে এই
         * পার্থক্যটা লেখা আছে।
         */
        if ($needs === []) {
            throw ValidationException::withMessages([
                'lines' => __('sales::validation.recipe_incomplete', [
                    'product' => $dish->name(),
                ]),
            ]);
        }

        if ($warehouse === null) {
            return;
        }

        /*
         * ⓘ উপকরণগুলো একবারেই আনা — চুক্তিটা কেবল আইডি দেয়, আর প্রতিটা
         * উপকরণের জন্য আলাদা `find()` করলে একটা রেসিপিতে দশটা কোয়েরি হত।
         */
        $ingredients = $this->ingredientsOf($needs);

        foreach ($needs as $need) {
            $ingredient = $ingredients[$need['product_id']] ?? null;

            /*
             * ⛔ উপকরণটা নেই — নীরবে এড়ানো যায় না।
             *
             * ⚠️ রেসিপিতে এমন পণ্যের আইডি থাকতে পারে যা পরে মুছে গেছে।
             * এড়িয়ে গেলে বিলটা পাস করত আর ঐ উপকরণ কোনোদিন কাটা হত না —
             * গুদামে মাল থেকে যেত কাগজে, বাস্তবে নয়।
             */
            if ($ingredient === null) {
                throw ValidationException::withMessages([
                    'lines' => __('sales::validation.recipe_incomplete', [
                        'product' => $dish->name(),
                    ]),
                ]);
            }

            $available = $this->stock->availableQty($ingredient, $warehouse);

            if (bccomp($available, $need['qty'], 4) < 0) {
                throw ValidationException::withMessages([
                    'lines' => __('sales::validation.not_enough_to_cook', [
                        'product' => $dish->name(),
                        'ingredient' => $ingredient->name(),
                        'available' => rtrim(rtrim($available, '0'), '.'),
                    ]),
                ]);
            }
        }
    }

    private function defaultWarehouse(): ?Warehouse
    {
        return Warehouse::query()->where('is_default', true)->active()->first();
    }

    private function assertEditable(SalesInvoice $invoice): void
    {
        // ⛔ কাউন্টারে আটকে থাকা বিক্রয় বদলানো যায় না — বিল আর চালান মিলত না
        if ($invoice->isHeldAtCounter()) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.held_no_edit', ['no' => $invoice->document_no]),
            ]);
        }

        if ($invoice->status !== DocumentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'status' => __('sales::validation.only_draft_edits', ['no' => $invoice->document_no]),
            ]);
        }
    }

    // ⛔ খাত কোড ধরে, মানে ধরেই — না পেলে থামা, ভুল খাতে বা অর্ধেক জাবেদায় নয় ([[StandardChart::accountFor()]])
    private function account(string $code): Account
    {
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
                'trx_date' => __('sales::validation.no_financial_year', ['date' => $date->toDateString()]),
            ]);
        }

        return $year;
    }

    /**
     * সিরিজের পরের **খালি** নম্বর।
     *
     * ── কেন "খালি" শব্দটা লাগল (মাপা, ৩ সেপ্টেম্বর ২০২৬) ────────────
     * ⚠️ সিরিজ আর বাস্তব বিলের মাঝে ফারাক তৈরি হতে পারে — পুরনো ডেটা
     * আমদানি, হাতে বসানো নম্বর, বা এই রিপোতেই যে বাগটা ছিল (পর্দার ভরে
     * রাখা নম্বরে সিরিজ এগোত না)। ফারাক হলে `next()` এমন একটা নম্বর
     * ফিরিয়ে দিত যেটা **আগেই বসে আছে**, আর তখন ডাটাবেসের ইউনিক ইনডেক্স
     * **৫০০ পাতা** দেখাত — কাউন্টারে দাঁড়ানো লোকের সামনে।
     *
     * ⭐ তাই সিরিজ নিজে থেকে সামনে হাঁটে যতক্ষণ না খালি নম্বর পায়।
     * নম্বর অনন্য ও ক্রমবর্ধমান থাকে, আর যেখানে ফাঁক পড়ে সেখানে নম্বরটা
     * সত্যিই ব্যবহৃত ছিল।
     *
     * ⓘ সীমা ৫০ — অসীম লুপ নয়। এতেও না মিললে সমস্যাটা সিরিজের নয়,
     * আর তখন চুপ করে থাকার চেয়ে থেমে যাওয়াই ভালো: ডাটাবেসের পাহারা
     * শেষ কথা বলবে।
     *
     * ⚠️ হাতে লেখা নম্বরে এই হাঁটা **হয় না** — ওখানে ব্যবহারকারীকে
     * পড়ার মতো বার্তা দেওয়া হয় (উপরে), কারণ তিনি একটা নির্দিষ্ট নম্বর
     * চেয়েছেন; নীরবে অন্য একটা বসিয়ে দিলে সেটা তাঁর কাগজের সাথে মিলত না।
     */
    /**
     * খসড়া বিলের আসল নম্বর — নিশ্চিতের লেনদেনের ভিতরে (মালিক, ২ অক্টোবর ২০২৬)।
     *
     * ⓘ চালান থেকে বিল হলে চালানের বিক্রির নম্বর (চালান আগে নিশ্চিত হয় — কাউন্টারেও), নাহলে নতুন বিক্রি।
     */
    private function giveTheSaleItsNumber(SalesInvoice $invoice): void
    {
        if ($invoice->sale_no !== null) {
            return;
        }

        $lines = $invoice->lines()->get(['delivery_challan_line_id'])
            ->map(fn ($l) => ['delivery_challan_line_id' => $l->delivery_challan_line_id])->all();

        $numbers = app(SaleNumber::class);
        // ⛔ বিলের নিজের শাখার সিরিজ — উপরের শাখা নয় (RCV-0143, ec, ১৯ অক্টোবর ২০২৬)
        $saleNo = $this->saleNumberOfLines($lines)
            ?? $numbers->begin(SalesInvoice::class, '', $invoice->branch_id === null ? null : (int) $invoice->branch_id);
        $documentNo = $numbers->forPaper(SalesInvoice::class, $saleNo);

        $invoice->update(['sale_no' => $saleNo, 'document_no' => $documentNo]);

        IssuedNumber::query()
            ->whereIn('document_no', [$saleNo, $documentNo])
            ->whereNull('source_id')
            ->update(['source_type' => SalesInvoice::drillSourceType(), 'source_id' => $invoice->id]);
    }

    /**
     * বিলের কোনো সারি চালান থেকে কি — তাহলে নম্বর চালানেরই, নিজে নতুন বিক্রি নয়।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    /**
     * ⭐ বিক্রয় আদেশের ডেলিভারি চার্জ — ডিজিটাল কমার্স D4 (20 Dec 2026), [[SalesOrderFreight]]।
     *
     * ⓘ বিলের সারির চালান একটাই বিক্রয় আদেশের হলে, আর সেই আদেশের আগের কোনো বাতিল-নয় বিলে ভাড়া না বসে থাকলে — চার্জটা।
     *    কয়েক বিলে ভাগ হলে প্রথম বিলেই; বাতিল হলে পরের বিলে আবার। অন্য সব ক্ষেত্রে "0", বিল আগের মতোই।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function orderFreight(array $lines): string
    {
        $challanLineIds = array_values(array_filter(array_map(fn (array $l) => (int) ($l['delivery_challan_line_id'] ?? 0), $lines)));

        if ($challanLineIds === []) {
            return '0';
        }

        $orders = DB::table('sal_challan_lines as cl')
            ->join('sal_challans as c', 'c.id', '=', 'cl.delivery_challan_id')
            ->where('c.company_id', CompanyContext::id())
            ->whereIn('cl.id', $challanLineIds)
            ->whereNotNull('c.sales_order_id')
            ->distinct()->pluck('c.sales_order_id')->all();

        if (count($orders) !== 1) {
            return '0';
        }

        $orderId = (int) $orders[0];
        $charge = app(SalesOrderFreight::class)->chargeFor($orderId);

        if (bccomp($charge, '0', 4) <= 0) {
            return '0';
        }

        $billedBefore = DB::table('sal_invoices as i')
            ->join('sal_invoice_lines as il', 'il.sales_invoice_id', '=', 'i.id')
            ->join('sal_challan_lines as cl', 'cl.id', '=', 'il.delivery_challan_line_id')
            ->join('sal_challans as c', 'c.id', '=', 'cl.delivery_challan_id')
            ->where('i.company_id', CompanyContext::id())
            ->where('c.sales_order_id', $orderId)
            ->where('i.status', '!=', DocumentStatus::CANCELLED)
            ->where('i.freight_charge', '>', 0)
            ->exists();

        return $billedBefore ? '0' : $charge;
    }

    private function hasChallanLines(array $lines): bool
    {
        foreach ($lines as $line) {
            if ((int) ($line['delivery_challan_line_id'] ?? 0) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * বিলের সারির চালান যে বিক্রির — তার নম্বর; চালান ছাড়া হলে null।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function saleNumberOfLines(array $lines): ?string
    {
        foreach ($lines as $line) {
            $challanLineId = (int) ($line['delivery_challan_line_id'] ?? 0);

            if ($challanLineId > 0) {
                $saleNo = DB::table('sal_challan_lines as cl')
                    ->join('sal_challans as c', 'c.id', '=', 'cl.delivery_challan_id')
                    ->where('c.company_id', CompanyContext::id())
                    ->where('cl.id', $challanLineId)
                    ->value('c.sale_no');

                if ($saleNo !== null) {
                    return (string) $saleNo;
                }
            }
        }

        return null;
    }

    /**
     * এই বিলের চালান এখনো খসড়া কি — কাউন্টারে আটকে থাকা বিক্রয়ের পাহারার জন্য।
     */
    private function challanStillDraft(SalesInvoice $invoice): bool
    {
        $invoice->loadMissing('lines.challanLine.challan');

        return $invoice->lines->contains(
            fn ($line) => $line->challanLine?->challan?->status === DocumentStatus::DRAFT,
        );
    }
}
