<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ গ্যাপ ১৩ — ক্যাটালগের একটা পণ্য ([[TradeCatalog]])।
 *
 * @property int $trade_catalog_id
 * @property int $product_id
 */
class TradeCatalogItem extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_trade_catalog_items';

    protected $fillable = ['company_id', 'trade_catalog_id', 'product_id'];

    protected function casts(): array
    {
        return [
            'trade_catalog_id' => 'integer',
            'product_id' => 'integer',
        ];
    }
}
