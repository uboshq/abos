<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ ক্যাটালগের ব্র্যান্ড — Samsung, Xiaomi … (দোকানে নিজের ব্র্যান্ড হয়ে বসে)।
 *
 * @property int $id
 * @property string $name
 * @property string|null $origin  bd · import (ওষুধের কোম্পানি)
 * @property string|null $country
 * @property int $sort
 */
final class CatalogBrand extends Model
{
    use HasPublicId;
    use IsAudited;
    use KeptInThePlatformBooks;

    protected $table = 'platform_catalog_brands';

    protected $fillable = ['name', 'origin', 'country', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    /** @return HasMany<CatalogModel, $this> */
    public function models(): HasMany
    {
        return $this->hasMany(CatalogModel::class, 'brand_id');
    }
}
