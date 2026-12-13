<?php

declare(strict_types=1);

namespace App\Core\Platform\Catalog;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ সংস্করণের রং — দোকানে রঙের ভ্যারিয়েন্ট হয়ে বসে ([[ProductVariants::addColour()]])।
 *
 * @property int $id
 * @property int $version_id
 * @property string $label
 * @property string|null $swatch
 * @property int $sort
 */
final class CatalogColour extends Model
{
    use HasPublicId;
    use IsAudited;
    use KeptInThePlatformBooks;

    protected $table = 'platform_catalog_colours';

    protected $fillable = ['version_id', 'label', 'swatch', 'sort'];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    /** @return BelongsTo<CatalogVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(CatalogVersion::class, 'version_id');
    }
}
