<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasDocumentStatus;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\OpensInReach;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\SettlementTerms;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Models\VoucherBillShare;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * ক্রয় বিল — কী দিতে হবে।
 *
 * বিলটা দায়টা সরবরাহকারীর নামে বসায়, আর ঠিক সেই কারণে সরবরাহকারীর প্রদেয়
 * নিজে থেকেই মেলে: প্রদেয়ের সংখ্যাটা কোথাও জমা থাকে না, খতিয়ান থেকে গোনা
 * হয়। জমা রাখলে বিল বাতিল হলে দুই জায়গায় বদলাতে হত, আর একটা বাদ পড়ত।
 *
 * @property \Illuminate\Support\Carbon $trx_date
 * @property \Illuminate\Support\Carbon|null $received_on
 * @property \Illuminate\Support\Carbon|null $due_on
 * @property \Illuminate\Support\Carbon|null $be_date
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 */
class PurchaseBill extends Model implements Drillable, SettlementTerms, \App\Core\Contracts\ShowsItselfForSigning, \App\Core\Contracts\NoteTarget, \App\Core\Contracts\NoteTargetLines, \App\Core\Contracts\ReturnsGoodsForNotes, \App\Core\Contracts\RevaluesStockForNotes, \App\Core\Contracts\SummarisesItsList
{
    use BelongsToCompany;
    use HasDocumentStatus;
    use HasPublicId;
    use IsAudited;
    use \App\Core\Concerns\NamesItsPartyInNotices; // ⭐ বিজ্ঞপ্তিতে পক্ষের নাম (গ্রাহক হলে · পয়েন্ট) — মালিক, ১৯ অক্টোবর ২০২৬
    use OpensInReach; // ⭐ নোটিফিকেশন/সইয়ের লিংক নাগাল ধরে খোলে, মাথায় বাছা শাখা ধরে নয় (মালিক: "নোটিফিকেশনে ক্লিক করলে দেখা যায় না", ২৪ অক্টোবর ২০২৬)
    use ScopedToUserBranch;
    use SoftDeletes;

    protected $table = 'pur_bills';

    /**
     * ⭐ তিন-মুখী মিলকরণের ফল — মালিকের স্পেকের শব্দেই।
     *
     * ── ⚠️ কেন `EXCEPTION` আর `MISMATCH` আলাদা ───────────────────────
     * ⓘ `MISMATCH` মানে **সংখ্যা মেলেনি** — দর বা পরিমাণে ফাঁক, আর
     * ফাঁকটা মাপা যায়। ⛔ `EXCEPTION` মানে **মেলানোই যায়নি**: আদেশ
     * নেই, চালান নেই, বা কাগজটা অন্য সরবরাহকারীর।
     *
     * ⚠️ দুইটা এক করে ফেললে তালিকাটা মিথ্যা বলত — যে বিলে দুই টাকার
     * ফাঁক আর যে বিলের কোনো আদেশই নেই, দুইটা একই সারিতে বসত, অথচ
     * প্রথমটা হিসাবরক্ষকের কাজ আর দ্বিতীয়টা ক্রয় বিভাগের।
     */
    public const MATCH_MATCHED = 'matched';

    public const MATCH_PARTIAL = 'partial';

    public const MATCH_MISMATCH = 'mismatch';

    public const MATCH_EXCEPTION = 'exception';

    /** @var list<string> */
    public const MATCH_STATES = [
        self::MATCH_MATCHED,
        self::MATCH_PARTIAL,
        self::MATCH_MISMATCH,
        self::MATCH_EXCEPTION,
    ];

    /**
     * ⛔ যে ফলগুলো মানুষের নজর চায়।
     *
     * ⓘ `matched` তালিকায় আসে না — মিলে যাওয়া বিল নিয়ে কারও কিছু
     * করার নেই, আর ওগুলো দেখালে ব্যতিক্রমের তালিকাটা গোটা বিলের
     * তালিকা হয়ে যেত।
     *
     * @var list<string>
     */
    public const MATCH_NEEDS_ATTENTION = [
        self::MATCH_PARTIAL,
        self::MATCH_MISMATCH,
        self::MATCH_EXCEPTION,
    ];

