<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ প্রতিষ্ঠানের বাকির খাতা — কর্মীরা এর নামে সেবা নেন ([[\App\Modules\Beauty\Customers\CorporateAccounts]]; পরিকল্পনার সারি ৫৭)।
 */
class CorporateAccount extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_corporate_accounts';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'member_monthly_limit' => 'decimal:4'];
    }

    /**
     * The company (a customer) that holds the account. Company wall (and dealer wall) as the model has them, no branch wall; a removed customer keeps
     * its name on the account (withTrashed).
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withTrashed();
    }
}
