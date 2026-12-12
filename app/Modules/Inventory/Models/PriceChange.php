<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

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
 * ⭐ একসাথে বিক্রয় দাম বদলের কাগজ — অনুমোদনের অপেক্ষায় থাকে, শেষ অনুমোদনে বসে ([[PriceChanges]], 12 Dec 2026)।
 *
 * @property int $id
 * @property int $company_id
 * @property string $status
 * @property string $reason
 * @property int|null $approval_id
 */
class PriceChange extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PENDING = 'pending';

    public const APPLIED = 'applied';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    public const VOID = 'void';

    protected $table = 'inv_price_changes';

    protected $fillable = [
        'company_id', 'branch_id', 'reason', 'status', 'approval_id', 'requested_by', 'decided_at', 'applied_at', 'note',
    ];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'applied_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $row): void {
            throw new \RuntimeException('দাম বদলের কাগজ মোছা যায় না — সারি #'.$row->id.'।');
        });
    }

    /** কাগজের নম্বর — অডিটে আর অনুমোদনের তালিকায় */
    public function number(): string
    {
        return 'PCH-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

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
                ['label' => __('inventory::price_change.paper'), 'value' => $this->number()],
                ['label' => __('inventory::price_change.reason'), 'value' => (string) $this->reason],
                ['label' => __('inventory::price_change.asked_by'), 'value' => (string) ($this->requester?->name ?? '')],
            ], fn (array $f) => trim((string) $f['value']) !== '')),
            'columns' => [__('inventory::price_change.product'), __('inventory::price_change.old_new')],
            'rows' => $this->lines->map(fn (PriceChangeLine $l): array => [
                trim(($l->product?->name() ?? '').' '.($l->product?->code === null ? '' : '('.$l->product->code.')')),
                Money::format((string) $l->old_price).' → '.Money::format((string) $l->new_price),
            ])->all(),
        ];
    }

    /** @return HasMany<PriceChangeLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PriceChangeLine::class);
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
