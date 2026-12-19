<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১২ — একজন গ্রাহকের শেষ স্বাস্থ্য-ছবি ([[CustomerHealth]])।
 *
 * @property list<array{code: string, points: int}> $reasons
 */
class CustomerHealthRow extends Model
{
    use ScopedToUserDealers;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'crm_customer_health';

    protected $fillable = ['company_id', 'branch_id', 'customer_id', 'score', 'band', 'previous_band', 'reasons', 'band_changed_at', 'computed_at'];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'score' => 'integer', 'band_changed_at' => 'immutable_datetime', 'computed_at' => 'immutable_datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }
}
