<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Purchase\Models\PurchaseReturn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ সার্ভিসের ফাঁক ৭১ — কাজে লাগানো নতুন যন্ত্রাংশ নষ্ট/DOA, সরবরাহকারীর কাছে ফেরত ([[PartReturns]])।
 * ⓘ অবস্থা নিজের নয় — ক্রয়-ফেরতের কাগজের অবস্থাই ([[state()]]): খসড়া = পাঠানোর অপেক্ষা, পাকা = গেছে (দায় কমেছে),
 *   বাতিল = যায়নি।
 */
class PartReturn extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    public const REASONS = ['doa', 'failed'];

    /** ⓘ সরবরাহকারীর কাছে কী চাওয়া: টাকা ফেরত (দায় কমে) নাকি বদলি মাল (নতুন চালানে আসে) */
    public const OUTCOMES = ['credit', 'replacement'];

    protected $table = 'svc_part_returns';

    protected $fillable = ['company_id', 'branch_id', 'job_card_id', 'quote_line_id', 'product_id', 'qty', 'reason', 'outcome', 'note',
        'purchase_return_id', 'created_by', 'replacement_in_at', 'replacement_in_by'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'replacement_in_at' => 'datetime'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    /**
     * ⚠️ abos-64 (৭১ ঘ) — পাকা হয়ে যাওয়া ফেরত পরে বাতিল হলে নষ্ট মালটা গুদামে বিক্রয়যোগ্য হয়ে ফেরে: পাতায় সাবধানবাণী।
     */
    public function cameBackToStock(): bool
    {
        return $this->state() === \App\Core\Support\DocumentStatus::CANCELLED && \App\Modules\Inventory\Models\StockMovement::query()->withoutGlobalScopes()
            ->where('source_type', PurchaseReturn::STOCK_SOURCE)->where('source_id', (int) $this->purchase_return_id)->exists();
    }

    /**
     * ⭐ ফাঁক ২০৪ — সরবরাহকারীর দিক থেকে কোথায় দাঁড়িয়ে: কাগজ খসড়া (পাঠানো বাকি), টাকা ফেরত পাকা (দায় কমেছে),
     *   বদলির অপেক্ষা, বদলি এসেছে, বা বাতিল।
     */
    public function settlement(): string
    {
        $state = $this->state();
        if ($state === \App\Core\Support\DocumentStatus::CANCELLED) {
            return 'cancelled';
        }
        if ($state !== \App\Core\Support\DocumentStatus::CONFIRMED) {
            return 'not_sent';
        }
        if ($this->outcome === 'credit') {
            return 'credited';
        }

        return $this->replacement_in_at === null ? 'awaiting_replacement' : 'replaced';
    }

    /** ⓘ ক্রয়-ফেরতের কাগজের অবস্থা — 'draft' | 'confirmed' | 'cancelled' (কাগজ না পেলে 'draft') */
    public function state(): string
    {
        return (string) ($this->purchaseReturn?->status ?? 'draft');
    }
}
