<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Core\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ ফ্রি ডেলিভারির নিয়ম, দোকানপিছু ([[FreeDelivery]]) — পণ্যের দাম অন্তত `min_goods` হলে হোম ডেলিভারির চার্জ ছাড়।
 *
 * @property int $id
 * @property int $storefront_id
 * @property string $min_goods
 * @property string $status
 * @property int|null $approval_id
 */
class FreeDeliveryRule extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const DRAFT = 'draft';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** ⓘ থামানো বা নতুন সই হওয়া নিয়মে বদলানো */
    public const ENDED = 'ended';

    protected $table = 'commerce_free_delivery_rules';

    protected $fillable = ['company_id', 'storefront_id', 'min_goods', 'status', 'approval_id', 'created_by', 'approved_at', 'ended_at'];

    protected function casts(): array
    {
        return ['min_goods' => 'decimal:4', 'approved_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }

    public function code(): string
    {
        return 'FD-'.$this->id;
    }

    /** ⓘ সইয়ের পাতা — দোকান, কত টাকার উপরে, এখনকার জোনের চার্জ (কত ছাড় হতে পারে) */
    public function signingSheet(): array
    {
        $this->loadMissing('storefront');
        $zones = DeliveryZone::query()->where('is_active', true)->orderBy('name')->get(['name', 'charge']);

        return [
            'facts' => [
                ['label' => (string) __('commerce::free_delivery.shop'), 'value' => (string) ($this->storefront?->name() ?? '')],
                ['label' => (string) __('commerce::free_delivery.min_goods'), 'value' => Money::format((string) $this->min_goods, 2)],
            ],
            'columns' => [
                ['key' => 'zone', 'label' => (string) __('commerce::free_delivery.zone')],
                ['key' => 'charge', 'label' => (string) __('commerce::free_delivery.waived_each'), 'numeric' => true],
            ],
            'rows' => $zones->map(fn (DeliveryZone $z) => ['zone' => (string) $z->name, 'charge' => Money::format((string) $z->charge, 2)])->values()->all(),
        ];
    }

    public function drillDocumentNo(): string
    {
        return $this->code();
    }

    public function drillLabel(): string
    {
        return (string) __('commerce::free_delivery.doc');
    }
}
