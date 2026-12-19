<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * এই দোকানে কোন গুদামের মাল বিক্রি হয়।
 *
 * @property int $storefront_id
 * @property int $warehouse_id
 */
class StorefrontWarehouse extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\IsAudited;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_storefront_warehouses';

    protected $fillable = ['company_id', 'storefront_id', 'warehouse_id'];

    protected function casts(): array
    {
        return [
            'warehouse_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /**
     * The warehouse itself - the quick-delivery hub setup names each one (demo walk 20 Dec 2026: /commerce/quick/setup 500, no relation)
     *
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
