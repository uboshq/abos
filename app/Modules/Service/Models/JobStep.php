<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১৭১ — জবের একটা করণীয় ধাপ: নাম, ক্রম, কে কবে শেষ করল। */
class JobStep extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ এক জবে সবচেয়ে বেশি এতগুলো ধাপ */
    public const MAX = 30;

    protected $table = 'svc_job_steps';

    protected $fillable = ['company_id', 'job_card_id', 'title', 'position', 'done_at', 'done_by', 'created_by'];

    protected function casts(): array
    {
        return ['done_at' => 'datetime', 'position' => 'integer'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'done_by');
    }

    public function isDone(): bool
    {
        return $this->done_at !== null;
    }
}
