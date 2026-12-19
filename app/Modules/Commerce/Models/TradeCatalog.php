<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use App\Modules\Customer\Models\Customer;
use App\Modules\MasterData\Models\PriceList;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ গ্যাপ ১৩ — একটা প্রতিষ্ঠানের নিজের ক্যাটালগ এক দোকানে ([[TradeCatalogs]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $customer_id
 * @property int|null $price_list_id
 * @property bool $only_listed
 * @property bool $is_active
 */
class TradeCatalog extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    /** ⓘ এক ক্যাটালগে সর্বোচ্চ কয়টা পণ্য */
    public const MAX_ITEMS = 2000;

    protected $table = 'commerce_trade_catalogs';

    protected $fillable = ['company_id', 'storefront_id', 'customer_id', 'price_list_id', 'only_listed', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return [
            'storefront_id' => 'integer',
            'customer_id' => 'integer',
            'price_list_id' => 'integer',
            'only_listed' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<PriceList, $this> */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /** @return HasMany<TradeCatalogItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(TradeCatalogItem::class);
    }
}
