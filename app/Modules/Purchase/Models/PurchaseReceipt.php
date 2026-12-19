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
use App\Models\Branch;
use App\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * মাল বুঝে নেওয়া — কী সত্যিই এসেছে।
 *
 * এই ডকুমেন্টটাই স্টক বাড়ায়, আর এটাই দায় জন্মায়। দুইটা একই ট্রানজেকশনে
 * বসে (প্ল্যান WP-0.3): ইভেন্টে করলে একটা বসে অন্যটা ব্যর্থ হতে পারত, আর
 * তখন গুদামে মাল থাকত অথচ খাতায় থাকত না — কোনো ভুল বার্তা ছাড়াই।
 *
 * দায়টা এখনো সরবরাহকারীর নামে নয়, ২১৬০ "প্রাপ্ত মাল, বিল আসেনি"-তে বসে।
 * বিল এলে সেখান থেকে সরে সরবরাহকারীর নামে যায়। কারণটা ধ্রুবকের মন্তব্যে।
 *
 * @property \Illuminate\Support\Carbon $trx_date
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 */
class PurchaseReceipt extends Model implements Drillable, \App\Core\Contracts\SummarisesItsList
{
    use BelongsToCompany;
    use HasDocumentStatus;
    use HasPublicId;
    use IsAudited;
    use \App\Core\Concerns\NamesItsPartyInNotices; // ⭐ বিজ্ঞপ্তিতে পক্ষের নাম (গ্রাহক হলে · পয়েন্ট) — মালিক, ১৯ অক্টোবর ২০২৬
    use OpensInReach; // ⭐ নোটিফিকেশন/সইয়ের লিংক নাগাল ধরে খোলে, মাথায় বাছা শাখা ধরে নয় (মালিক: "নোটিফিকেশনে ক্লিক করলে দেখা যায় না", ২৪ অক্টোবর ২০২৬)
    use ScopedToUserBranch;
    use SoftDeletes;

    protected $table = 'pur_receipts';

    protected $fillable = [
        'company_id', 'branch_id', 'financial_year_id', 'document_no',
        'supplier_id', 'warehouse_id', 'purchase_order_id',
        'trx_date', 'supplier_challan_no', 'total',
        'status', 'narration', 'created_by',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'trx_date' => 'date',
            'cancelled_at' => 'datetime',
            'total' => 'decimal:4',
            // ⭐ আনলোডিং (মালিক, ১৮ নভেম্বর ২০২৬) — ঘরগুলো fillable নয়, কেবল সেবা বসায় ([[ChargesUnloading]])
            'unload_amount' => 'decimal:4',
            'unload_rate' => 'decimal:4',
            'unload_cartons' => 'decimal:4',
        ];
    }

    /** @return HasMany<PurchaseReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReceiptLine::class)->orderBy('line_no');
    }

    /**
     * ⭐ দামের ভেতরের ভ্যাট, সব সারির যোগ — কাগজে বিলের মতো আলাদা লাইনে (মালিক, ১০ অক্টোবর ২০২৬)।
     *
     * ⓘ `total` ভ্যাট বাদে থাকে — মজুদ আর GRNI ওটাই ধরে; ভ্যাট বিলেই খাতায় ওঠে।
     */
    public function taxTotal(): string
    {
        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get();

        return $lines->reduce(fn (string $sum, PurchaseReceiptLine $line) => bcadd($sum, (string) $line->tax, 4), '0');
    }

    /** কাগজের মোট — ভ্যাট বাদের মূল্য + দামের ভেতরের ভ্যাট, বিলের "মোট"-এর মতো */
    public function totalWithTax(): string
    {
        return bcadd((string) $this->total, $this->taxTotal(), 4);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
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

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('document_no', 'like', "%{$term}%")
                ->orWhere('supplier_challan_no', 'like', "%{$term}%")
                ->orWhereHas('supplier', fn (Builder $s) => $s->scopes(['search' => [$term]]));
        });
    }

    /** স্টকের চলাচলে যে উৎস বসে — StockService::move()-এ পাঠানো হয়। */
    public const STOCK_SOURCE = 'purchase_receipt';

    // ── Drillable ───────────────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'purchase_receipt';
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
        return ['purchase.receipt.show', ['receipt' => $this->id]];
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
