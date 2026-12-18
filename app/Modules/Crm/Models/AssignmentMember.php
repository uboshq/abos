<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * বণ্টনের নিয়মের একজন সদস্য, পালার ক্রমসহ।
 */
class AssignmentMember extends Model
{
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'crm_lead_assignment_members';

    protected $fillable = ['company_id', 'rule_id', 'user_id', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }
}
