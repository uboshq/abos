<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ গ্যাপ ১৫ — খোঁজের এক দল সমার্থক শব্দ, এক দোকানে ([[SearchWords]])।
 *
 * @property int $storefront_id
 * @property string $words
 * @property bool $is_active
 */
class SearchWord extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ এক দোকানে সর্বোচ্চ কয়টা দল */
    public const MAX_PER_SHOP = 200;

    protected $table = 'commerce_search_words';

    protected $fillable = ['company_id', 'storefront_id', 'words', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return [
            'storefront_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /** @return list<string> */
    public function list(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $this->words)), fn ($w) => $w !== ''));
    }
}
