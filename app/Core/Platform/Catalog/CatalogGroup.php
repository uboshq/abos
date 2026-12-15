<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ ক্যাটালগের দল — দোকানের ধরন ধরে (মোবাইল, গ্যাজেট, …); দোকান নিজের দলের ক্যাটালগ নামায় (মালিক, ১৬ ডিসেম্বর ২০২৬)।
 */
final class CatalogGroup extends Model
{
    use HasPublicId;
    use IsAudited;
    use KeptInThePlatformBooks;

    protected $table = 'platform_catalog_groups';

    protected $fillable = ['key', 'name_en', 'name_bn', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    public function categories(): HasMany
    {
        return $this->hasMany(CatalogCategory::class, 'group_id');
    }

    public function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : $this->name_en;
    }
}
