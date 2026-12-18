<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ গ্যাপ ১৪ — উপহারের তালিকা থেকে কেনা একটা পণ্য, এক অর্ডারে ([[GiftRegistry]])।
 *
 * @property int $wishlist_share_id
 * @property int $product_id
 * @property int $online_order_id
 * @property string $qty
 */
class RegistryGift extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_registry_gifts';

    protected $fillable = ['company_id', 'wishlist_share_id', 'product_id', 'online_order_id', 'qty'];

    protected function casts(): array
    {
        return [
            'wishlist_share_id' => 'integer',
            'product_id' => 'integer',
            'online_order_id' => 'integer',
            'qty' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }
}
