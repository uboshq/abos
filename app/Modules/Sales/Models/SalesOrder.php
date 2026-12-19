<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasDocumentStatus;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\OpensInReach;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\Drillable;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Support\SalesOrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * বিক্রয় আদেশ — গ্রাহক কী চেয়েছেন।
 *
 * নিশ্চিত হলে মালটা অর্ডারে ধরা পড়ে (Reserved): তাকেই থাকে, শুধু আর বেচা
 * যায় না। না ধরলে একই শেষ কার্টনটা দুইজনকে বেচা হত, আর ভুলটা ধরা পড়ত মাল
 * দিতে গিয়ে — ক্রেতার সামনে।
 *
 * @property \Illuminate\Support\Carbon $trx_date
 * @property \Illuminate\Support\Carbon|null $deliver_on
 *
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 * @property \Illuminate\Support\Carbon|null $submitted_at
 * @property \Illuminate\Support\Carbon|null $approved_at
 * @property \Illuminate\Support\Carbon|null $credit_held_at
 * @property \Illuminate\Support\Carbon|null $credit_checked_at
 * @property \Illuminate\Support\Carbon|null $depot_check_at
 * @property \Illuminate\Support\Carbon|null $closed_at
 */
class SalesOrder extends Model implements \App\Core\Contracts\SummarisesItsList, \App\Modules\Sales\Contracts\CounterSaleSource, Drillable
{
    // ⭐ বিজ্ঞপ্তিতে "নাম · পয়েন্ট" ([[NamesItsCustomerInNotices]])
    use \App\Modules\Sales\Models\Concerns\NamesItsCustomerInNotices;
    // ⭐ কাউন্টারের উৎস, চাবি `so` — অংশে অংশে (নকশা "DO বিক্রয় আদেশে মেশানো", ধাপ ৬; [[OpensAtTheCounter]])
    use \App\Modules\Sales\Models\Concerns\OpensAtTheCounter;
    use BelongsToCompany;
    use \App\Modules\Sales\Models\Concerns\CarriesTheSalesChannel;
    use HasDocumentStatus;
    use HasPublicId;
    use IsAudited;
    // ⭐ বিক্রয়কর্মী কেবল নিজের বাঁধা ডিলারের কাগজ দেখেন — ⛔১৬, ২ অক্টোবর ২০২৬ ([[DealerScope]])
    use \App\Core\Concerns\ScopedToUserDealers;
    use OpensInReach; // ⭐ নোটিফিকেশন/সইয়ের লিংক নাগাল ধরে খোলে, মাথায় বাছা শাখা ধরে নয় (মালিক: "নোটিফিকেশনে ক্লিক করলে দেখা যায় না", ২৪ অক্টোবর ২০২৬)
    use ScopedToUserBranch;
    use SoftDeletes;

    protected $table = 'sal_orders';

    /** স্টকের চলাচলে যে উৎস বসে। */
    public const STOCK_SOURCE = 'sales_order';

    protected $fillable = [
        'company_id', 'branch_id', 'financial_year_id', 'document_no',
        'customer_id', 'source', 'warehouse_id', 'trx_date', 'deliver_on',
        'subtotal', 'discount', 'tax', 'total',
        'status', 'narration', 'created_by', 'created_by_customer_id',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
        // ⭐ DO বিক্রয় আদেশে মেশানো, ধাপ ১ — নকশার §১.৩ (মালিক, ৪ অক্টোবর ২০২৬; [[SalesOrderStatus]])
        'submitted_at', 'approved_at',
        'credit_short', 'credit_held_at', 'credit_checked_at', 'credit_warnings',
        'depot_check_at', 'depot_check_by',
        'delivery_status', 'billing_status',
        'closed_at', 'closed_by', 'close_reason',
        'hold_mode',
    ];

    protected function casts(): array
    {
        return [
            'trx_date' => 'date',
            'deliver_on' => 'date',
            'cancelled_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'credit_short' => 'decimal:4',
            'credit_held_at' => 'datetime',
            'credit_checked_at' => 'datetime',
            'credit_warnings' => 'array',
            'depot_check_at' => 'datetime',
            'closed_at' => 'datetime',
            'subtotal' => 'decimal:4',
            'discount' => 'decimal:4',
            'tax' => 'decimal:4',
            'total' => 'decimal:4',
        ];
    }

    /** @return HasMany<SalesOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class)->orderBy('line_no');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * ⓘ যে উদ্ধৃতি থেকে এই আদেশ এসেছে — না এলে নাল ([[SalesQuotationService::convert()]])
     *
     * @return BelongsTo<SalesQuotation, $this>
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(SalesQuotation::class, 'sales_quotation_id');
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

    /** @return HasMany<DeliveryChallan, $this> */
    public function challans(): HasMany
    {
        return $this->hasMany(DeliveryChallan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * ⓘ কে আদেশটা বন্ধ করলেন — পাতায় নাম ([[SalesOrderService::close()]])
     *
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * ⓘ ধারার ছাপ আর অগ্রগতি কাগজের লেখা নয় — সইয়ের ছাপে ([[DocumentFingerprint]]) গোনা হয় না।
     *
     * ⚠️ গুনলে জমা, সীমার যাচাই বা একটা চালানই কাগজ "বদলেছে" বলত, আর সই পাওয়া আদেশ আবার সই চাইত।
     *
     * @return list<string>
     */
    public function fingerprintIgnores(): array
    {
        return [
            'submitted_at', 'approved_at',
            'credit_short', 'credit_held_at', 'credit_checked_at', 'credit_warnings',
            'depot_check_at', 'depot_check_by',
            'delivery_status', 'billing_status',
            'closed_at', 'closed_by', 'close_reason',
            'hold_mode',
        ];
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', DocumentStatus::CONFIRMED);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('document_no', 'like', "%{$term}%")
                ->orWhere('narration', 'like', "%{$term}%")
                ->orWhereHas('customer', fn (Builder $c) => $c->scopes(['search' => [$term]]));
        });
    }

    public static function drillSourceType(): string
    {
        return 'sales_order';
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
        return ['sales.order.show', ['order' => $this->id]];
    }

    /**
     * ⭐ তালিকার মোট ([[ListSummary]]) — counted কেবল [[DocumentStatus::POSTED]]; জমা থেকে বাকির আটক পর্যন্ত অপেক্ষায়,
     * খসড়া, ফেরত আর বাতিল নিজের দলে (তালিকার মোটের চুক্তি v6; excuse কাটা, ২০ ডিসেম্বর ২০২৬)।
     */
    public static function listSummary(): \App\Core\Support\SummaryShape
    {
        return new \App\Core\Support\SummaryShape(self::class, 'total', [
            ...array_fill_keys(DocumentStatus::POSTED, \App\Core\Support\ListSummary::COUNTED),
            SalesOrderStatus::DRAFT => \App\Core\Support\ListSummary::DRAFT,
            SalesOrderStatus::SUBMITTED => \App\Core\Support\ListSummary::PENDING,
            SalesOrderStatus::AWAITING_APPROVAL => \App\Core\Support\ListSummary::PENDING,
            SalesOrderStatus::APPROVED => \App\Core\Support\ListSummary::PENDING,
            SalesOrderStatus::CREDIT_HELD => \App\Core\Support\ListSummary::PENDING,
            SalesOrderStatus::REJECTED => \App\Core\Support\ListSummary::REJECTED,
            SalesOrderStatus::CANCELLED => \App\Core\Support\ListSummary::CANCELLED,
        ]);
    }
}
