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

/**
 * ⭐ D5ছ — একজন নতুন ক্রেতা কার লিংকে এলেন, কোন প্রথম অর্ডারে, পুরস্কার হলো কি না ([[Referrals]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $referrer_id
 * @property int $customer_id
 * @property int $online_order_id
 * @property string $status
 * @property string|null $amount
 * @property string|null $reason
 */
class Referral extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    public const PENDING = 'pending';

    public const REWARDED = 'rewarded';

    public const VOID = 'void';

    protected $table = 'commerce_referrals';

    protected $fillable = ['company_id', 'storefront_id', 'referrer_id', 'customer_id', 'online_order_id', 'status', 'amount', 'gift_card_id', 'invoice_id', 'reason', 'decided_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referrer_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }
}
