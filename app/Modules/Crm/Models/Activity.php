<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * একটা কাজ — মিটিং, ফোন, করণীয় বা ভিজিট ([[Activities]])। status: open, done, cancelled।
 */
class Activity extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'crm_activities';

    protected $fillable = ['company_id', 'branch_id', 'kind', 'subject', 'due_at', 'duration_minutes', 'location', 'call_direction', 'owner_user_id', 'lead_id', 'customer_id', 'opportunity_id', 'quotation_id', 'status', 'outcome', 'done_at', 'description', 'followup_run_id', 'followup_step_no', 'created_by'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime', 'duration_minutes' => 'integer', 'followup_step_no' => 'integer'];
    }
}
