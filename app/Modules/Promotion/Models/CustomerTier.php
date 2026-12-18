<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ কোন গ্রাহক কোন স্তরে — `auto` নিজে ওঠানামা করে ([[MemberTiers::recalculate()]]); `manual` সইয়ে বসানো, নিজে নড়ে না।
 */
class CustomerTier extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use IsAudited;

    public const AUTO = 'auto';

    public const MANUAL = 'manual';

    protected $table = 'promotion_customer_tiers';

    protected $fillable = ['company_id', 'customer_id', 'tier_id', 'source', 'spend_12m', 'since'];

    protected function casts(): array
    {
        return ['spend_12m' => 'decimal:4', 'since' => 'datetime'];
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(MemberTier::class, 'tier_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id')->withoutGlobalScopes();
    }
}