    protected $fillable = [
        'company_id', 'branch_id', 'financial_year_id', 'document_no',
        'supplier_id', 'warehouse_id', 'trx_date', 'due_on', 'supplier_bill_no', 'supplier_challan_no',
        // ⭐ কোন কাউন্টারে জন্মাল — store_counter (দোকানের সরাসরি ক্রয়) / direct (সরাসরি মাল গ্রহণ); খালি = আদেশ/গ্রহণ থেকে (১৬ ডিসেম্বর ২০২৬)
        'entry_channel',
        // ⭐ উৎসে কর্তন — হিসাব #১, ২০ অক্টোবর ২০২৬ ([[WithheldTax]])
        'ait_amount', 'vds_amount',

        /*
         * ⭐ যেদিন মাল এল — বিলের তারিখ থেকে আলাদা।
         *
         * ⓘ `trx_date` সরবরাহকারীর কাগজে ছাপা তারিখ, আর খতিয়ান ওটাই
         * ধরে। ⚠️ কিন্তু গাড়ি প্রায়ই পরে আসে, আর **মজুদ বসে গাড়ির
         * দিনে** — নাহলে জুলাইয়ের বিলের মাল জুলাইয়ের মজুদে বসত যদিও
         * আগস্টে এসেছে, আর মাস-শেষের গণনা কোনোদিন মিলত না।
         *
         * ⓘ খালি মানে "আগের মতোই" — সেবা স্তরে `received_on ?? trx_date`।
         */
        'received_on',

        /*
         * ⭐ কাগজটার পরিশোধের শর্ত — মালিকের `Payment Terms`।
         *
         * ⓘ সাতটা বিকল্পই শেষে একটা তারিখে গিয়ে দাঁড়ায় (`due_on`), কিন্তু
         * তারিখটা **কেন** সেই তারিখ তা বলে না। ⚠️ "৫ সেপ্টেম্বর" মানে
         * নগদে কেনা, নাকি মাল পৌঁছে দিয়ে টাকা — একই দিন হতে পারে, অর্থ
         * আলাদা। ⛔ ধরনটা না রাখলে *"এই মাসে COD-তে কত কিনলাম"* প্রশ্নের
         * উত্তর কোথাও থাকত না।
         */
        'payment_term',

        'carrier_id', 'carrier_name', 'transport_cost', 'vehicle_no', 'driver_name',

        // ⭐ অন্যান্য খরচ — ঘাট, টোল ইত্যাদি; ভাড়ার মতোই আনার খরচ ([[PurchaseBillService::bringingInCost()]]; নমুনা v6 গ, ২১ নভেম্বর ২০২৬)
        'other_cost',
        // ⭐ আমদানির শুল্ক আর সিএন্ডএফ/খালাস — মালের দামে বসে (ক্রয়ের ফ্যাক্টরি ভাগ, ২২ ডিসেম্বর ২০২৬)
        'import_duty', 'clearing_cost',

        /*
         * ── আমদানি চালান — পাঁচটা ঘর, একই কারণে এখানে ─────────────
         *
         * ⚠️ উপরের ভাড়ার পাঁচটার মতোই: `$fillable`-এ না লিখলে
         * `preventSilentlyDiscardingAttributes()` ব্যতিক্রম ছুড়বে
         * (local ও testing-এ), আর লাইভে ঘরগুলো নীরবে খালি যেত।
         *
         * ⓘ পাঁচটাই ঐচ্ছিক — দেশের ভিতরের ক্রয়ে আমদানির কিছুই নেই।
         */
        'lc_no', 'be_no', 'be_date', 'vessel', 'port_of_entry',

        'subtotal', 'discount', 'tax', 'total',
        // ⭐ কর কোথায় কাটা — `bill` বা `payment`; দুবার কাটা ঠেকায় ([[PaymentWithholding]])
        'withheld_at',
        'status', 'narration', 'created_by',

        /*
         * ⭐ তিন-মুখী মিলকরণের ফল — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ `$fillable`-এ না লিখলে `preventSilentlyDiscardingAttributes()`
         * ব্যতিক্রম ছুড়ত local ও testing-এ, আর লাইভে ঘর দুইটা **নীরবে
         * খালি** যেত — অর্থাৎ পাহারাটা থাকত কেবল কাগজে।
         */
        'match_state', 'match_difference',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'trx_date' => 'date',
            'received_on' => 'date',
            'due_on' => 'date',

            // খালাসের তারিখ — বিলের তারিখের সাথে এক নয়, তাই নিজের ঘর
            'be_date' => 'date',
            'cancelled_at' => 'datetime',
            'subtotal' => 'decimal:4',
            'discount' => 'decimal:4',
            'tax' => 'decimal:4',
            'total' => 'decimal:4',
            'ait_amount' => 'decimal:4',
            'vds_amount' => 'decimal:4',

            // ⓘ বাকি টাকার ঘরগুলোর সমান মাপ — নাহলে যোগ-বিয়োগে
            // এক পয়সা করে হারাত, আর ধরা পড়ত মাস শেষে
            'transport_cost' => 'decimal:4',
            'other_cost' => 'decimal:4',
            'import_duty' => 'decimal:4',
            'clearing_cost' => 'decimal:4',
            // ⭐ আনলোডিং (মালিক, ১৮ নভেম্বর ২০২৬) — কেবল সেবা বসায় ([[ChargesUnloading]])
            'unload_amount' => 'decimal:4',
            'unload_rate' => 'decimal:4',
            'unload_cartons' => 'decimal:4',

            // ⓘ বাকি টাকার ঘরগুলোর সমান মাপ — মিলকরণের পার্থক্যও টাকা
            'match_difference' => 'decimal:4',
        ];
    }

    /** ⭐ সইকারীর পাতায় — পণ্য, পরিমাণ, ফ্রি, দর, টাকা ([[PurchaseSigningSheet]]; মালিক, ১২ নভেম্বর ২০২৬) */
    public function signingSheet(): array
    {
        return \App\Modules\Purchase\Support\PurchaseSigningSheet::ofBill($this);
    }

    /** @return HasMany<PurchaseBillLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseBillLine::class)->orderBy('line_no');
    }

    /**
     * এই চালানের ঘাড়ে যত খরচ বসেছে — ভাড়া, হাম্মালি, গাড়িভাড়া।
     *
     * ── ⭐ কেন ক্রয়ের দিক থেকেও সম্পর্কটা লাগে ──────────────────────
     * মালিকের কথা: *"একই পণ্যের বিলে দুইবার ভাড়া বসলে সমস্যা, তাই
     * যেগুলো পেন্ডিং তালিকা করে দিলেই ভালো"*।
     *
     * ⓘ খরচ ভাউচারের পর্দা এই যোগফলটাই "আগে বসেছে" কলামে দেখায়।
     * ⛔ দুইবার বসানো **আটকানো হয় না** — মালিকের নির্দেশ *"আটকে দেব না,
     * দেখিয়ে দেব"*, কারণ কখনো সত্যিই দুইবার ভাড়া লাগে (ফেরত,
     * পুনঃপরিবহন)।
     *
     * @return HasMany<VoucherBillShare, $this>
     */
    public function billShares(): HasMany
    {
        return $this->hasMany(VoucherBillShare::class, 'purchase_bill_id');
    }

    /**
     * চালানে কী কী মাল — এক লাইনে, পর্দায় দেখানোর জন্য।
     *
     * ⓘ তিনটার বেশি হলে "…" — তালিকাটা ট্যাগের টেবিলের একটা ঘরে বসে,
     * আর ওখানে লম্বা লেখা সারিটাকে ভেঙে দিত।
     */
    public function getGoodsSummaryAttribute(): string
    {
        $all = $this->goods_names;
        $names = array_slice($all, 0, self::GOODS_SHOWN);

        if ($names === []) {
            return '—';
        }

        return implode(' · ', $names).(count($all) > self::GOODS_SHOWN ? ' …' : '');
    }

    /**
     * চালানের **সব** মালের নাম — কাটা নয়, ভাঁজ খুললে যা দেখা যায়।
     *
     * ── ⭐ কেন আলাদা করে বসানো হলো, ২১ সেপ্টেম্বর ২০২৬ ──────────────
     * মালিকের কথা: *"goods e item zodi ekhane besi hoy tahole vaj kora
     * thbe"* — অর্থাৎ ঘরটা ছোট থাকবে, কিন্তু চাইলে পুরোটা দেখা যাবে।
     *
     * ⛔ নামটা কীভাবে বের হয় (`display_name`, নাহলে `name_bn`, নাহলে
     * `—`) সেই নিয়মটা দুই জায়গায় লিখলে একদিন দুইটা আলাদা হয়ে যেত:
     * ভাঁজ করা অবস্থায় এক নাম, খোলা অবস্থায় আরেক। ⓘ তাই নিয়মটা
     * এখানেই একবার, আর [[getGoodsSummaryAttribute]] এটাকেই কেটে নেয়।
     *
     * ⚠️ `lines` আগেই eager-load করা (`with(['lines.product'])`), আর
     * রিপোতে `preventLazyLoading` চালু — তাই এখানে নতুন কোনো কোয়েরি
     * হয় না, আর হলে সেটা ব্যতিক্রম ছুড়ত।
     *
     * @return list<string>
     */
    /**
     * ⭐ নামগুলো ভাঁজ করা লাগবে কি না।
     *
     * ── ⛔ কেন সিদ্ধান্তটা এখানে, ভিউতে নয় ──────────────
     * খরচের ভাউচারের পর্দাটা `accounts` মডিউলের, আর
     * `accounts`-এর `depends_on` **ইচ্ছাকৃতভাবে ফাঁকা** — বাকি
     * সবাই এর উপর দাঁড়ায়, তাই এর কারও উপর দাঁড়ানো চলে না।
     *
     * ⚠️ ভিউতে `PurchaseBill::GOODS_SHOWN` লেখা ছিল, আর
     * [[BoundariesTest]] সেটা ধরেছে। ⓘ সংখ্যাটা তো এই
     * শ্রেণিরই — তার উত্তরটাও এখান থেকেই আসা উচিত।
     *
     * ⭐ বাড়তি লাভ: কাটা ([[goods_summary]]) আর ভাঁজ — দুইটাই
     * এখন একটাই সংখ্যা ধরে, দুই জায়গায় লেখা নয়।
     */
    public function getGoodsFoldedAttribute(): bool
    {
        return count($this->goods_names) > self::GOODS_SHOWN;
    }

    public function getGoodsNamesAttribute(): array
    {
        return $this->lines
            ->map(fn ($l) => $l->product?->display_name ?? $l->product?->name_bn ?? '—')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * মিল যা সাথে দিয়ে দিল — অন্য পণ্য, বিলের মোটে নেই।
     *
     * ⚠️ [[lines]]-এর সাথে মিশিয়ে ফেলা যাবে না। বিলের যোগফল কেবল
     * `lines` থেকে আসে; এই সারিগুলোর কোনো দর নেই বলে তারা যোগ হয় না,
     * অথচ গুদামে ঠিকই ঢোকে (ফ্রি ভাণ্ডারে)।
     *
     * @return HasMany<PurchaseBillGiftLine, $this>
     */
    public function giftLines(): HasMany
    {
        return $this->hasMany(PurchaseBillGiftLine::class)->orderBy('line_no');
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * এই বিলের বিপরীতে যত পরিশোধ বসেছে।
     *
     * @return HasMany<PaymentLine, $this>
     */
    public function paymentLines(): HasMany
    {
        return $this->hasMany(PaymentLine::class, 'purchase_bill_id');
    }

    /**
     * এই বিলে কত টাকা দেওয়া হয়েছে।
     *
     * ── কেবল খাতায় বসা পরিশোধ ───────────────────────────────────────
     * খসড়া পরিশোধে টাকা এখনো যায়নি — ওটা লেখা হয়েছে, পোস্ট হয়নি।
     * গুনলে বিলটা শোধ দেখাত অথচ সরবরাহকারীর কাছে টাকা যায়নি, আর
     * বকেয়ার তালিকা থেকে বিলটা নীরবে হারিয়ে যেত।
     *
     * ধরা পড়েছে পর্দা চালিয়ে: একটা খসড়া পরিশোধ তৈরি করেই দেখা গেল
     * ১,০০০ টাকার বিলের বাকি ৪০০ দেখাচ্ছে।
     *
     * বাতিল হয়ে যাওয়া পরিশোধও বাদ — টাকাটা ফেরত এসেছে, বিলটা আবার বাকি।
     */
    public function paidAmount(): string
    {
        /*
         * তালিকা withPaid() দিয়ে এলে অঙ্কটা সারির সাথেই এসেছে।
         *
         * পরিশোধের পর্দায় বকেয়া বিলগুলো ঝুলন্ত তালিকায় দেখানো হয়, আর
         * প্রতিটার পাশে বাকি টাকা লেখা থাকে। এই ঘরটা না থাকলে বিলপ্রতি
         * একটা করে যোগফল — বকেয়ার তালিকা ছাঁকার সময় একবার, তারপর
         * পর্দায় লেখার সময় আরেকবার।
         */
        $preloaded = $this->getAttribute('paid_total');

        /*
         * ⛔ শাখার দেয়াল ছাড়া — পুরো ERP অডিট, ক্রয় ⚠️৯ (৬ অক্টোবর ২০২৬)। ⓘ পরিশোধ বসে লেখকের শাখায়, বিল গুদামের শাখায়;
         * দেয়াল থাকলে অন্য শাখার পরিশোধ যিনি দেখেন না তাঁর কাছে বিলটা পুরো বাকি দেখাত — আর আবার দেওয়া যেত। টাকার যাচাই
         * গোটা কোম্পানিতে (কোম্পানির দেয়াল থাকে)।
         */
        $paid = $preloaded ?? $this->paymentLines()
            ->whereHas('payment', fn ($q) => $q->withoutGlobalScope('user-branch')->posted())
            ->sum('amount');

        /*
         * ⓘ ভাউচারে দেওয়া টাকাও যোগ হয় ([[paidByPaymentVouchers()]])।
         * তালিকা `withPaid()` দিয়ে এলে ওটাও সারির সাথেই এসেছে, তাই
         * তখন আর কোয়েরি নয় — দুই পথে একই অঙ্ক।
         */
        $byVoucher = $preloaded === null
            ? $this->paidByPaymentVouchers()
            : (string) ($this->getAttribute('voucher_paid_total') ?? '0');

        return bcadd((string) ($paid ?: '0'), $byVoucher, 4);
    }

    /**
     * এই বিলের বিপরীতে লেখা পরিশোধ ভাউচার — ২০ সেপ্টেম্বর ২০২৬।
     *
     * ── ⭐ কেন লাগল ────────────────────────────────────────────────────
     * মালিকের নিয়মে ক্রয়ের কাউন্টারের টাকা এখন **পরিশোধ ভাউচার**
     * ([[DirectPurchaseService::payOneWay()]]), ক্রয়ের নিজের কাগজ নয়।
     * ⛔ কেবল পুরনো কাগজ গুনলে কাউন্টারে টাকা দেওয়া প্রতিটা বিল
     * "পুরো বাকি" দেখাত, আর তাগাদার তালিকায় থেকে যেত — ঠিক যে ভুলটা
     * বিক্রয়ের দিকে [[SalesInvoice::paidByReceiptVouchers()]] সারিয়েছে।
     *
     * ⓘ কেবল **খাতায় বসা** ভাউচার: সইয়ের অপেক্ষায় থাকা খসড়া টাকা নয়।
     * ⚠️ বিলের বিপরীতে লেখা **রসিদ** (ফেরত টাকা) এখানে যোগ হয় না — ক্রয়
     * ফেরতের নিজের পথ আছে, আর মেশালে বাকিটা দুইবার কমত।
     */
    public function paidByPaymentVouchers(): string
    {
        // ⛔ শাখার দেয়াল ছাড়া — ক্রয় ⚠️৯ ([[paidAmount()]])
        $single = (string) (Voucher::acrossBranches()
            ->where('type', Voucher::PAYMENT)
            ->where('against_type', static::drillSourceType())
            ->where('against_id', $this->getKey())
            ->posted()
            ->sum('amount') ?: '0');

        // ⭐ এক পরিশোধে বহু বিল — এই বিলের সারিতে যতটা বসল, কেবল পোস্ট হওয়া পরিশোধের ([[VoucherAllocation]]; cb-ma-5)
        $rows = (string) (\App\Modules\Accounts\Models\VoucherAllocation::query()
            ->where('against_type', static::drillSourceType())
            ->where('against_id', $this->getKey())
            ->whereHas('voucher', fn ($v) => $v->withoutGlobalScope('user-branch')->where('type', Voucher::PAYMENT)->posted())
            ->sum('amount') ?: '0');

        return bcadd($single, $rows, 4);
    }

    /**
     * তালিকার জন্য পরিশোধের যোগফল — বিলপ্রতি একটা নয়, পুরোটার জন্য একটা।
     *
     * শর্তগুলো উপরের paidAmount()-এর হুবহু নকল, আর সেটা ইচ্ছাকৃত ঝুঁকি:
     * দুই জায়গায় দুই রকম হলে তালিকায় এক অঙ্ক আর একক পাতায় আরেক অঙ্ক
     * দেখা যেত। একটা বদলালে অন্যটাও বদলাতে হবে — PaymentServiceTest
     * দুই পথেই একই ফল আসছে কি না দেখে।
     */
    /**
     * বিলের তিন কাটার উপ-কোয়েরি — পরিশোধ, পরিশোধ-ভাউচার আর পাকা ফেরত ([[scopeWithPaid()]], [[scopeStillOwed()]] দুজনেই নেয়, যাতে
     * তালিকার অঙ্ক আর ছাঁকনির অঙ্ক কখনো আলাদা না হয়)।
     *
     * @return array{0: Builder, 1: Builder, 2: Builder}
     */
    private static function owedParts(): array
    {
        /*
         * ⛔ শাখার দেয়াল ছাড়া — পুরো ERP অডিট, ক্রয় ⚠️৯ (৬ অক্টোবর ২০২৬)। ⓘ পরিশোধ বসে লেখকের শাখায়, বিল গুদামের শাখায়;
         * দেয়াল থাকলে অন্য শাখার পরিশোধ যিনি দেখেন না তাঁর কাছে বিলটা পুরো বাকি দেখাত — আর আবার দেওয়া যেত। টাকার যাচাই
         * গোটা কোম্পানিতে (কোম্পানির দেয়াল থাকে)।
         */
        $paid = PaymentLine::query()
            ->selectRaw('COALESCE(SUM(amount), 0)')
            ->whereColumn('pur_payment_lines.purchase_bill_id', 'pur_bills.id')
            ->whereHas('payment', fn ($q) => $q->withoutGlobalScope('user-branch')->posted());

        /*
         * ⭐ পরিশোধ ভাউচারও — [[paidByPaymentVouchers()]]-এর হুবহু শর্ত।
         * ⚠️ এখানে বাদ পড়লে তালিকায় বিলটা পুরো বাকি দেখাত আর একক পাতায়
         * শোধ — ঠিক ঐ দুই-অঙ্কের ভুল, যার কথা উপরের মন্তব্যে লেখা।
         */
        // ⭐ আর বহু বিলের পরিশোধের সারি — [[paidByPaymentVouchers()]]-এর হুবহু দ্বিতীয় অংশ, একই ঘরে (`voucher_paid_total`), যাতে এই ঘর
        // পড়া প্রতিটা তালিকা, রিপোর্ট আর ড্যাশবোর্ড নিজে থেকেই মেলে (cb-ma-5; বিক্রয়ের দিকে SalesInvoice::scopeWithCollected-এর একই)
        $byVoucher = Voucher::acrossBranches()
            ->selectRaw('COALESCE(SUM(amount), 0) + (SELECT COALESCE(SUM(a.amount), 0) FROM acc_voucher_allocations a'
                .' JOIN vouchers v ON v.id = a.voucher_id'
                .' WHERE a.against_type = ? AND a.against_id = pur_bills.id AND v.type = ? AND v.status = ? AND v.company_id = pur_bills.company_id)',
                [static::drillSourceType(), Voucher::PAYMENT, DocumentStatus::CONFIRMED])
            ->where('type', Voucher::PAYMENT)
            ->where('against_type', static::drillSourceType())
            ->whereColumn('against_id', 'pur_bills.id')
            ->posted();

        // ⭐ পাকা ফেরতও — [[returnedAmount()]]-এর হুবহু শর্ত (পুরো ERP অডিট, ক্রয় ⚠️৬, ৬ অক্টোবর ২০২৬)
        // ⭐ আর এই বিলের পাকা সরবরাহকারীর ডেবিট নোট — [[returnedAmount()]]-এর হুবহু ([[notedSql()]]; নকশা v5, ২৩ নভেম্বর ২০২৬)
        $returned = PurchaseReturn::acrossBranches()
            ->selectRaw('COALESCE(SUM(total), 0) + '.self::notedSql())
            ->whereColumn('pur_returns.purchase_bill_id', 'pur_bills.id')
            ->whereIn('status', DocumentStatus::POSTED);

        return [$paid, $byVoucher, $returned];
    }

    /**
     * ⭐ যে বিলে এখনো টাকা বাকি — ছাঁকনিটা ডাটাবেজে (পুরো ERP অডিট, ক্রয় ⚠️১৩, ৬ অক্টোবর ২০২৬)।
     *
     * ⛔ আগে পরিশোধের পর্দা সাম্প্রতিক ২০০টা নিশ্চিত বিল এনে তারপর PHP-তে বাকিগুলো রাখত — তাই পুরনো বাকি বিল কখনো তালিকায়
     * আসত না, অথচ পুরনো বাকি শোধই সবচেয়ে দরকারি। ⓘ বাকি = মোট − পরিশোধ − ভাউচারে দেওয়া − পাকা ফেরত, [[dueAmount()]]-এর
     * হুবহু, [[owedParts()]] থেকে।
     */
    public function scopeStillOwed(Builder $query): Builder
    {
        [$paid, $byVoucher, $returned] = self::owedParts();

        return $query->whereRaw(
            'pur_bills.total - pur_bills.ait_amount - pur_bills.vds_amount - ('.$paid->toSql().') - ('.$byVoucher->toSql().') - ('.$returned->toSql().') > 0',
            [...$paid->getBindings(), ...$byVoucher->getBindings(), ...$returned->getBindings()],
        );
    }

    public function scopeWithPaid(Builder $query): Builder
    {
        [$paid, $byVoucher, $returned] = self::owedParts();

        // pur_bills.* না দিলে addSelect শুধু সাব-কোয়েরিটাই আনত
        return $query->addSelect([
            'pur_bills.*',
            'paid_total' => $paid,
            'voucher_paid_total' => $byVoucher,
            'returned_total' => $returned,
        ]);
    }

    /**
     * এখনো কত বাকি।
     *
     * ঋণাত্মক হয় না: অতিরিক্ত শোধ (অগ্রিম) বিলের বাকি নয়, সরবরাহকারীর
     * খাতার ব্যাপার — ওটা এখানে দেখালে "বাকি −৫০০" পড়ে কেউ বুঝত না।
     */
    /**
     * ⭐ এই বিলের পাকা ক্রয়-ফেরত — পুরো ERP অডিট, ক্রয় ⚠️৬, ৬ অক্টোবর ২০২৬।
     * ⛔ নিশ্চিত ফেরত খাতায় দেনা কমাত, অথচ বিলের বাকি, পরিশোধের ভাগ আর বাকির রিপোর্টে নয় — ফেরত দেওয়া মালের টাকাও পুরো
     * পরিশোধ করা যেত, আর বাকির রিপোর্ট সরবরাহকারীর খাতার সাথে মিলত না।
     */
    public function returnedAmount(): string
    {
        $preloaded = $this->getAttribute('returned_total');

        // ⛔ শাখার দেয়াল ছাড়া — ক্রয় ⚠️৯ ([[paidAmount()]])
        if ($preloaded !== null) {
            return bcadd((string) $preloaded, '0', 4);
        }

        // ⭐ পাকা ফেরত + এই বিলের পাকা সরবরাহকারীর ডেবিট নোট (নকশা v5, ২৩ নভেম্বর ২০২৬; [[notedSql()]]-এর একই শর্ত)
        $returns = (string) PurchaseReturn::acrossBranches()->where('purchase_bill_id', $this->id)
            ->whereIn('status', DocumentStatus::POSTED)->sum('total');
        $noted = (string) DB::table('acc_notes')->where('company_id', $this->company_id)->where('against_type', static::drillSourceType())->where('against_id', $this->id)
            ->where('direction', 'debit')->whereNull('deleted_at')->whereIn('status', DocumentStatus::POSTED)->sum('total');

        return bcadd(bcadd($returns ?: '0', $noted ?: '0', 4), '0', 4);
    }

    /**
     * ⭐ উৎসে কেটে রাখা — AIT + VDS (হিসাব #১, ২০ অক্টোবর ২০২৬)। ⓘ সরবরাহকারী এটা কোনোদিন পান না, সরকার পায় ([[WithheldTax]]);
     * তাই সরবরাহকারীর বাকি থেকে বাদ — নাহলে কাটা অংশ চিরকাল "বাকি" দেখাত, আর কেউ সেটাও সরবরাহকারীকে দিয়ে ফেলত।
     */
    public function withheldAmount(): string
    {
        return bcadd((string) ($this->ait_amount ?? '0'), (string) ($this->vds_amount ?? '0'), 4);
    }

    public function dueAmount(): string
    {
        $due = bcsub(bcsub(bcsub((string) $this->total, $this->withheldAmount(), 4), $this->paidAmount(), 4), $this->returnedAmount(), 4);

        return bccomp($due, '0', 4) > 0 ? $due : '0.0000';
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * মাল যে গুদামে ঢুকেছে — ক্রয়-বিলের তালিকার "গুদাম" কলাম (মালিক, ১ অক্টোবর ২০২৬)।
     *
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('document_no', 'like', "%{$term}%")
                ->orWhere('supplier_bill_no', 'like', "%{$term}%")
                ->orWhereHas('supplier', fn (Builder $s) => $s->scopes(['search' => [$term]]));
        });
    }

    /**
     * স্টকের চলাচলে যে উৎস বসে — StockService::move()-এ পাঠানো হয়।
     *
     * বিল সচরাচর মাল নড়ায় না; নড়ায় কেবল যখন তার পেছনে কোনো চালান নেই,
     * অর্থাৎ মাল আর বিল একসাথে এসেছে। উৎসটা আলাদা রাখা হয়েছে যাতে
     * গুদামের খতিয়ানে দেখা যায় মালটা কোন কাগজে ঢুকেছিল।
     */
    public const STOCK_SOURCE = 'purchase_bill';

    /**
     * ভাঁজ করা অবস্থায় কয়টা মালের নাম দেখা যাবে।
     *
     * ⓘ সংখ্যাটা এখানে একবার, কারণ **দুই জায়গায় লাগে**: এক, নামগুলো
     * কাটতে ([[getGoodsSummaryAttribute]]); দুই, "ভাঁজটা আদৌ লাগবে কি
     * না" ঠিক করতে (খরচ ভাউচারের চালান-ট্যাগের ঘরে)।
     *
     * ⛔ দুই জায়গায় আলাদা সংখ্যা বসলে দুইটাই "কাজ করত", কেবল ভুল করে:
     * ঘরটা "…" দেখাত অথচ ভাঁজ খুলত না, বা ভাঁজ খুলে একই তিনটা নামই
     * আবার দেখাত।
     */
    public const GOODS_SHOWN = 3;

    // ── Drillable ───────────────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'purchase_bill';
    }

    public function drillDocumentNo(): string
    {
        return $this->document_no;
    }

    public function drillLabel(): string
    {
        return $this->supplier?->name() ?? $this->document_no;
    }

    public function drillRoute(): array
    {
        return ['purchase.bill.show', ['bill' => $this->id]];
    }

    /**
     * ⭐ গ২ — কোন ভাউচার এই কাগজটা মেটাতে পারে ([[SettlementTerms]], Accounts-Finance অডিট, ৪ অক্টোবর ২০২৬)।
     *
     * ⛔ আগে লুকানো "বিপরীতে" ঘরে যা লেখা হত তা-ই মানা হত — অঙ্ক, পক্ষ, ধরন, অবস্থা কিছুই দেখা হত না।
     */
    public function settlementTerms(): array
    {
        return [
            'voucher_type' => 'payment',
            'amount' => $this->dueAmount(),
            'up_to' => true,
            'party_type' => 'supplier',
            'party_id' => (int) $this->supplier_id,
            'party_required' => true,
            'open' => $this->status === DocumentStatus::CONFIRMED && bccomp($this->dueAmount(), '0', 4) > 0,
        ];
    }
    /*
     * ⭐ সরবরাহকারীর ডেবিট নোটের বিল — মালিকের নকশা v5, ২৩ নভেম্বর ২০২৬ ([[\App\Core\Contracts\NoteTarget]], [[\App\Core\Contracts\NoteTargetLines]],
     * [[\App\Core\Contracts\ReturnsGoodsForNotes]])। ⓘ কেবল এই সরবরাহকারীর, পাকা বিল; বাতিল বা খসড়া নয়।
     */
    public static function noteTargetFor(string $number, string $partyType, int $partyId): ?self
    {
        if ($partyType !== 'supplier' || trim($number) === '') {
            return null;
        }

        return self::acrossBranches()
            ->where('document_no', trim($number))
            ->where('supplier_id', $partyId)
            ->whereIn('status', DocumentStatus::POSTED)
            ->first();
    }

    public function noteTargetType(): string
    {
        return static::drillSourceType();
    }

    public function noteTargetNumber(): string
    {
        return (string) $this->document_no;
    }

    /** ⓘ ডেবিট নোট আমাদের দেনা কমায় — "জায়গা" বিলের মোট − ফেরত − আগের পাকা ডেবিট নোট (ক্রেডিট নোটের সীমা কেবল বিক্রয়ে মাপা হয়) */
    public function noteCreditRoom(?int $exceptNoteId = null): string
    {
        $room = bcsub((string) $this->total, $this->returnedAmount(), 4);

        return bccomp($room, '0', 4) > 0 ? $room : '0.0000';
    }

    /** ⓘ বিলের ভ্যাট ÷ ভ্যাটের আগের অঙ্ক */
    public function noteTaxRate(): string
    {
        $base = bcsub((string) $this->total, (string) ($this->tax ?? '0'), 4);

        return bccomp($base, '0', 4) > 0 && bccomp((string) ($this->tax ?? '0'), '0', 4) > 0 ? bcdiv((string) $this->tax, $base, 6) : '0';
    }

    /**
     * ⭐ বিলের সারি — দর এককপ্রতি নিট (ছাড় বাদে, ভ্যাট বাদে; ফেরত যে দরে মাপে [[PurchaseReturnService::netRate()]]), আর মালের যত
     * এখনো মজুদে। ⓘ "মজুদে" = এই বিলের (বা তার মাল-গ্রহণের) দামের স্তরে যা এখনো পড়ে আছে, সারির পরিমাণের অনুপাতে — ডেবিট নোটের
     * দামের ছাড়ের সেই ভাগ মজুদের দাম কমায় (Cr ১১২০), বিক্রি হয়ে যাওয়া ভাগ ক্রয়মূল্যের পার্থক্যে (Cr ৫১৫০)।
     */
    public function noteTargetLines(): array
    {
        $net = app(\App\Modules\Purchase\Services\PurchaseReturnService::class);
        $bn = app()->getLocale() === 'bn';
        $lines = $this->lines()->with('product.unit')->get();

        $layers = $this->noteLayers($lines->pluck('product_id')->unique()->values()->all())
            ->groupBy('product_id')
            ->selectRaw('product_id, COALESCE(SUM(qty_in), 0) as qty_in, COALESCE(SUM(qty_remaining), 0) as qty_left')
            ->get()->keyBy('product_id');

        $returned = $this->returnedByLine($lines->pluck('id')->all());

        return $lines
            ->filter(fn (PurchaseBillLine $l) => bccomp((string) $l->qty, '0', 4) > 0 && $l->product !== null)
            ->map(function (PurchaseBillLine $l) use ($net, $bn, $layers, $returned) {
                $qty = (string) $l->qty;
                $rate = $net->netRate($l);
                $base = bcmul($rate, $qty, 4);
                $unit = $l->product->unit;
                $layer = $layers->get($l->product_id);
                $inStock = $layer === null || bccomp((string) $layer->qty_in, '0', 4) <= 0
                    ? $qty
                    : bcdiv(bcmul($qty, (string) $layer->qty_left, 8), (string) $layer->qty_in, 4);

                return [
                    'line_id' => (int) $l->id,
                    'product_id' => (int) $l->product_id,
                    'name' => $l->product->name(),
                    'unit' => (string) ($unit === null ? '' : ($bn && filled($unit->name_bn) ? $unit->name_bn : $unit->name_en)),
                    'qty' => bcadd($qty, '0', 4),
                    'rate' => $rate,
                    'vat_rate' => bccomp($base, '0', 4) > 0 ? bcadd(bcdiv(bcmul((string) ($l->tax ?? '0'), '100', 8), $base, 6), '0.005', 2) : '0.00',
                    'in_stock' => $inStock,
                    'returned' => $returned[(int) $l->id] ?? '0.0000',
                ];
            })->values()->all();
    }

    public function noteTargetIssuedAt(): ?\DateTimeInterface
    {
        return $this->created_at;
    }

    /**
     * ⭐ বিলের সারি ধরে পাকা ক্রয় ফেরত — নোটের পরিমাণের সীমা এটুকু বাদ দেয় (একই মাল দুবার ফেরত নয়)।
     *
     * @param  list<int>  $lineIds
     * @return array<int, string>
     */
    private function returnedByLine(array $lineIds): array
    {
        if ($lineIds === []) {
            return [];
        }

        return PurchaseReturnLine::query()
            ->whereIn('purchase_bill_line_id', $lineIds)
            ->whereHas('return', fn ($q) => $q->withoutGlobalScopes()->whereIn('status', DocumentStatus::POSTED))
            ->groupBy('purchase_bill_line_id')
            ->selectRaw('purchase_bill_line_id, COALESCE(SUM(qty), 0) as returned')
            ->pluck('returned', 'purchase_bill_line_id')
            ->map(fn ($q) => bcadd((string) $q, '0', 4))
            ->all();
    }

    /**
     * ⓘ এই বিলের মালের দামের স্তর যেসব উৎসে — বিল নিজে, আর তার মাল-গ্রহণগুলো।
     *
     * @return list<array{0: string, 1: int}>
     */
    private function noteLayerSources(): array
    {
        $receiptIds = PurchaseReceiptLine::query()->withoutGlobalScopes()
            ->whereIn('id', $this->lines()->pluck('purchase_receipt_line_id')->filter()->unique()->values())
            ->pluck('purchase_receipt_id')->unique()->values()->all();

        return [[self::STOCK_SOURCE, (int) $this->id], ...array_map(fn ($id) => [PurchaseReceipt::STOCK_SOURCE, (int) $id], $receiptIds)];
    }

    /**
     * ⓘ বিলের জীবিত দামের স্তর — পুনর্মূল্যায়নে বা বাতিলে খালি হওয়া পুরনো স্তর বাদ (নাহলে নতুন স্তরের সাথে আগমন দুবার গোনা হত)।
     *
     * @param  list<int>  $productIds
     */
    private function noteLayers(array $productIds): \Illuminate\Database\Query\Builder
    {
        $sources = $this->noteLayerSources();

        return DB::table('inv_cost_layers')
            ->where('company_id', $this->company_id)
            ->whereIn('product_id', $productIds)
            ->where(function ($q) use ($sources) {
                foreach ($sources as [$type, $id]) {
                    $q->orWhere(fn ($s) => $s->where('source_type', $type)->where('source_id', $id));
                }
            })
            ->whereNotIn('id', DB::table('inv_cost_layer_uses')->where('company_id', $this->company_id)
                ->where(fn ($u) => $u->where('source_type', 'like', '%:revalue')->orWhere('source_type', 'like', '%:cancel'))
                ->select('cost_layer_id'));
    }

    /**
     * ⭐ সরবরাহকারীর ডেবিট নোটের দামের ছাড় মজুদের দামে — [[\App\Core\Contracts\RevaluesStockForNotes]]।
     *
     * ⓘ মজুদের নিজের পুনর্মূল্যায়ন ([[\App\Modules\Inventory\Services\CostLayerService::revalue()]]) — অন্য দামে বিল হলে ক্রয়
     * যে পথ নেয়: পুরনো স্তর পুরনো দামে খালি, তাকে যা আছে নতুন দামে নতুন স্তর। ফেরত আসা `shelf_diff` ঠিক ততটা, যতটা মজুদের মূল্য
     * বদলাল — তাই খাতার Cr ১১২০ সেটাই, আর মজুদ-মূল্য রিপোর্ট আর খাতা এক অঙ্ক বলে। ⓘ দাম ৪ দশমিকে গোল করে বসানো হয়, যাতে
     * তফাতটা জমা দামের সাথে হুবহু মেলে। ⓘ একই উৎসের স্তরগুলো এক দামের ধরা হয় (একটা বিলের এক পণ্য এক দামে আসে)।
     */
    public function noteRevalueStock(array $lines, int $sign, string $date, string $noteNo): array
    {
        $costs = app(\App\Modules\Inventory\Services\CostLayerService::class);
        $sources = $this->noteLayerSources();
        $out = [];

        foreach (array_values($lines) as $i => $line) {
            $productId = (int) $line['product_id'];
            $per = $line['per_unit'] ?? null;

            if ($per === null) {
                $qtyIn = (string) ($this->noteLayers([$productId])->sum('qty_in') ?: '0');
                $per = bccomp($qtyIn, '0', 4) > 0 ? bcdiv((string) $line['amount'], $qtyIn, 6) : '0';
            }

            $shelf = '0';

            if (bccomp((string) $per, '0', 6) > 0) {
                foreach ($sources as [$type, $id]) {
                    $layer = $this->noteLayers([$productId])->where('source_type', $type)->where('source_id', $id)->orderBy('id')->first();

                    if ($layer === null) {
                        continue;
                    }

                    $new = bcadd(bcadd((string) $layer->unit_cost, bcmul((string) $per, (string) $sign, 6), 6), '0', 4);
                    $new = bccomp($new, '0', 4) < 0 ? '0.0000' : $new;
                    $moved = $costs->revalue($type, $id, $productId, $new, $date);
                    $diff = (string) $moved['shelf_diff'];
                    $shelf = bcadd($shelf, bccomp($diff, '0', 4) < 0 ? bcmul($diff, '-1', 4) : $diff, 4);
                }
            }

            $out[$i] = ['per_unit' => (string) $per, 'shelf' => $shelf];
        }

        return $out;
    }

    /**
     * ⭐ ডেবিট নোটের "মাল ফেরত গেছে" সারি — ক্রয় ফেরত (PR), এই বিলে বাঁধা, এখনই পাকা। ⓘ ফেরতই মাল বের করে আর খাতায় তোলে
     * (Dr ২১১১ / Cr ১১২০ · Cr ২১২০) — নোট ঐ সারি আবার তোলে না। নোটের সই এই ফেরতেরও সই।
     */
    public function noteReturnGoods(array $lines, string $date, string $narration, string $noteNo, bool $approved = false): array
    {
        $service = app(\App\Modules\Purchase\Services\PurchaseReturnService::class);
        $note = trim($noteNo.' — '.$narration, ' —');

        $return = $service->create([
            'supplier_id' => $this->supplier_id,
            'warehouse_id' => $this->warehouse_id,
            'purchase_bill_id' => $this->id,
            'trx_date' => $date,
            'narration' => $note,
        ], array_map(fn (array $l) => [
            'product_id' => (int) $l['product_id'],
            'qty' => (string) $l['qty'],
            'purchase_bill_line_id' => (int) $l['line_id'],
        ], $lines));

        $return = $service->confirm($return, approvedUpstream: $approved);

        return [
            'type' => PurchaseReturn::drillSourceType(),
            'id' => (int) $return->id,
            'no' => (string) $return->document_no,
            'lines' => $return->lines->map(fn ($rl) => [
                'line_id' => (int) $rl->purchase_bill_line_id,
                'amount' => (string) $rl->amount,
                'tax' => (string) $rl->tax,
            ])->values()->all(),
        ];
    }

    /** নোট বাতিল — তার ক্রয় ফেরতও বাতিল; আগেই বাতিল হলে কিছু নয় */
    public static function noteCancelReturn(string $type, int $id, string $reason): void
    {
        if ($type !== PurchaseReturn::drillSourceType()) {
            return;
        }

        $return = PurchaseReturn::acrossBranches()->whereKey($id)->first();

        if ($return === null || $return->status === DocumentStatus::CANCELLED) {
            return;
        }

        app(\App\Modules\Purchase\Services\PurchaseReturnService::class)->cancel($return, $reason);
    }

    /**
     * ⭐ বিলের বিপরীতে পাকা সরবরাহকারীর ডেবিট নোট — দেনা কমায়, তাই বিলের বাকিও (বিক্রয়ের [[SalesInvoice::notedAmount()]]-এর আয়না)।
     * ⓘ নোটের `total` কেবল নোটের নিজের সারি — ক্রয় ফেরতে যাওয়া সারি ফেরতেই গোনা, দুবার নয়।
     */
    public static function notedSql(): string
    {
        return "(SELECT COALESCE(SUM(n.total), 0) FROM acc_notes n WHERE n.against_type = 'purchase_bill' AND n.against_id = pur_bills.id AND n.company_id = pur_bills.company_id"
            ." AND n.direction = 'debit' AND n.deleted_at IS NULL AND n.status IN ('".implode("','", DocumentStatus::POSTED)."'))";
    }

    /**
     * ⭐ The list's total ([[ListSummary]]) - counted only [[DocumentStatus::POSTED]]; drafts and cancelled in their own groups
     * (the phone's purchase list; excuse cut, 20 Dec 2026).
     */
    public static function listSummary(): \App\Core\Support\SummaryShape
    {
        return new \App\Core\Support\SummaryShape(self::class, 'total', [
            ...array_fill_keys(\App\Core\Support\DocumentStatus::POSTED, \App\Core\Support\ListSummary::COUNTED),
            \App\Core\Support\DocumentStatus::DRAFT => \App\Core\Support\ListSummary::DRAFT,
            \App\Core\Support\DocumentStatus::CANCELLED => \App\Core\Support\ListSummary::CANCELLED,
        ]);
    }
}
