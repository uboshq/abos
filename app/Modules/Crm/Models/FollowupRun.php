<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * একজন লিড বা গ্রাহকের ওপর একটা ধারার চলা। status: running, done, stopped।
 */
class FollowupRun extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'crm_followup_runs';

    protected $fillable = ['company_id', 'branch_id', 'sequence_id', 'lead_id', 'customer_id', 'owner_user_id', 'next_step_no', 'next_due_on', 'status', 'stop_reason'];

    protected function casts(): array
    {
        return ['next_step_no' => 'integer', 'next_due_on' => 'date'];
    }
}
