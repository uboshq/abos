<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ E3 — কিটের একটা উপাদান (কোম্পানি কিট থেকে)।
 *
 * @property int $bundle_id
 * @property int $product_id
 * @property string $qty
 */
class BundleItem extends Model
{
    use HasPublicId;
    use IsAudited;

    public $timestamps = false;

    protected $table = 'commerce_bundle_items';

    protected $fillable = ['bundle_id', 'product_id', 'qty'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
