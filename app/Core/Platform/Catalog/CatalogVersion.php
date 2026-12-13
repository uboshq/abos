<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ মডেলের সংস্করণ — 6/128। ⓘ খালি নাম = সংস্করণ নেই, মডেলটাই একটা পণ্য। বাজারদর কেবল পরামর্শ (`decimal:2`, float নয়)।
 *
 * @property int $id
 * @property int $model_id
 * @property string $label
 * @property string|null $mrp
 * @property int $sort
 * @property-read CatalogModel $model
 */
final class CatalogVersion extends Model
{
    use HasPublicId;
    use IsAudited;
    use KeptInThePlatformBooks;

    protected $table = 'platform_catalog_versions';

    protected $fillable = ['model_id', 'label', 'mrp', 'sort'];

    protected function casts(): array
    {
        return ['mrp' => 'decimal:2', 'sort' => 'integer'];
    }

    /** @return BelongsTo<CatalogModel, $this> */
    public function model(): BelongsTo
    {
        return $this->belongsTo(CatalogModel::class, 'model_id');
    }

    /** @return HasMany<CatalogColour, $this> */
    public function colours(): HasMany
    {
        return $this->hasMany(CatalogColour::class, 'version_id')->orderBy('sort')->orderBy('id');
    }
}
