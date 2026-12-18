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
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Supplier\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ক্রয় ফেরত — মাল সরবরাহকারীর কাছে ফিরে যাচ্ছে।
 *
 * @property \Illuminate\Support\Carbon $trx_date
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 */
class PurchaseReturn extends Model implements Drillable
{
    use BelongsToCompany;
    use HasDocumentStatus;
    use HasPublicId;
    use IsAudited;
    use \App\Core\Concerns\NamesItsPartyInNotices; // ⭐ বিজ্ঞপ্তিতে পক্ষের নাম (গ্রাহক হলে · পয়েন্ট) — মালিক, ১৯ অক্টোবর ২০২৬
    use OpensInReach; // ⭐ নোটিফিকেশন/সইয়ের লিংক নাগাল ধরে খোলে, মাথায় বাছা শাখা ধরে নয় (মালিক: "নোটিফিকেশনে ক্লিক করলে দেখা যায় না", ২৪ অক্টোবর ২০২৬)
    use ScopedToUserBranch;
    use SoftDeletes;

    public const STOCK_SOURCE = 'purchase_return';

    /**
     * ⭐ ফেরতের জন্য সরিয়ে রাখা মাল (১৯ ডিসেম্বর ২০২৬, সার্ভিসের ফাঁক ৭১ — নষ্ট যন্ত্রাংশ): খসড়ার সময় এই উৎসে "ধরা",
     *   যাতে কাউন্টার নষ্ট মালটা বেচতে না পারে। পাকা হওয়ার শুরুতে বা খসড়া বাতিলে ছাড়া হয় ([[PurchaseReturnService::confirm()]])।
     */
    public const HELD_SOURCE = 'purchase_return_held';

    protected $table = 'pur_returns';

    protected $fillable = [
        'company_id', 'branch_id', 'financial_year_id', 'document_no',
        'supplier_id', 'warehouse_id', 'purchase_bill_id', 'reason_code_id',
        'trx_date', 'subtotal', 'tax', 'total', 'cost_of_goods',
        'status', 'narration', 'created_by',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'trx_date' => 'date',
            'cancelled_at' => 'datetime',
            'subtotal' => 'decimal:4',
            'tax' => 'decimal:4',
            'total' => 'decimal:4',

            /*
             * ফেরত মালের ক্রয়মূল্য — খতিয়ানে মজুদ খাত থেকে এই অঙ্কটাই
             * বাদ যায়। cast ছাড়া ছিল, অর্থাৎ FIFO স্তর থেকে আসা মানটা
             * string হয়ে ফিরত আর দাখিলার অঙ্কে গিয়ে বসত।
             */
            'cost_of_goods' => 'decimal:4',
        ];
    }

    /** @return HasMany<PurchaseReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class);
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

    /** @return BelongsTo<PurchaseBill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(PurchaseBill::class, 'purchase_bill_id');
    }

    /** @return BelongsTo<ReasonCode, $this> */
    public function reasonCode(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class, 'reason_code_id');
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
                ->orWhereHas('supplier', fn (Builder $s) => $s->scopes(['search' => [$term]]));
        });
    }

    // ── Drillable ───────────────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'purchase_return';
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
        return ['purchase.return.show', ['return' => $this->id]];
    }
}
