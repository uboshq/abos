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
 * ⭐ হাতে পয়েন্ট যোগ/বিয়োগের অনুরোধ — অনুমোদনের কাগজ (রিওয়ার্ড পয়েন্ট P2, CO/মালিক ২০ ডিসেম্বর ২০২৬)। শেষ অনুমোদনে খাতায় বসে
 * ([[ApplyTheSignedPointAdjustment]] → [[PointAdjustments::applySigned()]]); প্রত্যাখ্যাত হলে থাকে, বসে না। ⛔ মোছা যায় না।
 */
class PointAdjustment extends Model implements ShowsItselfForSigning
{
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const REJECTED = 'rejected';

    protected $table = 'promotion_point_adjustments';

    protected $fillable = ['company_id', 'branch_id', 'customer_id', 'points', 'note', 'never_expires', 'status', 'approval_id',
        'loyalty_entry_id', 'requested_by', 'decided_at'];

    protected function casts(): array
    {
        return ['points' => 'decimal:4', 'never_expires' => 'boolean', 'decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $row): void {
            throw new \RuntimeException('পয়েন্ট বদলের অনুরোধ মোছা যায় না — সারি #'.$row->id.'।');
        });
    }

    public function drillDocumentNo(): string
    {
        return 'PTS-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function drillLabel(): string
    {
        return __('promotion::points.adjust.paper_title');
    }

    public function signingSheet(): array
    {
        $points = (string) $this->points;
        $facts = [
            ['label' => __('promotion::points.adjust.customer'), 'value' => trim(($this->customer?->name() ?? '').($this->customer?->code ? ' ('.$this->customer->code.')' : ''))],
            ['label' => __('promotion::points.adjust.points'), 'value' => (bccomp($points, '0', 4) > 0 ? '+' : '').rtrim(rtrim($points, '0'), '.')],
            ['label' => __('promotion::points.adjust.reason'), 'value' => (string) $this->note],
            ['label' => __('promotion::points.adjust.asked_by'), 'value' => (string) ($this->requester?->name ?? '')],
        ];

        return ['facts' => array_values(array_filter($facts, fn (array $f) => trim((string) $f['value']) !== '')), 'columns' => [], 'rows' => []];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withoutGlobalScopes();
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
