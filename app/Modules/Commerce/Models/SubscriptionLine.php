<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D5ঙ — নিয়মিত অর্ডারের পণ্য আর পরিমাণ; দাম প্রতিবার সেদিনের ([[ShopShelf]])।
 *
 * @property int $id
 * @property int $subscription_id
 * @property int $product_id
 * @property string $qty
 */
class SubscriptionLine extends Model
{
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_subscription_lines';

    protected $fillable = ['subscription_id', 'product_id', 'qty'];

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
