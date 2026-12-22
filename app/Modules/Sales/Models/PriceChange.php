<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Core\Support\Money;
use App\Models\Approval;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ দাম বদলের কাগজ (PCH) — মালিকের "ওকে" দেওয়া নমুনা, ১২ ডিসেম্বর ২০২৬ ([[PriceChanges]])।
 *
 * ⓘ অবস্থা: pending (অনুমোদনের অপেক্ষায়) → applied (সব বসেছে) / partly (কিছু বাদ, মাঝে দাম অন্য পথে বদলেছিল) /
 *   rejected (না) / cancelled (অনুরোধ ফেরানো)। ⛔ মোছা যায় না — কে কবে কোন দাম চেয়েছিল, সেটাই প্রমাণ।
 */
class PriceChange extends Model implements ShowsItselfForSigning
{
    use ScopedToUserBranch;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const PARTLY = 'partly';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    /** ⓘ এক কাগজে সর্বোচ্চ সারি — বেশি হলে দুই কাগজে (নমুনা) */
    public const MAX_LINES = 500;

    public const DOC_TYPE = 'PCH';

    protected $table = 'sal_price_changes';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'reason', 'status', 'lines_count', 'skipped_count',
        'approval_id', 'requested_by', 'decided_at', 'applied_at',
    ];

    protected function casts(): array
    {
        return [
            'lines_count' => 'integer',
            'skipped_count' => 'integer',
            'decided_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $row): void {
            throw new \RuntimeException('দাম বদলের কাগজ মোছা যায় না — '.$row->document_no.'।');
        });
    }

    /** ⓘ অনুমোদনের অনুরোধ ফেরানো হলে কাগজটা নিজে "ফেরানো" দেখায় — সারি না বদলেও */
    public function shownStatus(): string
    {
        if ($this->status === self::PENDING && $this->approval?->status === Approval::CANCELLED) {
            return self::CANCELLED;
        }

        return (string) $this->status;
    }

    public function signingSheet(): array
    {
        $this->loadMissing('lines.product');

        return [
            'facts' => array_values(array_filter([
                ['label' => __('sales::price_change.doc'), 'value' => (string) $this->document_no],
                ['label' => __('sales::price_change.reason'), 'value' => (string) $this->reason],
                ['label' => __('sales::price_change.products'), 'value' => (string) $this->lines_count],
                ['label' => __('sales::price_change.below_cost'), 'value' => (string) $this->lines->filter(fn (PriceChangeLine $l) => $l->belowCost())->count()],
                ['label' => __('sales::price_change.asked_by'), 'value' => (string) ($this->requester?->name ?? '')],
            ], fn (array $f) => trim($f['value']) !== '')),
            // ⓘ কলাম key-সহ, সারি key ধরে — স্বাক্ষরের পাতা প্রতিটা কলামকে array হিসেবে পড়ে; সরল লেখার কলামে পাতাটাই ৫০০ ([[ShowsItselfForSigning]])
            'columns' => [
                ['key' => 'product', 'label' => (string) __('sales::price_change.col_product')],
                ['key' => 'cost', 'label' => (string) __('sales::price_change.col_cost'), 'numeric' => true],
                ['key' => 'old', 'label' => (string) __('sales::price_change.col_old'), 'numeric' => true],
                ['key' => 'new', 'label' => (string) __('sales::price_change.col_new'), 'numeric' => true],
                ['key' => 'change', 'label' => (string) __('sales::price_change.col_change'), 'numeric' => true],
            ],
            'rows' => $this->lines->map(fn (PriceChangeLine $l) => [
                'product' => trim(($l->product?->name() ?? '').' ('.($l->product->code ?? '').')'),
                'cost' => $l->cost === null ? null : Money::format((string) $l->cost),
                'old' => Money::format((string) $l->old_price),
                'new' => Money::format((string) $l->new_price),
                'change' => $l->changeText(),
            ])->values()->all(),
        ];
    }

    // ── স্বাক্ষরের পাতার নাম আর লিংক — পাতা কাগজের নম্বর drillDocumentNo() দিয়েই পড়ে; না থাকলে পাতাটাই ৫০০ (pc1b, 13 Dec 2026; [[Document]]-এর মতো) ──

    public function drillDocumentNo(): string
    {
        return (string) $this->document_no;
    }

    public function drillLabel(): string
    {
        return (string) __('sales::price_change.doc');
    }

    /** @return array{0: string, 1: array<string, int>} */
    public function drillRoute(): array
    {
        return ['sales.price_change.show', ['change' => (int) $this->id]];
    }

    /** @return HasMany<PriceChangeLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PriceChangeLine::class)->orderBy('id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
