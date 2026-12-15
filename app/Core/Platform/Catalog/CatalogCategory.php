<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ ক্যাটালগের ক্যাটাগরি — স্মার্টফোন, ইয়ারবাড … (দোকানে "শ্রেণি" হয়ে বসে)।
 *
 * @property int $id
 * @property string $name_en
 * @property string|null $name_bn
 * @property int $sort
 */
final class CatalogCategory extends Model
{
    use HasPublicId;
    use IsAudited;
    use KeptInThePlatformBooks;

    protected $table = 'platform_catalog_categories';

    protected $fillable = ['name_en', 'name_bn', 'sort', 'group_id', 'parent_id'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    /** @return HasMany<CatalogModel, $this> */
    /** ⭐ দোকানের ধরনের দল (মোবাইল, গ্যাজেট, …) */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CatalogGroup::class, 'group_id');
    }

    /** ⭐ উপ-শ্রেণি হলে তার মূল শ্রেণি */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** "চার্জার › ফাস্ট চার্জার" */
    public function path(): string
    {
        return $this->parent ? $this->parent->name().' › '.$this->name() : $this->name();
    }

    public function models(): HasMany
    {
        return $this->hasMany(CatalogModel::class, 'category_id');
    }

    public function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : $this->name_en;
    }
}
