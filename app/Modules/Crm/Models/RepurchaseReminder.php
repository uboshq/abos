<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/** ⭐ CRM পঞ্চম ফাঁক ৩২ — একটা কেনার জন্য একবারের মনে করানো, আর তার কাজ ([[Repurchase::run()]]) */
class RepurchaseReminder extends Model
{
    use ScopedToUserDealers;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    use ScopedToUserBranch;

    protected $table = 'crm_repurchase_reminders';

    protected $fillable = ['company_id', 'branch_id', 'rule_id', 'customer_id', 'bought_on', 'activity_id'];

    protected function casts(): array
    {
        return ['bought_on' => 'immutable_date', 'rule_id' => 'integer', 'customer_id' => 'integer', 'activity_id' => 'integer'];
    }
}
