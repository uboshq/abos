<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১৮৯ — একজন কর্মী একটা জব নজরে রাখেন; ধাপ বদলালে খবর ([[TellTheJobWatchers]])। */
class JobWatcher extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ এক জবে সবচেয়ে বেশি এতজন */
    public const MAX = 20;

    protected $table = 'svc_job_watchers';

    protected $fillable = ['company_id', 'job_card_id', 'user_id'];

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
