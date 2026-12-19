<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasDocumentStatus;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Models\VoucherAllocation;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Support\SalesSigningSheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * বিক্রয় বিল — টাকা পাওনা হলো।
 *
 * এখানেই আয় ও প্রাপ্য খাতায় বসে, আর একই সাথে বিক্রীত পণ্যের ব্যয়ও —
 * নাহলে লাভ-ক্ষতির হিসাবে আয় থাকত কিন্তু তার পেছনের খরচ থাকত না, আর
 * মুনাফা বাস্তবের চেয়ে বেশি দেখাত।
 *
 * @property \Illuminate\Support\Carbon $trx_date
 * @property \Illuminate\Support\Carbon|null $due_on
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 * @property \Illuminate\Support\Carbon|null $parked_at
 */
class SalesInvoice extends Model implements \App\Core\Contracts\SummarisesItsList, Drillable, ShowsItselfForSigning, \App\Core\Contracts\SettlementTerms, \App\Core\Contracts\NoteTarget, \App\Core\Contracts\NoteTargetLines, \App\Core\Contracts\ReturnsGoodsForNotes
{
    // ⭐ বিজ্ঞপ্তিতে "নাম · পয়েন্ট" ([[NamesItsCustomerInNotices]])
    use \App\Modules\Sales\Models\Concerns\NamesItsCustomerInNotices;
    use BelongsToCompany;
    use \App\Modules\Sales\Models\Concerns\CarriesTheSalesChannel;
    use HasDocumentStatus;
    use HasPublicId;
    use IsAudited;
    // ⭐ বিক্রয়কর্মী কেবল নিজের বাঁধা ডিলারের কাগজ দেখেন — ⛔১৬, ২ অক্টোবর ২০২৬ ([[DealerScope]])
    use \App\Core\Concerns\ScopedToUserDealers;
    use ScopedToUserBranch;
    use SoftDeletes;

    protected $table = 'sal_invoices';

    public const STOCK_SOURCE = 'sales_invoice';

    protected $fillable = [
        'company_id', 'branch_id', 'financial_year_id', 'document_no', 'sale_no',

        /*
         * টিলের পাঠানো চাবি — একই কার্টের দ্বিতীয় অনুরোধ চেনার জন্য।
         *
         * বেশিরভাগ বিলে খালি: সরাসরি বিক্রয়, ইমপোর্ট, চালান থেকে বিল
         * — কেউ চাবি পাঠায় না, আর তাদের কিছু বদলায় না।
         */
        'idempotency_key',

        /*
         * কাউন্টারে অপেক্ষা করছে — ক্রেতা টাকা আনতে গেছেন।
         *
         * তারিখ থাকা মানে ঝুলে আছে, না থাকা মানে সাধারণ খসড়া। নতুন
         * কোনো স্ট্যাটাস নয়, নাহলে "খসড়া কয়টা" দুই জায়গায় জিজ্ঞেস
         * করতে হত।
         */
        'parked_at',
        // ⭐ রাখা বিলের পিসের নম্বর ([[PosService::heldOn()]], নমুনা v2 অমিল ৩৬)
        'parked_serials',
        'to_counter_at',
        'to_counter_by',
        'manual_no',

        /*
         * ⭐ কাউন্টারের "খসড়া রাখুন" — পর্দাটা হুবহু, যাতে একই পর্দায় ফিরে
         * পাকা করা যায় (মালিকের নকশা, ২৬ সেপ্টেম্বর ২০২৬)। ⓘ `parked_at`
         * থেকে আলাদা: ওটা টিলের "ক্রেতা টাকা আনতে গেছেন"।
         */
        'counter_draft',
        // ⓘ সইয়ের অপেক্ষার বিক্রির পর্দা — কাউন্টারে কেবল দেখার জন্য ([[DirectSaleService::withdrawHeld()]])
        'counter_screen',
        // ⭐ কোন কাগজ থেকে কাউন্টারে এল (DO …) — খসড়া পাকা হলে উৎসটা "বিল হয়েছে" ([[CounterSaleSources::forInvoice()]])
        'counter_source', 'counter_source_id',

        'customer_id', 'warehouse_id', 'trx_date', 'due_on',
        'subtotal', 'discount', 'tax', 'rounding_amount', 'total', 'cost_of_goods',
        // ⭐ বিলে যোগ করা গাড়িভাড়া ("Prepaid & Add") — মোটের ভিতরে, খাতায় আলাদা আয় ([[StandardChart::FREIGHT_INCOME]])
        'freight_charge',

        /*
         * ⭐ বিলের ছাড় — সারির ছাড় (`discount`) থেকে আলাদা, ২৭ সেপ্টেম্বর ২০২৬।
         * ⓘ কাউন্টারের "ছাড়" ঘর; মোট থেকে বাদ যায় ([[SalesInvoiceService::replaceLines()]])।
         */
        'bill_discount',
        // ⭐ বিলের ছাড়ের কারণ — কাগজে ছাপা, অডিটে (নতুন কাউন্টার, ২৮ নভেম্বর ২০২৬)
        'discount_reason',
        // ⭐ ভ্যাটমুক্ত বিক্রির কারণ ও সনদ/পাসপোর্ট নম্বর ([[CounterVat::REASONS]], ১৮ ডিসেম্বর ২০২৬)
        'vat_exempt_reason', 'vat_exempt_ref',
        'status', 'narration', 'created_by',
        'cancelled_by', 'cancelled_at', 'cancel_reason',

        /*
         * ⭐ বিক্রির কৃতিত্ব যাঁর — দায়িত্বে থাকা বিক্রয়কর্মী, বিল যিনি কেটেছেন তিনি নন
         * (মালিক, ২৩ নভেম্বর ২০২৬; SAP "sales employee", D365 "sales responsible")।
         * ⓘ পাকা করার সময় একবার বসে ([[SalesResponsibility]]); `created_by` = "বিল করেছেন", আলাদা থাকে।
         */
        'sales_person_id',
        // ⭐ কাউন্টারের "বাসায় পৌঁছানো" (২০২৭_০৬_২২ মাইগ্রেশন)
        'fulfilment', 'delivery_address', 'delivery_phone',
    ];

    protected function casts(): array
    {
        return [
            'trx_date' => 'date',
            'due_on' => 'date',
            'cancelled_at' => 'datetime',
            'parked_at' => 'datetime',
            'parked_serials' => 'array',
            'to_counter_at' => 'datetime',
            'counter_draft' => 'array',
            'counter_screen' => 'array',
            'counter_source_id' => 'integer',
            'subtotal' => 'decimal:4',
            'discount' => 'decimal:4',
            'bill_discount' => 'decimal:4',
            'tax' => 'decimal:4',
            'rounding_amount' => 'decimal:4',
            'freight_charge' => 'decimal:4',
            'total' => 'decimal:4',
            'cost_of_goods' => 'decimal:4',
        ];
    }

