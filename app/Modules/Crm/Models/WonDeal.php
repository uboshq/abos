<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\ScopedToUserDealers;
use Illuminate\Database\Eloquent\Model;

/**
 * জেতা চুক্তি — গৃহীত কোটেশন, CRM-এর নিজের খাতায় ([[WonDeals]])। status: waiting, ordered, cancelled।
 */
class WonDeal extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use ScopedToUserDealers;

    protected $table = 'crm_won_deals';

    protected $fillable = ['company_id', 'branch_id', 'quotation_id', 'customer_id', 'opportunity_id', 'won_on', 'total', 'status', 'sales_order_id', 'handed_over_at', 'last_refusal', 'won_by'];

    protected function casts(): array
    {
        return ['won_on' => 'date', 'handed_over_at' => 'datetime', 'total' => 'decimal:4'];
    }
}
