<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D6ঘ — বাইরের একটা অর্ডার একবারই (জোড়া + বাইরের নম্বর ইউনিক): বসল, নাকি কেন ফিরল ([[Marketplaces::import()]])।
 *
 * @property int $id
 * @property int $link_id
 * @property string $external_id
 * @property int|null $online_order_id
 * @property string $status
 * @property string|null $reason
 */
class MarketplaceOrder extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const IMPORTED = 'imported';

    public const REFUSED = 'refused';

    protected $table = 'commerce_marketplace_orders';

    protected $fillable = ['company_id', 'link_id', 'external_id', 'online_order_id', 'status', 'reason', 'lines'];

    protected function casts(): array
    {
        return ['lines' => 'array'];
    }

    /** @return BelongsTo<MarketplaceLink, $this> */
    public function link(): BelongsTo
    {
        return $this->belongsTo(MarketplaceLink::class, 'link_id');
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function onlineOrder(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }
}