    /** @return HasMany<SalesInvoiceLine, $this> */
    /** কোম্পানির বিলে যিনি মাল নিলেন ([[InvoiceBilledFor]], ১৮ ডিসেম্বর ২০২৬) */
    public function billedFor(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(InvoiceBilledFor::class, 'invoice_id');
    }

    /** ওষুধের বিলের ডাক্তার/রোগী ([[InvoiceRx]], ১৮ ডিসেম্বর ২০২৬) */
    /** ⭐ কাউন্টার বিলের বাড়তি কথা — কোথা থেকে, শোধের তারিখ, পাইকারি বিক্রি কি না ([[InvoiceExtra]]) */
    public function extra(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(InvoiceExtra::class, 'invoice_id');
    }

    public function rx(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(InvoiceRx::class, 'invoice_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SalesInvoiceLine::class)->orderBy('line_no');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<CollectionLine, $this> */
    public function collectionLines(): HasMany
    {
        return $this->hasMany(CollectionLine::class, 'sales_invoice_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * ⭐ দায়িত্বে থাকা বিক্রয়কর্মী — কৃতিত্ব এঁর (মালিক, ২৩ নভেম্বর ২০২৬)।
     *
     * @return BelongsTo<User, $this>
     */
    public function salesPerson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_person_id');
    }

    /**
     * এই বিলের বিপরীতে কত আদায় হয়েছে।
     *
     * জমা রাখা হয় না — আদায়ের লাইন থেকে গোনা হয়। জমা রাখলে একটা আদায়
     * বাতিল হলে দুই জায়গায় বদলাতে হত, আর একটা বাদ পড়ত।
     */
    public function collectedAmount(): string
    {
        /*
         * কেবল খাতায় বসা আদায়।
         *
         * আগে এখানে "বাতিল ছাড়া সব" গোনা হত, অর্থাৎ খসড়া আদায়ও। ফলে
         * কেউ একটা আদায় লিখে রেখে দিলেই বিলটা শোধ দেখাত — টাকা হাতে
         * আসার আগেই বিলটা তাগাদার তালিকা থেকে হারিয়ে যেত।
         *
         * ধরা পড়েছে ক্রয়ের আয়না বানাতে গিয়ে, ওখানে একই ভুলটা নকল
         * হওয়ার পর।
         */
        /*
         * তালিকা withCollected() দিয়ে এলে অঙ্কটা সারির সাথেই এসেছে —
         * আদায়ের পর্দায় ২০০টা বকেয়া বিলের জন্য ২০০টা যোগফল নয়, একটা।
         */
        $preloaded = $this->getAttribute('collected_total');

        if ($preloaded !== null) {
            // ⓘ withCollected() দুইটা অঙ্কই সারির সাথে আনে — আলাদা কোয়েরি নয়
            return bcadd(
                (string) ($preloaded ?: '0'),
                (string) ($this->getAttribute('voucher_total') ?? $this->paidByReceiptVouchers()),
                4,
            );
        }

        $collected = (string) $this->collectionLines()
            ->whereHas('collection', fn ($q) => $q->posted())
            ->sum('amount');

        return bcadd(bcadd($collected ?: '0', $this->clearedByCredits(), 4), $this->paidByReceiptVouchers(), 4);
    }

    /**
     * রসিদ ভাউচারে এই বিলের বিপরীতে যা এসেছে — খাতায় বসা অংশটুকু।
     *
     * ── ⭐ কেন লাগল, ১৯ সেপ্টেম্বর ২০২৬ ─────────────────────────────
     * মালিকের নকশা: কাউন্টারের ডিপোজিট হবে **হিসাবের আসল রসিদ ভাউচার**,
     * বিলের সাথে বাঁধা (`against_type = sales_invoice`)। ⚠️ কিন্তু বিল নিজের
     * বকেয়া গুনত কেবল বিক্রয়ের "আদায়" দিয়ে। ⛔ ফল: টাকা খাতায় বসত, গ্রাহকের
     * মোট হিসাব ঠিক থাকত — অথচ বিলটা "বকেয়া" দেখাত, তাগাদার তালিকায় থাকত,
     * আর গ্রাহকের ধারের সীমা ভরা দেখাত।
     *
     * ⓘ কেবল **রসিদ**, আর কেবল **খাতায় বসা** — খসড়া বা অনুমোদনের অপেক্ষায়
     * থাকা ভাউচার টাকা নয় (নিচের আদায়ের নিয়মের হুবহু একই কারণে)।
     * ⚠️ বিলের বিপরীতে লেখা পরিশোধ (ফেরত টাকা) এখানে বিয়োগ হয় না — ফেরত
     * বিক্রয়ের নিজের পথ আছে, আর এখানে মেশালে বকেয়া দুইবার বাড়ত।
     */
    /**
     * এই বিলের বিপরীতে যে রসিদগুলো কাটা হয়েছে — কাগজ ধরে।
     *
     * ── ⛔ মালিকের প্রশ্ন, ২১ সেপ্টেম্বর ২০২৬ ───────────────────────
     * *"INV-0004 ekta deposit diyechi ta haralo keno?"* — আর টাকাটা
     * হারায়নি: [[paidByReceiptVouchers()]] ওটা গুনেই রেখেছিল, বকেয়াও
     * ঠিক দেখাচ্ছিল (৭১৭.৬৫ − ৫৪৩ = ১৭৪.৬৫)।
     *
     * ⚠️ **হারিয়েছিল কাগজটা।** বিলের পাতায় রসিদের নম্বরটা কোথাও লেখা
     * ছিল না, তাই "টাকাটা কোন কাগজে গেল" প্রশ্নের উত্তর পর্দায় ছিল না।
     * ⓘ পাতাটা রসিদ দেখাত কেবল **সইয়ের অপেক্ষায়** থাকা জমার বেলায়;
     * নিশ্চিত হয়ে গেলে সে আর তালিকায় আসত না।
     *
     * ⭐ একটা সংখ্যা যোগ হয়েছে দেখা আর **কোন কাগজে** যোগ হয়েছে জানা
     * দুইটা আলাদা প্রশ্ন। দ্বিতীয়টার উত্তর ছাড়া কেউ মেলাতে পারেন না।
     *
     * ⓘ শর্তগুলো `paidByReceiptVouchers()`-এর হুবহু — তালিকা আর যোগফল
     * আলাদা হলে পাঠক দুইটা আলাদা সত্য পেতেন।
     */
    public function receiptVouchers(): HasMany
    {
        /*
         * ⭐ এক রসিদে বহু বিল (cb-ma-4, ২৫ অক্টোবর ২০২৬) — একক "বিপরীতে" আর বিলের সারি ([[VoucherAllocation]]) দুই পথের রসিদই।
         * ⓘ সম্পর্কটা কোম্পানি ধরে, তারপর দুই শর্তের যেকোনো একটা — বিলের পাতা একটা একটা করে খোলে (আগে থেকে টেনে আনা নয়)।
         */
        $type = static::drillSourceType();
        $id = $this->getKey();

        return $this->hasMany(Voucher::class, 'company_id', 'company_id')
            ->where('type', Voucher::RECEIPT)
            ->where(fn ($q) => $q->where(fn ($single) => $single->where('against_type', $type)->where('against_id', $id))
                ->orWhereHas('allocations', fn ($row) => $row->where('against_type', $type)->where('against_id', $id)))
            ->posted()
            ->orderBy('trx_date')
            ->orderBy('id');
    }

    /**
     * ⭐ খোলা ক্রেডিট (ক্রেডিট নোট, আগের আদায়ের অপ্রয়োগকৃত) যা এই বিলে বসেছে — দফা ৩ (মালিকের নকশা ১০০, ২১ অক্টোবর ২০২৬)।
     *
     * ⓘ কেবল পাকা আদায়ের প্রয়োগ ([[CollectionApplication]]); শর্ত [[scopeWithCollected()]]-এর হুবহু, যাতে বিলের পাতা, আদায়ের
     * পর্দা, বাকির দেয়াল ([[CreditExposure]]) আর হিসাবের খোলা বিল ([[SalesPartyOpenBills]]) একই বাকি বলে।
     */
    public function clearedByCredits(): string
    {
        return bcadd((string) (DB::table('sal_collection_applications as a')
            ->join('sal_collections as c', 'c.id', '=', 'a.collection_id')
            // ⛔ কাঁচা প্রশ্নে কোম্পানির নাম নিজে — বিলের নিজের কোম্পানি ([[EveryRawQueryNamesItsCompanyTest]])
            ->where('c.company_id', (int) $this->company_id)
            ->where('a.target_invoice_id', $this->getKey())
            ->whereNull('c.deleted_at')
            ->whereIn('c.status', DocumentStatus::POSTED)
            ->sum('a.amount') ?: '0'), $this->tradedAmount(), 4);
    }

    /**
     * ⭐ বদলে নেওয়া পুরনো ফোনের টাকা যা এই বিল শোধ করেছে ([[TradeIn]]; মালিক, ১১ ডিসেম্বর ২০২৬ — NEXUS-এর একই হিসাব)।
     *
     * ⓘ খাতায় বদলটা ক্রেতার পাওনায় ক্রেডিট, বিলটা ডেবিট — খোলা ক্রেডিটের প্রয়োগের মতোই, তাই একই ঘরে (`collected_total`)।
     *   ⛔ আলাদা না গুনলে খাতা বলত "শোধ", বিল বলত "বাকি" — আদায়ের পর্দা ফোনের টাকাটা আবার নিত।
     * ⓘ বাতিল বদল বাদ। শর্ত [[scopeWithCollected()]] আর [[primeDue()]]-এর হুবহু।
     */
    public function tradedAmount(): string
    {
        return bcadd((string) (DB::table('sal_trade_ins')
            ->where('company_id', (int) $this->company_id)
            ->where('sales_invoice_id', $this->getKey())
            ->where('status', TradeIn::SPENT)
            ->whereNull('deleted_at')
            ->sum('price') ?: '0'), '0', 4);
    }

    public function paidByReceiptVouchers(): string
    {
        $single = (string) (Voucher::query()
            ->where('type', Voucher::RECEIPT)
            ->where('against_type', static::drillSourceType())
            ->where('against_id', $this->getKey())
            ->posted()
            ->sum('amount') ?: '0');

        // ⭐ বহু বিলের রসিদ — এই বিলের সারিতে যতটা বসল, কেবল পাকা রসিদের ([[VoucherAllocation]]; cb-ma-4)
        $rows = (string) (VoucherAllocation::query()
            ->where('against_type', static::drillSourceType())
            ->where('against_id', $this->getKey())
            ->whereHas('voucher', fn ($v) => $v->where('type', Voucher::RECEIPT)->posted())
            ->sum('amount') ?: '0');

        return bcadd($single, $rows, 4);
    }

    /**
     * তালিকার জন্য আদায়ের যোগফল — বিলপ্রতি একটা নয়, পুরোটার জন্য একটা।
     *
     * শর্তগুলো উপরের collectedAmount()-এর হুবহু নকল, আর সেটা ইচ্ছাকৃত:
     * দুই জায়গায় দুই রকম হলে তালিকায় এক অঙ্ক আর একক পাতায় আরেক অঙ্ক
     * দেখা যেত — আর এই মডেলে ঠিক ওই ধরনের ভুল (খসড়া আদায় গোনা) একবার
     * ঘটেছে। একটা বদলালে অন্যটাও বদলাতে হবে।
     */
    /**
     * পাকা ফেরতে এই বিলের বিপরীতে যা জমা হয়েছে — [[dueAmount()]] এটুকু বাদ দেয়।
     *
     * ⓘ তালিকা withCollected() দিয়ে এলে অঙ্কটা সারির সাথেই এসেছে (`returned_total`)।
     */
    public function returnedAmount(): string
    {
        $preloaded = $this->getAttribute('returned_total');

        if ($preloaded !== null) {
            return bcadd((string) ($preloaded ?: '0'), '0', 4);
        }

        return SalesReturn::query()
            ->where('sales_invoice_id', $this->getKey())
            ->posted()
            ->pluck('total')
            ->reduce(fn (string $sum, $total) => bcadd($sum, (string) $total, 4), '0.0000');
    }

    public function scopeWithCollected(Builder $query, bool $auto = true): Builder
    {
        /*
         * ⭐ খোলা ক্রেডিটের প্রয়োগও আদায়ের যোগে — দফা ৩ ([[clearedByCredits()]]-এর হুবহু শর্ত)। ⓘ `collected_total` যে সব জায়গা
         * পড়ে (বাকির দেয়াল, রিপোর্ট, ড্যাশবোর্ড) সবাই একসাথে মানে, আলাদা করে কাউকে বদলাতে হয় না।
         */
        $in = implode(', ', array_fill(0, count(DocumentStatus::POSTED), '?'));
        $collected = CollectionLine::query()
            ->selectRaw('COALESCE(SUM(amount), 0) + (SELECT COALESCE(SUM(a.amount), 0) FROM sal_collection_applications a'
                .' JOIN sal_collections c ON c.id = a.collection_id'
                ." WHERE a.target_invoice_id = sal_invoices.id AND c.deleted_at IS NULL AND c.status IN ({$in}))"
                // ⭐ বদলে শোধ — [[tradedAmount()]]-এর হুবহু শর্ত
                .' + (SELECT COALESCE(SUM(t.price), 0) FROM sal_trade_ins t WHERE t.company_id = sal_invoices.company_id'
                .' AND t.sales_invoice_id = sal_invoices.id AND t.status = ? AND t.deleted_at IS NULL)', [...DocumentStatus::POSTED, TradeIn::SPENT])
            ->whereColumn('sal_collection_lines.sales_invoice_id', 'sal_invoices.id')
            ->whereHas('collection', fn ($q) => $q->posted());

        /*
         * ⭐ রসিদ ভাউচারও — [[paidByReceiptVouchers()]]-এর হুবহু শর্ত।
         * ⚠️ এখানে বাদ পড়লে আদায়ের পর্দার তালিকায় বিলটা পুরো বকেয়া দেখাত,
         * আর একক পাতায় শোধ — ঠিক যে দুই-অঙ্কের ভুলটা উপরের মন্তব্য বলে।
         */
        /*
         * ⭐ আর বহু বিলের রসিদের সারি — [[paidByReceiptVouchers()]]-এর হুবহু দ্বিতীয় অংশ, একই ঘরে (`voucher_total`), যাতে এই ঘর পড়া
         * প্রতিটা তালিকা আর রিপোর্ট (আদায়ের পর্দা, বকেয়ার রিপোর্ট, ড্যাশবোর্ড, নগদের পূর্বাভাস) নিজে থেকেই মেলে (cb-ma-4)।
         */
        $byVoucher = Voucher::query()
            ->selectRaw('COALESCE(SUM(amount), 0) + (SELECT COALESCE(SUM(a.amount), 0) FROM acc_voucher_allocations a'
                .' JOIN vouchers v ON v.id = a.voucher_id'
                .' WHERE a.against_type = ? AND a.against_id = sal_invoices.id AND v.type = ? AND v.status = ?)',
                [static::drillSourceType(), Voucher::RECEIPT, \App\Core\Support\DocumentStatus::CONFIRMED])
            ->where('type', Voucher::RECEIPT)
            ->where('against_type', static::drillSourceType())
            ->whereColumn('against_id', 'sal_invoices.id')
            ->posted();

        // sal_invoices.* না দিলে addSelect শুধু সাব-কোয়েরিটাই আনত
        return $query->addSelect([
            'sal_invoices.*',
            'collected_total' => $collected,
            'voucher_total' => $byVoucher,
            // ⓘ পাকা ফেরত — [[returnedAmount()]]-এর হুবহু শর্ত, যাতে তালিকা আর একক পাতা একই বাকি বলে
            'returned_total' => SalesReturn::query()
                ->selectRaw('COALESCE(SUM(total), 0)')
                ->whereColumn('sal_returns.sales_invoice_id', 'sal_invoices.id')
                ->posted(),
            // ⓘ বিলের বিপরীতে পাকা নোট, ক্রেডিট − ডেবিট — [[notedAmount()]]-এর হুবহু শর্ত
            'noted_total' => self::notesOnTheBill()
                ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'credit' THEN total ELSE -total END), 0)")
                ->whereColumn('acc_notes.company_id', 'sal_invoices.company_id')
                ->whereColumn('acc_notes.party_id', 'sal_invoices.customer_id')
                ->whereColumn('acc_notes.against_id', 'sal_invoices.id'),
            // ⓘ কমিশন দাবি — [[claimedAmount()]]-এর হুবহু শর্ত
            'claimed_total' => CommissionClaim::query()
                ->selectRaw('COALESCE(SUM(amount), 0)')
                ->whereColumn('sal_commission_claims.sales_invoice_id', 'sal_invoices.id')
                ->where('status', '!=', CommissionClaim::CANCELLED),
            // ⭐ খাতার জের ধরে আপনা থেকে শোধ ([[AutoDues]]; মালিক, ২৫ নভেম্বর ২০২৬)
            'auto_total' => $auto
                ? DB::table('sal_auto_dues')->selectRaw('COALESCE(SUM(settled), 0)')
                    ->whereColumn('sal_auto_dues.company_id', 'sal_invoices.company_id')->whereColumn('sal_auto_dues.sales_invoice_id', 'sal_invoices.id')
                : DB::raw('0'),
        ]);
    }

    /**
     * কাউন্টারের যে ডিপোজিটগুলো এই বিলের সাথে বাঁধা, অথচ এখনো খসড়া।
     *
     * ⓘ সরাসরি বিক্রয়ে ডিপোজিটে সই লাগলে বিক্রয়টা এভাবেই আটকে থাকে
     * ([[DirectSaleService::hold()]])। ⚠️ এক জায়গায় লেখা, কারণ চারটা
     * পথ একই প্রশ্ন করে — নিশ্চিত, সম্পাদনা, ছাপা আর বিলের পাতা।
     */
    public function heldCounterDeposits(): Builder
    {
        return Voucher::query()
            ->where('type', Voucher::RECEIPT)
            ->where('origin', Voucher::ORIGIN_COUNTER)
            ->where('against_type', static::drillSourceType())
            ->where('against_id', $this->getKey())
            ->draft();
    }

    /**
     * কাউন্টারের ডিপোজিটের সইয়ের অপেক্ষায় আটকে আছে কি — ১৯ সেপ্টেম্বর ২০২৬।
     *
     * ── মালিকের নিয়ম ───────────────────────────────────────────────────
     * *"Invoice খসড়া থাকবে, কোনো print option আসবে না যতক্ষণ approve হচ্ছে।
     * Deposit approve হলে bill print হবে।"*
     */
    public function isHeldAtCounter(): bool
    {
        return $this->status === 'draft' && $this->heldCounterDeposits()->exists();
    }

    /**
     * ⭐ কাগজটা এখনো পাকা হয়নি — মালিকের নির্দেশ, ২৫ সেপ্টেম্বর ২০২৬:
     * *"খসড়া print hobe na"*।
     *
     * ── ⛔ কেন [[isHeldAtCounter()]] দিয়ে চলত না ────────────────────
     * ওটা দুইটা শর্ত মেলায়: খসড়া **আর** সইয়ের অপেক্ষায় একটা জমা।
     * ⚠️ কিন্তু খসড়া হওয়ার এখন দুইটা পথ — সইয়ের অপেক্ষা, আর বিক্রেতার
     * নিজের "খসড়া রাখুন" বোতাম। ⛔ হাতে রাখা খসড়ায় কোনো জমাই নেই, তাই
     * পুরনো শর্তটা **মিথ্যা** হত আর বিলটা দিব্যি ছাপা হয়ে যেত।
     *
     * ⓘ পাহারাটা একটা **ঘটনা** ধরে লেখা ছিল, **অবস্থা** ধরে নয় — আর
     * নতুন একটা পথ ঐ ঘটনাটা ছাড়াই একই অবস্থায় পৌঁছায়। ⭐ তাই প্রশ্নটা
     * এখন যা হওয়ার কথা তাই: *কাগজটা পাকা কি না।*
     *
     * ⚠️ ছাপা কেন আটকাতেই হয়: কাউন্টারে ছাপা কাগজটাই গ্রাহকের হাতে
     * যায়। ⛔ খসড়ার ছাপা বিল দেখতে পাকা বিলের মতোই, অথচ তার পিছনে
     * কোনো চালান নেই, মাল গুদাম থেকে বেরোয়নি, আর খাতায় কিছুই বসেনি।
     */
    public function isNotFinalYet(): bool
    {
        return $this->status === 'draft';
    }

    /**
     * ⭐ কাউন্টারের একটা অসমাপ্ত বিক্রয় — কাগজ খসড়া, আর মাল এখনো
     * গুদামেই।
     *
     * ── ⛔ কেন এটা [[isHeldAtCounter()]] থেকে আলাদা ──────────────────
     * ওটা জিজ্ঞেস করে *"সইয়ের অপেক্ষায় একটা জমা আছে কি?"* ⚠️ কিন্তু
     * "খসড়া রাখুন" বোতামে বানানো কাগজে কোনো জমাই নেই, অথচ অবস্থাটা
     * হুবহু এক: বিল খসড়া, চালান খসড়া, মাল বেরোয়নি।
     *
     * ── ⛔ শর্তটা ভুল হলে কী হত ─────────────────────────────────────
     * ⚠️ সাধারণ "নিশ্চিত" দরজা দিয়ে গেলে **বিলটা খাতায় বসত অথচ চালান
     * খসড়াই থাকত** — অর্থাৎ কাগজে বিক্রি হয়ে গেছে, গুদামে মাল রয়ে
     * গেছে। ⓘ ঠিক এই বিপদটার কথাই [[SalesInvoiceService::confirm()]]-এ
     * ১৯ সেপ্টেম্বর লেখা হয়েছিল, কিন্তু শর্তটা তখন জমা ধরে বাঁধা হয়।
     *
     * ⓘ প্রশ্নটা চালানের কাছেই করা হয়, কারণ সে-ই জানে মাল বেরিয়েছে
     * কি না — বিল সেটা জানে না।
     */
    public function waitsAtTheCounter(): bool
    {
        if ($this->status !== 'draft') {
            return false;
        }

        $this->loadMissing('lines.challanLine.challan');

        return $this->lines->contains(
            fn ($line) => $line->challanLine?->challan?->status === 'draft',
        );
    }

    /**
     * ⭐ A page of bills learns its money figures in seven queries, not seven per bill (speed work, 23 Nov 2026).
     *
     * ⓘ Live /sales/invoices, owner: each row's action menu asked [[dueAmount()]], and every bill ran seven sums —
     * 350 queries on a 50-row page. ⛔ The figures cannot change: each query below is the per-bill query of the same
     * method — the same model, the same global scopes, the same conditions — with `whereIn` and `GROUP BY` in place of
     * one bill's id, and the sums are added in PHP the way the per-bill methods add them. The answers are then set on
     * each bill exactly where [[scopeWithCollected()]] puts them (`collected_total`, `voucher_total`, …), which the
     * money methods already read first.
     *
     *   collected_total = posted collection lines ([[collectedAmount()]]) + open credits applied ([[clearedByCredits()]])
     *   voucher_total   = posted receipt vouchers against the bill + their per-bill rows ([[paidByReceiptVouchers()]])
     *   returned_total  = posted returns ([[returnedAmount()]]) · claimed_total ([[claimedAmount()]]) · noted_total ([[notedAmount()]])
     *
     * @param  iterable<int, self>  $invoices
     */
    public static function primeDue(iterable $invoices): void
    {
        $bills = collect($invoices)->filter(fn ($bill) => $bill instanceof self && $bill->getKey() !== null)
            // ⓘ a bill that already carries the figures (withCollected) keeps them
            ->reject(fn (self $bill) => $bill->getAttribute('collected_total') !== null)
            ->keyBy(fn (self $bill) => (int) $bill->getKey());

        if ($bills->isEmpty()) {
            return;
        }

        $ids = $bills->keys()->all();
        $type = static::drillSourceType();
        $sums = fn ($rows) => collect($rows)->mapWithKeys(fn ($row) => [(int) $row->id => (string) ($row->s ?? '0')]);

        $lines = $sums(CollectionLine::query()
            ->whereIn('sal_collection_lines.sales_invoice_id', $ids)
            ->whereNotNull('sal_collection_lines.sales_invoice_id')
            ->whereHas('collection', fn ($q) => $q->posted())
            ->groupBy('sal_collection_lines.sales_invoice_id')
            ->selectRaw('sal_collection_lines.sales_invoice_id as id, SUM(amount) as s')
            ->get());

        $credits = collect();

        // ⛔ preserveKeys — চাবিই বিলের id; না রাখলে চাবি ০, ১, ২… হয়ে যেত, আর খোলা ক্রেডিট আর বদলে শোধ কোনো বিলেই বসত না
        //   (ভারী তালিকার পথে বাকি বেশি দেখাত; Mac run exch3, ১২ ডিসেম্বর ২০২৬)
        foreach ($bills->groupBy(fn (self $bill) => (int) $bill->company_id, true) as $companyId => $ofCompany) {
            $credits = $credits->union($sums(DB::table('sal_collection_applications as a')
                ->join('sal_collections as c', 'c.id', '=', 'a.collection_id')
                ->where('c.company_id', (int) $companyId)
                ->whereIn('a.target_invoice_id', $ofCompany->keys()->all())
                ->whereNull('c.deleted_at')
                ->whereIn('c.status', DocumentStatus::POSTED)
                ->groupBy('a.target_invoice_id')
                ->selectRaw('a.target_invoice_id as id, SUM(a.amount) as s')
                ->get()));

            // ⭐ বদলে শোধ — [[tradedAmount()]]-এর হুবহু শর্ত; একই বিলে খোলা ক্রেডিটও থাকলে যোগ হয়
            foreach ($sums(DB::table('sal_trade_ins')
                ->where('company_id', (int) $companyId)
                ->whereIn('sales_invoice_id', $ofCompany->keys()->all())
                ->where('status', TradeIn::SPENT)
                ->whereNull('deleted_at')
                ->groupBy('sales_invoice_id')
                ->selectRaw('sales_invoice_id as id, SUM(price) as s')
                ->get()) as $id => $traded) {
                $credits[$id] = bcadd((string) ($credits[$id] ?? '0'), $traded, 4);
            }
        }

        $single = $sums(Voucher::query()
            ->where('type', Voucher::RECEIPT)
            ->where('against_type', $type)
            ->whereIn('against_id', $ids)
            ->posted()
            ->groupBy('against_id')
            ->selectRaw('against_id as id, SUM(amount) as s')
            ->get());

        $rows = $sums(VoucherAllocation::query()
            ->where('against_type', $type)
            ->whereIn('against_id', $ids)
            ->whereHas('voucher', fn ($v) => $v->where('type', Voucher::RECEIPT)->posted())
            ->groupBy('against_id')
            ->selectRaw('against_id as id, SUM(amount) as s')
            ->get());

        $returns = SalesReturn::query()
            ->whereIn('sales_invoice_id', $ids)
            ->posted()
            ->get(['sales_invoice_id', 'total'])
            ->groupBy(fn ($return) => (int) $return->sales_invoice_id);

        $claims = $sums(CommissionClaim::query()
            ->whereIn('sales_invoice_id', $ids)
            ->where('status', '!=', CommissionClaim::CANCELLED)
            ->groupBy('sales_invoice_id')
            ->selectRaw('sales_invoice_id as id, SUM(amount) as s')
            ->get());

        $notes = self::notesOnTheBill()
            ->whereIn('against_id', $ids)
            ->get(['company_id', 'party_id', 'against_id', 'direction', 'total'])
            ->groupBy(fn ($note) => (int) $note->against_id);

        $autos = DB::table('sal_auto_dues')->whereIn('company_id', $bills->pluck('company_id')->unique()->all())
            ->whereIn('sales_invoice_id', $ids)->pluck('settled', 'sales_invoice_id');

        foreach ($bills as $id => $bill) {
            $collected = bcadd((string) ($lines[$id] ?? '0') ?: '0', bcadd((string) ($credits[$id] ?? '0') ?: '0', '0', 4), 4);
            $vouchers = bcadd((string) ($single[$id] ?? '0') ?: '0', (string) ($rows[$id] ?? '0') ?: '0', 4);
            $returned = ($returns[$id] ?? collect())
                ->reduce(fn (string $sum, $return) => bcadd($sum, (string) $return->total, 4), '0.0000');
            $claimed = bcadd((string) ($claims[$id] ?? '0') ?: '0', '0', 4);
            $noted = ($notes[$id] ?? collect())
                ->filter(fn ($note) => (int) $note->company_id === (int) $bill->company_id
                    && (int) $note->party_id === (int) $bill->customer_id)
                ->reduce(fn (string $sum, $n) => $n->direction === \App\Modules\Accounts\Models\Note::CREDIT
                    ? bcadd($sum, (string) $n->total, 4) : bcsub($sum, (string) $n->total, 4), '0.0000');

            $figures = [
                'collected_total' => $collected,
                'voucher_total' => $vouchers,
                'returned_total' => $returned,
                'claimed_total' => $claimed,
                'noted_total' => $noted,
                'auto_total' => (string) ($autos[$id] ?? '0.0000'),
            ];

            foreach ($figures as $name => $value) {
                $bill->setAttribute($name, $value);
            }

            // ⓘ figures, not columns — never "changed", so a later save() never tries to write them
            $bill->syncOriginalAttributes(array_keys($figures));
        }
    }

    /** ⭐ বাকি — বিলে বাঁধা টাকা, ফেরত, দাবি, নোট, আর খাতার জের ধরে আপনা থেকে শোধ বাদে ([[AutoDues]]) */
    public function dueAmount(): string
    {
        $due = bcsub($this->ownDue(), $this->autoSettled(), 4);

        return bccomp($due, '0', 4) > 0 ? $due : '0.0000';
    }

    /** খাতার জের ধরে আপনা থেকে যতটা শোধ — তালিকা withCollected() দিয়ে এলে সারির সাথেই */
    public function autoSettled(): string
    {
        $preloaded = $this->getAttribute('auto_total');

        return bcadd((string) ($preloaded ?? DB::table('sal_auto_dues')->where('company_id', (int) $this->company_id)
            ->where('sales_invoice_id', $this->getKey())->sum('settled') ?: '0'), '0', 4);
    }

    /** বিলের নিজের কাগজ ধরে বাকি — অটো ভাগ ছাড়া ([[AutoDues]] এটা থেকেই ভাগ করে) */
    public function ownDue(): string
    {
        /*
         * ⛔ পাকা ফেরতও বাকি কমায় — গভীর অডিট, ২৯ সেপ্টেম্বর ২০২৬। আগে বাকি = মোট − আদায়; ফেরত খাতায়
         * পাওনা কমাত, অথচ বিলের বাকি থেকে বাদ যেত না — আদায়ের পর্দা ফেরত যাওয়া অংশও আবার নিত।
         */
        $due = bcsub(bcsub((string) $this->total, $this->collectedAmount(), 4), $this->returnedAmount(), 4);
        $due = bcsub($due, $this->claimedAmount(), 4);
        // ⭐ বিলের বিপরীতে পাকা নোট — ক্রেডিট কমায়, ডেবিট বাড়ায় (মিল-তালিকা দফা ৩৫, fe ২৫ অক্টোবর ২০২৬; [[notedAmount()]])
        $due = bcsub($due, $this->notedAmount(), 4);

        return bccomp($due, '0', 4) > 0 ? $due : '0.0000';
    }

    /**
     * ⛔ এই বিলের কমিশন দাবি — গ্রাহকের পাওনায় জমা বসায়, তাই বিলের বাকিও কমায় (Sales অডিট, ১০ অক্টোবর ২০২৬)।
     *
     * ⚠️ আগে খাতায় পাওনা কমত ([[CommissionClaimService::create()]]), অথচ বিলের বাকি পুরোটাই থাকত — আদায়ের পর্দা
     * দাবির টাকাও আবার নিত। ⓘ বাতিল দাবি বাদ (দাখিলা উল্টানো); মানা বা না-মানা দাবি থাকে — দুইটাতেই গ্রাহকের
     * জমাটা থেকে যায়। ⓘ তালিকা withCollected() দিয়ে এলে অঙ্কটা সারির সাথেই (`claimed_total`)।
     */
    /**
     * ⭐ বিলের বিপরীতে পাকা নোটের নিট — ক্রেডিট (ফেরত ছাড়া দাম কমানো, কুপনের ছাড়) বাকি কমায়, ডেবিট বাড়ায় (মিল-তালিকা দফা ৩৫;
     * fe, ২৫ অক্টোবর ২০২৬)।
     *
     * ⛔ আগে নোট খাতায় পাওনা কমাত ([[NoteService::confirm()]]), অথচ বিলের বাকি থেকে বাদ যেত না — ৳10,000-এর বিলে ৳2,000-এর
     * ক্রেডিট নোটের পরে খাতা বলত 8,000, বিল, আদায়ের পর্দা আর ঋণ নিয়ন্ত্রণ বলত 10,000: রসিদে টাকা দুবার নেওয়ার দরজা।
     * ⓘ ফেরত নোট বানায় না (নিজের পথে [[returnedAmount()]]), তাই দুবার কাটা হয় না।
     * ⛔ বিল চেনা হয় বাঁধন দিয়ে (`against_type` + `against_id`, কোম্পানি আর গ্রাহকসহ), লেখা নম্বর দিয়ে নয় — লাইভে UB-র ২১টা পুরনো
     * নোটের `against_no`-তে মুক্ত লেখা ("Damage Bill"), বাঁধন খালি; সেগুলো বিল ছাড়া নোট (fe, ২৫ অক্টোবর ২০২৬)।
     */
    public function notedAmount(): string
    {
        $preloaded = $this->getAttribute('noted_total');

        if ($preloaded !== null) {
            return bcadd((string) ($preloaded ?: '0'), '0', 4);
        }

        return self::notesOnTheBill()
            ->where('company_id', $this->company_id)
            ->where('party_id', $this->customer_id)
            ->where('against_id', $this->getKey())
            ->get(['direction', 'total'])
            ->reduce(fn (string $sum, $n) => $n->direction === \App\Modules\Accounts\Models\Note::CREDIT
                ? bcadd($sum, (string) $n->total, 4) : bcsub($sum, (string) $n->total, 4), '0.0000');
    }

    /** পাকা গ্রাহক-নোট — দেয়াল ছাড়া (বাকি গ্রাহকের, শাখার নয়); কোম্পানি ডাকনেওয়ালা নিজে মেলায় */
    private static function notesOnTheBill(): Builder
    {
        return \App\Modules\Accounts\Models\Note::query()->withoutGlobalScopes()
            ->where('party_type', 'customer')
            ->where('against_type', 'sales_invoice')
            ->whereIn('status', \App\Core\Support\DocumentStatus::POSTED);
    }

    /**
     * ⭐ বাকির SQL — [[dueAmount()]]-এর হুবহু সূত্র, [[scopeWithCollected()]]-এর কলাম দিয়ে। ⛔ আগে সাতটা জায়গায় নিজের হাতে লেখা ছিল;
     * নোট যোগ হলে একটা বাদ পড়লে সেই পর্দা আবার দুই কথা বলত। এখন সবাই এটা ডাকে।
     */
    public static function dueSql(string $alias): string
    {
        return "({$alias}.total - {$alias}.collected_total - {$alias}.voucher_total - {$alias}.returned_total - {$alias}.claimed_total - {$alias}.noted_total - {$alias}.auto_total)";
    }

    public function claimedAmount(): string
    {
        $preloaded = $this->getAttribute('claimed_total');

        if ($preloaded !== null) {
            return bcadd((string) ($preloaded ?: '0'), '0', 4);
        }

        return bcadd((string) (CommissionClaim::query()
            ->where('sales_invoice_id', $this->getKey())
            ->where('status', '!=', CommissionClaim::CANCELLED)
            ->sum('amount') ?: '0'), '0', 4);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('document_no', 'like', "%{$term}%")
                // ⭐ বিক্রির নম্বরেও (S-0154) — নতুন কাগজের নিজের নম্বর INV-/CHA-/GP-0154, বিক্রিরটা `sale_no`-তে (৬ অক্টোবর ২০২৬)
                ->orWhere('sale_no', 'like', "%{$term}%")
                ->orWhereHas('customer', fn (Builder $c) => $c->scopes(['search' => [$term]]));
        });
    }

    public static function drillSourceType(): string
    {
        return 'sales_invoice';
    }

    /** সইকারীর পাতায় — পণ্য, পরিমাণ, ফ্রি, দর, টাকা ([[SalesSigningSheet]])। */
    public function signingSheet(): array
    {
        return SalesSigningSheet::ofInvoice($this);
    }

    public function drillDocumentNo(): string
    {
        return $this->document_no;
    }

    public function drillLabel(): string
    {
        return $this->customer?->name() ?? $this->document_no;
    }

    public function drillRoute(): array
    {
        return ['sales.invoice.show', ['invoice' => $this->id]];
    }

    /**
     * ⭐ গ২ — কোন ভাউচার এই কাগজটা মেটাতে পারে ([[SettlementTerms]], Accounts-Finance অডিট, ৪ অক্টোবর ২০২৬)।
     *
     * ⛔ আগে লুকানো "বিপরীতে" ঘরে যা লেখা হত তা-ই মানা হত — অঙ্ক, পক্ষ, ধরন, অবস্থা কিছুই দেখা হত না।
     */
    public function settlementTerms(): array
    {
        // ⓘ আংশিক আদায় চলে — অঙ্কটা সর্বোচ্চ; আর পক্ষ বাধ্যতামূলক: পক্ষহীন রসিদ বিলের বাকি কমাত, গ্রাহকের খাতা নয়
        return [
            'voucher_type' => 'receipt',
            'amount' => $this->dueAmount(),
            'up_to' => true,
            'party_type' => 'customer',
            'party_id' => (int) $this->customer_id,
            'party_required' => true,
            'open' => $this->status === \App\Core\Support\DocumentStatus::CONFIRMED && bccomp($this->dueAmount(), '0', 4) > 0,
        ];
    }

    /**
     * ⭐ নোটের বিপরীতের বিল — বিক্রয় পরিকল্পনা §৬, ৬ অক্টোবর ২০২৬ ([[\App\Core\Contracts\NoteTarget]])।
     * ⓘ কেবল গ্রাহকের, এই গ্রাহকের, পাকা (নিশ্চিত বা বন্ধ) বিল; বাতিল বা খসড়া নয়।
     */
    public static function noteTargetFor(string $number, string $partyType, int $partyId): ?self
    {
        if ($partyType !== 'customer' || trim($number) === '') {
            return null;
        }

        return self::query()
            ->where('document_no', trim($number))
            ->where('customer_id', $partyId)
            ->whereIn('status', \App\Core\Support\DocumentStatus::POSTED)
            ->first();
    }

    public function noteTargetType(): string
    {
        return 'sales_invoice';
    }

    public function noteTargetNumber(): string
    {
        return (string) $this->document_no;
    }

    /** ⓘ বিলের মোট − ফেরত (বাতিল নয়) − আগের পাকা ক্রেডিট নোট */
    public function noteCreditRoom(?int $exceptNoteId = null): string
    {
        $returned = (string) SalesReturn::query()->where('sales_invoice_id', $this->id)
            ->where('status', '<>', \App\Core\Support\DocumentStatus::CANCELLED)->sum('total');

        $credited = (string) \App\Modules\Accounts\Models\Note::query()
            ->where('direction', \App\Modules\Accounts\Models\Note::CREDIT)
            ->where('party_type', 'customer')->where('party_id', $this->customer_id)
            ->where('against_no', $this->document_no)
            // ⓘ কেবল পাকা ক্রেডিট — খসড়া জায়গা আটকায় না; পাকা করার সময় আবার মাপা হয় ([[NoteService::confirm()]])
            ->whereIn('status', \App\Core\Support\DocumentStatus::POSTED)
            ->when($exceptNoteId !== null, fn ($q) => $q->whereKeyNot($exceptNoteId))
            ->sum('total');

        $room = bcsub(bcsub((string) $this->total, $returned, 4), $credited, 4);

        return bccomp($room, '0', 4) > 0 ? $room : '0.0000';
    }

    /** ⓘ ভ্যাট ÷ ভ্যাট-যোগ্য অংশ (মোট − ভ্যাট − গাড়িভাড়া − গোল করা) */
    public function noteTaxRate(): string
    {
        $base = bcsub(bcsub(bcsub((string) $this->total, (string) $this->tax, 4), (string) ($this->freight_charge ?? '0'), 4), (string) ($this->rounding_amount ?? '0'), 4);

        return bccomp($base, '0', 4) > 0 && bccomp((string) $this->tax, '0', 4) > 0 ? bcdiv((string) $this->tax, $base, 6) : '0';
    }
    /**
     * ⭐ বিলের সারি নোটের জন্য — "⇣ মূল বিল থেকে আনুন" (মালিকের নকশা v5, ২৩ নভেম্বর ২০২৬; [[\App\Core\Contracts\NoteTargetLines]])।
     *
     * ⓘ দর এককপ্রতি নিট, ভ্যাট বাদে — বিলের ছাড় আর গোলের ভাগ বাদ দিয়ে, ফেরত যেভাবে মাপে ঠিক সেভাবে
     * ([[SalesReturnService::shareOfTheBill()]]); তাই নোটের "মাল ফেরত" সারি আর তার বিক্রয় ফেরত একই অঙ্ক বলে।
     */
    public function noteTargetLines(): array
    {
        $share = app(\App\Modules\Sales\Services\SalesReturnService::class);
        $bn = app()->getLocale() === 'bn';

        $all = $this->lines()->with(['product.unit', 'invoice'])->get();

        // ⓘ বিলের সারি ধরে পাকা বিক্রয় ফেরত — নোটের পরিমাণের সীমা এটুকু বাদ দেয় (একই মাল দুবার ফেরত নয়)
        $returned = SalesReturnLine::query()
            ->whereIn('sales_invoice_line_id', $all->pluck('id'))
            ->whereHas('return', fn ($q) => $q->withoutGlobalScopes()->whereIn('status', \App\Core\Support\DocumentStatus::POSTED))
            ->groupBy('sales_invoice_line_id')
            ->selectRaw('sales_invoice_line_id, COALESCE(SUM(qty), 0) as returned')
            ->pluck('returned', 'sales_invoice_line_id');

        return $all
            ->filter(fn (SalesInvoiceLine $l) => bccomp((string) $l->qty, '0', 4) > 0 && $l->product !== null)
            ->map(function (SalesInvoiceLine $l) use ($share, $bn, $returned) {
                $qty = (string) $l->qty;
                [$net, $tax] = $share->shareOfTheBill($l, $qty);
                $unit = $l->product->unit;

                return [
                    'line_id' => (int) $l->id,
                    'product_id' => (int) $l->product_id,
                    'name' => $l->product->name(),
                    'unit' => (string) ($unit === null ? '' : ($bn && filled($unit->name_bn) ? $unit->name_bn : $unit->name_en)),
                    'qty' => bcadd($qty, '0', 4),
                    'rate' => bcdiv($net, $qty, 4),
                    'vat_rate' => bccomp($net, '0', 4) > 0 ? bcadd(bcdiv(bcmul($tax, '100', 8), $net, 6), '0.005', 2) : '0.00',
                    'in_stock' => null,
                    'returned' => bcadd((string) ($returned[$l->id] ?? '0'), '0', 4),
                ];
            })->values()->all();
    }

    public function noteTargetIssuedAt(): ?\DateTimeInterface
    {
        return $this->created_at;
    }

    /**
     * ⭐ ক্রেডিট নোটের "মাল ফেরত এসেছে" সারি — বিক্রয় ফেরত (SR), এই বিলে বাঁধা, এখনই পাকা ([[\App\Core\Contracts\ReturnsGoodsForNotes]])।
     *
     * ⓘ ফেরতের কারণ বিক্রয় ফেরতের প্রথম চালু কারণ (টীকা লাগে না এমনটা আগে), টীকায় নোটের নম্বর আর বিবরণ। নোটের সই এই ফেরতেরও সই।
     * ⛔ ফেরতই মাল তাকে তোলে আর টাকা খাতায় তোলে (Dr ৪১১০ · Dr ২১২০ / Cr ১১১০; মজুদ Dr ১১২০ / Cr ৫১০০) — নোট ঐ সারি আবার তোলে না।
     */
    public function noteReturnGoods(array $lines, string $date, string $narration, string $noteNo, bool $approved = false): array
    {
        $service = app(\App\Modules\Sales\Services\SalesReturnService::class);
        $reason = \App\Modules\MasterData\Models\ReasonCode::query()
            ->inContext(\App\Modules\MasterData\Models\ReasonCode::SALES_RETURN)
            ->active()
            ->orderBy('needs_note')
            ->orderBy('id')
            ->first();
        $note = trim($noteNo.' — '.$narration, ' —');

        $return = $service->create([
            'customer_id' => $this->customer_id,
            'warehouse_id' => $this->warehouse_id,
            'sales_invoice_id' => $this->id,
            'trx_date' => $date,
            'reason_code_id' => $reason?->id,
            'reason_note' => $note,
            'narration' => $note,
        ], array_map(fn (array $l) => [
            'product_id' => (int) $l['product_id'],
            'qty' => (string) $l['qty'],
            'sales_invoice_line_id' => (int) $l['line_id'],
            'reason_code_id' => $reason?->id,
            'reason_note' => $note,
        ], $lines));

        $return = $service->confirm($return, approvedUpstream: $approved);

        return [
            'type' => SalesReturn::drillSourceType(),
            'id' => (int) $return->id,
            'no' => (string) $return->document_no,
            'lines' => $return->lines->map(fn ($rl) => [
                'line_id' => (int) $rl->sales_invoice_line_id,
                'amount' => (string) $rl->amount,
                'tax' => (string) $rl->tax,
            ])->values()->all(),
        ];
    }

    /** নোট বাতিল — তার বিক্রয় ফেরতও বাতিল; আগেই বাতিল হলে কিছু নয় */
    public static function noteCancelReturn(string $type, int $id, string $reason): void
    {
        if ($type !== SalesReturn::drillSourceType()) {
            return;
        }

        $return = SalesReturn::acrossBranches()->whereKey($id)->first();

        if ($return === null || $return->status === \App\Core\Support\DocumentStatus::CANCELLED) {
            return;
        }

        app(\App\Modules\Sales\Services\SalesReturnService::class)->cancel($return, $reason);
    }

    /**
     * ⭐ তালিকার মোট ([[ListSummary]]) — counted কেবল [[DocumentStatus::POSTED]]; খসড়া আর বাতিল নিজের দলে
     * (বিলের তালিকা; তালিকার মোটের চুক্তি v6; excuse কাটা, ২০ ডিসেম্বর ২০২৬)।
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
