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
 * ⭐ B2B প্রতিষ্ঠানের একজন লোক ([[TradeMembers]])।
 *
 * @property int $id
 * @property int $branch_id
 * @property int $customer_id
 * @property string $name
 * @property string $phone
 * @property string $role
 * @property string|null $order_limit
 * @property bool $is_active
 */
class TradeMember extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    public const BUYER = 'buyer';

    public const APPROVER = 'approver';

    public const ROLES = [self::BUYER, self::APPROVER];

    /** ⓘ এক প্রতিষ্ঠানে সর্বোচ্চ কতজন */
    public const MAX_PER_CUSTOMER = 50;

    protected $table = 'commerce_trade_members';

    protected $fillable = ['company_id', 'branch_id', 'customer_id', 'name', 'phone', 'role', 'order_limit', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['order_limit' => 'decimal:2', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function approves(): bool
    {
        return $this->role === self::APPROVER;
    }
}
