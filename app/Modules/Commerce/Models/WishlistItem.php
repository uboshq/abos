<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D5ঝ — ক্রেতার পছন্দের তালিকার একটা পণ্য ([[Wishlists]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $customer_id
 * @property int $product_id
 * @property bool $notify
 * @property bool $was_out
 * @property string|null $low_price
 */
class WishlistItem extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    protected $table = 'commerce_wishlist_items';

    protected $fillable = ['company_id', 'storefront_id', 'customer_id', 'product_id', 'notify', 'was_out', 'notified_at', 'low_price', 'price_alerted_at', 'price_alert_ok'];

    protected function casts(): array
    {
        return ['notify' => 'boolean', 'price_alert_ok' => 'boolean', 'was_out' => 'boolean', 'notified_at' => 'datetime',
            // ⭐ গ্যাপ ৪৭ ([[Wishlists::runPriceDrops()]])
            'low_price' => 'decimal:4', 'price_alerted_at' => 'datetime'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }
}
