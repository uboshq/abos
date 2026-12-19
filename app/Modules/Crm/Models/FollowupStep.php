<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ধারার একটা ধাপ: আগের ধাপের কত দিন পরে কোন কাজ।
 */
class FollowupStep extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_followup_steps';

    protected $fillable = ['company_id', 'sequence_id', 'step_no', 'after_days', 'kind', 'subject', 'message_text'];

    protected function casts(): array
    {
        return ['step_no' => 'integer', 'after_days' => 'integer'];
    }
}
