<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১০৭ — কাজের সহকারী টেকনিশিয়ান; তাঁর ঘড়ি আলাদা ([[JobWorkflow::helperClock()]]), মিনিট কাজের মোটে আর নিজের টাইমশিটে */
class JobHelper extends Model
{
    use HasPublicId;
    use IsAudited;
    use BelongsToCompany;

    protected $table = 'svc_job_helpers';

    protected $fillable = ['company_id', 'job_card_id', 'technician_id', 'work_started_at'];

    protected function casts(): array
    {
        return ['work_started_at' => 'datetime'];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }
}
