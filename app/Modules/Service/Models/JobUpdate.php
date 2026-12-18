<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১১৮ — বেঞ্চের একটা অগ্রগতি: টীকা, ৩টা পর্যন্ত ছবি, গ্রাহক দেখবেন কি না। */
class JobUpdate extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const MAX_PHOTOS = 3;

    protected $table = 'svc_job_updates';

    protected $fillable = ['company_id', 'job_card_id', 'note', 'photo_ids', 'for_customer', 'created_by'];

    protected function casts(): array
    {
        return ['photo_ids' => 'array', 'for_customer' => 'boolean'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
