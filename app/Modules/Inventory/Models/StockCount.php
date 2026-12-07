<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasDocumentStatus;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\User;
use App\Modules\MasterData\Models\ReasonCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * মাল গোনা — খাতায় যা লেখা, তাকে যা সত্যিই আছে।
 *
 * নগদ গণনার ([[CashCount]]) যমজ, শুধু টাকার বদলে মাল আর এক নোটের বদলে
 * বহু পণ্য (তাই লাইন আছে)। মিলে গেলে কোনো সমন্বয় হয় না; না মিললে
 * পার্থক্যটা অনুমোদনে একটা স্টক-সমন্বয় হয়ে বসে।
 *
 * ── অবস্থা, বিদ্যমান শব্দভাণ্ডারেই ──────────────────────────────────
 *     draft     — গোনা লেখা হয়েছে, খাতা এখনো বদলায়নি
 *     confirmed — অনুমোদিত, পার্থক্যগুলো সমন্বয় হয়ে বসেছে
 *
 * খসড়া অবস্থায় কিছুই নড়ে না — গণনাকারী নিশ্চিন্তে লেখেন, ভুল হলে
 * শুধরান। অনুমোদন আলাদা হাতে, কারণ পার্থক্য মানে মাল কম বা বেশি, আর
 * সেটা গণনাকারী নিজে নিষ্পত্তি করলে গোনার কোনো মানে থাকে না।
 *
 * @property \Illuminate\Support\Carbon $count_date
 * @property \Illuminate\Support\Carbon|null $approved_at
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 */
class StockCount extends Model
{
    use BelongsToCompany;
    use HasDocumentStatus;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use SoftDeletes;

    /** ⓘ গণনা — গুনে পাওয়া পার্থক্য */
    public const KIND_COUNT = 'count';

    /** ⭐ বিনা বিক্রয়ে মাল বের করা — কারণ কাগজেই, শেষ সইয়ে নিজেই খাতায় (Inventory অডিট গ৫, ৪ অক্টোবর ২০২৬) */
    public const KIND_ISSUE = 'issue';

    /**
     * ⭐ ফ্রি মালের সমন্বয় — গোনা ফ্রি ভাণ্ডারে, দামি মালের নয় (পুরো-ERP অডিট, মজুদ ⚠️৬ক; fe, ১০ অক্টোবর ২০২৬)।
     * ⓘ গণনার একই কাগজ, একই সই আর একই চাবি; তফাত কেবল কোন ভাণ্ডার — খাতায় কিছু যায় না ([[StockAdjustmentService::settleFree()]])।
     */
    public const KIND_FREE = 'free';

    protected $table = 'inv_stock_counts';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'kind', 'count_date',
        'warehouse_id', 'narration', 'reason_code_id', 'status',
        'counted_by', 'approved_by', 'approved_at', 'created_by',
        // ⓘ পড়ে থাকা খসড়ার বাতিল — কে, কখন, কেন (অডিট গ৭)
        'cancel_reason', 'cancelled_by', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'count_date' => 'date',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return HasMany<StockCountLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class)->orderBy('id');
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

    /** @return BelongsTo<User, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * ⓘ বের করার কাগজের কারণ — টাকা কোন খাতে যাবে, সেটা এটাই বলে
     *
     * @return BelongsTo<ReasonCode, $this>
     */
    public function reason(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class, 'reason_code_id');
    }

    public function isIssue(): bool
    {
        return $this->kind === self::KIND_ISSUE;
    }

    public function isFree(): bool
    {
        return $this->kind === self::KIND_FREE;
    }

    /** @return BelongsTo<User, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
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

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $q) => $q
            ->where('document_no', 'like', $like)
            ->orWhere('narration', 'like', $like));
    }

    public function isApproved(): bool
    {
        return $this->status === DocumentStatus::CONFIRMED;
    }

    /**
     * গোনা সব লাইন খাতার সাথে মিলে গেছে — কোনো পার্থক্যই নেই।
     *
     * মিললে অনুমোদনে কোনো সমন্বয় বসে না, শুধু রেকর্ড থাকে যে ওই দিন
     * গুদামটা গোনা হয়েছিল আর সব ঠিক ছিল।
     */
    public function matches(): bool
    {
        foreach ($this->lines as $line) {
            if (bccomp((string) $line->difference, '0', 4) !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * শুধু যেসব লাইনে পার্থক্য আছে — অনুমোদনে এগুলোই সমন্বয় হবে।
     *
     * @return Collection<int, StockCountLine>
     */
    public function variances(): Collection
    {
        return $this->lines->filter(
            fn (StockCountLine $line) => bccomp((string) $line->difference, '0', 4) !== 0,
        )->values();
    }
}
