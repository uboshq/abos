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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * ⭐ D5চ — ফ্ল্যাশ সেল ([[FlashSales]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property string $name
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $status
 * @property int|null $approval_id
 */
class FlashSale extends Model implements ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const DRAFT = 'draft';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STOPPED = 'stopped';

    protected $table = 'commerce_flash_sales';

    protected $fillable = ['company_id', 'storefront_id', 'name', 'starts_at', 'ends_at', 'status', 'approval_id', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return HasMany<FlashSaleLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(FlashSaleLine::class, 'flash_sale_id');
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }

    /** ⓘ পর্দার অবস্থা — সই হওয়া সেল সময় ধরে আসছে/চলছে/শেষ */
    public function phase(): string
    {
        if ($this->status !== self::APPROVED) {
            return $this->status;
        }

        return match (true) {
            now()->lt($this->starts_at) => 'upcoming',
            now()->gt($this->ends_at) => 'ended',
            default => 'live',
        };
    }

    /** ⓘ সইয়ের পাতা — দোকান, সময়, প্রতিটা পণ্যের সেলের দাম আর সীমা */
    public function signingSheet(): array
    {
        $this->loadMissing(['storefront', 'lines.product']);

        return [
            'facts' => [
                ['label' => (string) __('commerce::flash.name'), 'value' => $this->name],
                ['label' => (string) __('commerce::flash.shop'), 'value' => (string) ($this->storefront?->name() ?? '')],
                ['label' => (string) __('commerce::flash.window'), 'value' => $this->starts_at->format('d M Y H:i').' – '.$this->ends_at->format('d M Y H:i')],
            ],
            'columns' => [
                ['key' => 'product', 'label' => (string) __('commerce::flash.product')],
                ['key' => 'price', 'label' => (string) __('commerce::flash.price'), 'numeric' => true],
                ['key' => 'cap', 'label' => (string) __('commerce::flash.units_cap'), 'numeric' => true],
                ['key' => 'per_buyer', 'label' => (string) __('commerce::flash.per_buyer'), 'numeric' => true],
            ],
            'rows' => $this->lines->map(fn (FlashSaleLine $l) => [
                'product' => (string) ($l->product?->name_en ?? '#'.$l->product_id),
                'price' => Money::format((string) $l->price),
                'cap' => $l->units_cap === null ? '—' : Money::quantity($l->units_cap, 4),
                'per_buyer' => $l->per_buyer === null ? '—' : Money::quantity($l->per_buyer, 4),
            ])->values()->all(),
        ];
    }

    public function drillDocumentNo(): string
    {
        return 'FS-'.$this->id;
    }

    public function drillLabel(): string
    {
        return (string) __('commerce::flash.doc');
    }
}
