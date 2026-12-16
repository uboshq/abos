<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * এক গ্রাহকের (এক শাখার এক ID-র) এখনকার স্তর — কেবল [[TierPlacement]] লেখে।
 *
 * @property int $customer_id
 * @property int|null $tier_id
 * @property bool $tier_pinned
 * @property \Illuminate\Support\Carbon|null $tier_since
 * @property \Illuminate\Support\Carbon|null $measured_on
 * @property string|null $sales
 * @property int|null $bills
 */
class CustomerStanding extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    /* ⓘ বিক্রয়কর্মী কেবল নিজের ডিলারের সারি দেখেন (⛔১৬) */
    use ScopedToUserDealers;

    protected $table = 'crm_customer_standings';

    protected $fillable = [
        'company_id', 'customer_id', 'tier_id', 'tier_pinned', 'tier_since', 'sales', 'bills', 'measured_on',
    ];

    protected function casts(): array
    {
        return [
            'tier_pinned' => 'boolean',
            'tier_since' => 'date',
            'measured_on' => 'date',
            'sales' => 'decimal:4',
            'bills' => 'integer',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<CustomerTier, $this> */
    public function tier(): BelongsTo
    {
        return $this->belongsTo(CustomerTier::class, 'tier_id');
    }
}
