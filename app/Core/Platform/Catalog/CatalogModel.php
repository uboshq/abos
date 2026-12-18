<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * ⭐ ক্যাটালগের মডেল — Galaxy A15। খসড়া → প্রকাশিত; ⛔ দোকান কেবল প্রকাশিত মডেল দেখে ([[scopePublished()]])।
 *
 * @property int $id
 * @property int $brand_id
 * @property int $category_id
 * @property string $name
 * @property string|null $generic_name
 * @property string|null $drug_class
 * @property string|null $strength
 * @property string|null $dosage_form
 * @property int|null $pack_size
 * @property bool $rx_required
 * @property bool $track_serial
 * @property string $status
 * @property Carbon|null $published_at
 * @property-read CatalogBrand $brand
 * @property-read CatalogCategory $category
 */
final class CatalogModel extends Model
{
    use HasPublicId;
    use IsAudited;
    use KeptInThePlatformBooks;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    /** ⓘ নন-ব্র্যান্ড মালের ব্র্যান্ড ([[StartingGadgetList]]) */
    public const NO_BRAND = 'Generic';

    protected $table = 'platform_catalog_models';

    protected $fillable = ['brand_id', 'category_id', 'name', 'generic_name', 'drug_class', 'strength', 'dosage_form', 'pack_size', 'rx_required', 'track_serial', 'status', 'published_at'];

    protected function casts(): array
    {
        return ['track_serial' => 'boolean', 'rx_required' => 'boolean', 'pack_size' => 'integer', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<CatalogBrand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(CatalogBrand::class, 'brand_id');
    }

    /** @return BelongsTo<CatalogCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CatalogCategory::class, 'category_id');
    }

    /** @return HasMany<CatalogVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(CatalogVersion::class, 'model_id')->orderBy('sort')->orderBy('id');
    }

    /** @param  Builder<CatalogModel>  $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', self::PUBLISHED);
    }

    /** ওষুধ কি না — জেনেরিক নাম বসানো থাকলে (মালিক, ১৮ ডিসেম্বর ২০২৬) */
    public function isMedicine(): bool
    {
        return filled($this->generic_name);
    }

    /** দোকানে যে নামে বসে — "Samsung Galaxy A15"; ওষুধে "Napa 500 mg Tablet" (কোম্পানির নাম আগে বসে না) */
    public function fullName(): string
    {
        if ($this->isMedicine()) {
            // ⓘ ওষুধের নাম আগে থেকেই পূর্ণ — "Napa 500 mg Tablet" (একই ব্র্যান্ডের সিরাপ/ট্যাবলেট আলাদা মডেল, নাম এক নয়)
            return $this->name;
        }

        $brand = (string) $this->brand->name;

        // ⓘ নন-ব্র্যান্ড মাল (কভার, গ্লাস, পলি, ওয়ালেট) — "Generic" নামের আগে বসে না: "Silicone Back Cover", "Generic Silicone …" নয়
        if ($brand === self::NO_BRAND) {
            return $this->name;
        }

        return str_starts_with(mb_strtolower($this->name), mb_strtolower($brand).' ') ? $this->name : trim($brand.' '.$this->name);
    }
}
