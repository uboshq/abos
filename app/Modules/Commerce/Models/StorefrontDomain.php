<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * দোকানের ঠিকানা (ডোমেইন)। একটা দোকানের একটাই প্রধান ঠিকানা; একই ঠিকানা দুই দোকানে বসে না।
 *
 * @property int $storefront_id
 * @property string $host
 * @property bool $is_primary
 */
class StorefrontDomain extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\IsAudited;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_storefront_domains';

    protected $fillable = ['company_id', 'storefront_id', 'host', 'is_primary'];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }
}
