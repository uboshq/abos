<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Models\Approval;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ স্তর হাতে বদলের অনুরোধ — সইয়ের কাগজ (মালিক: "হাতে বদলালে স্বাক্ষর লাগবে")। শেষ সই পড়লে বসে
 * ([[ApplyTheSignedTierChange]] → [[MemberTiers::applySigned()]]); "না" হলে থাকে, বসে না। ⛔ মোছা যায় না।
 */
class TierChange extends Model implements ShowsItselfForSigning
{
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const REJECTED = 'rejected';

    protected $table = 'promotion_tier_changes';

    protected $fillable = ['company_id', 'branch_id', 'customer_id', 'from_tier_id', 'to_tier_id', 'reason', 'status', 'approval_id', 'requested_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $row): void {
            throw new \RuntimeException('স্তর বদলের অনুরোধ মোছা যায় না — সারি #'.$row->id.'।');
        });
    }

    /** ⓘ সইয়ের ইনবক্সে কাগজের নম্বর */
    public function drillDocumentNo(): string
    {
        return 'TIER-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function drillLabel(): string
    {
        return __('promotion::tiers.paper_title');
    }

    public function signingSheet(): array
    {
        $facts = [
            ['label' => __('promotion::tiers.customer'), 'value' => trim(($this->customer?->name() ?? '').($this->customer?->code ? ' ('.$this->customer->code.')' : ''))],
            ['label' => __('promotion::tiers.from_to'), 'value' => ($this->fromTier?->name() ?? '—').' → '.($this->toTier?->name() ?? '—')],
            ['label' => __('promotion::tiers.reason'), 'value' => (string) $this->reason],
            ['label' => __('promotion::tiers.asked_by'), 'value' => (string) ($this->requester?->name ?? '')],
        ];

        return ['facts' => array_values(array_filter($facts, fn (array $f) => trim((string) $f['value']) !== '')), 'columns' => [], 'rows' => []];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withoutGlobalScopes();
    }

    public function fromTier(): BelongsTo
    {
        return $this->belongsTo(MemberTier::class, 'from_tier_id');
    }

    public function toTier(): BelongsTo
    {
        return $this->belongsTo(MemberTier::class, 'to_tier_id');
    }

    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
