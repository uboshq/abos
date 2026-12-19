<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * ⭐ D5ঙ — নিয়মিত অর্ডার ([[Subscriptions]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $customer_id
 * @property int $every_days
 * @property Carbon $next_on
 * @property string $fulfilment
 * @property string $pay_mode
 * @property string $status
 * @property int $fails
 * @property string|null $last_error
 * @property int|null $last_order_id
 * @property Carbon|null $last_run_on
 */
class Subscription extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const CANCELLED = 'cancelled';

    /** ⓘ বেছে নেওয়ার দিন — সপ্তাহে, দুই সপ্তাহে, মাসে */
    public const EVERY = [7, 14, 30];

    /** ⓘ টানা এতবার না বসলে থামে, ক্রেতাকে SMS */
    public const MAX_FAILS = 3;

    protected $table = 'commerce_subscriptions';

    protected $fillable = [
        'company_id', 'storefront_id', 'customer_id', 'every_days', 'next_on', 'fulfilment', 'pay_mode',
        'ship_name', 'ship_phone', 'ship_address', 'ship_area', 'status', 'fails', 'last_error', 'last_order_id', 'last_run_on',
    ];

    protected function casts(): array
    {
        return ['next_on' => 'date', 'last_run_on' => 'date', 'every_days' => 'integer', 'fails' => 'integer'];
    }

    /** @return HasMany<SubscriptionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SubscriptionLine::class, 'subscription_id');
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

    /** @return BelongsTo<OnlineOrder, $this> */
    public function lastOrder(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'last_order_id');
    }
}
