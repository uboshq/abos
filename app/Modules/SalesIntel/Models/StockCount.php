<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ ডিপোর মজুদ — এক দিনের শেষে এক পণ্যের পরিমাণ (পরিকল্পনার গ-৫; [[StockCounts]])।
 *
 * @property int $id
 * @property int $company_id
 * @property string $public_id
 * @property int $distributor_id
 * @property \Illuminate\Support\Carbon $as_of
 * @property int $product_id
 * @property string $qty
 * @property int|null $api_key_id
 */
class StockCount extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'si_stock_counts';

    protected $fillable = ['distributor_id', 'as_of', 'product_id', 'qty', 'api_key_id'];

    protected function casts(): array
    {
        return ['as_of' => 'date', 'qty' => 'decimal:3'];
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
