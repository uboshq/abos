<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use Illuminate\Database\Eloquent\Model;

/**
 * সেবা চুক্তি (AMC) — গ্রাহক কী পাবেন, কত দিন ([[ServiceContracts]])। status: draft, active, expired, cancelled। ⛔ শাখার গ্রাহক।
 */
class ServiceContract extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserDealers;

    protected $table = 'crm_service_contracts';

    protected $fillable = ['company_id', 'branch_id', 'document_no', 'customer_id', 'title', 'starts_on', 'ends_on', 'status', 'value', 'bill_every', 'owner_user_id', 'visits_per_year', 'tickets_limit', 'parts_covered', 'labour_covered', 'auto_renew', 'renewal_of_id', 'renewal_told_at', 'notes', 'cancel_reason', 'created_by'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'renewal_told_at' => 'datetime', 'visits_per_year' => 'integer', 'tickets_limit' => 'integer', 'parts_covered' => 'boolean', 'labour_covered' => 'boolean', 'auto_renew' => 'boolean'];
    }
}
