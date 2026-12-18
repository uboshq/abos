<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ E3 — দোকানের কিট: কয়েকটা পণ্য নির্দিষ্ট পরিমাণে ([[Bundles]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property string $name_en
 * @property ?string $name_bn
 * @property bool $is_active
 */
class Bundle extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const MAX_ITEMS = 10;

    protected $table = 'commerce_bundles';

    protected $fillable = ['company_id', 'storefront_id', 'name_en', 'name_bn', 'is_active', 'sort', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }

    public function name(): string
    {
        return app()->getLocale() === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : $this->name_en;
    }

    /** @return HasMany<BundleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(BundleItem::class, 'bundle_id');
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }
}
