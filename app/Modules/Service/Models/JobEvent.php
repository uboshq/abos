<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⓘ জব কার্ডের ধাপ বদল — কে, কখন, আগের ধাপে কত মিনিট (TAT/SLA আর মাপকাঠির ভিত)। কেবল যোগ হয়, বদলায় না। */
class JobEvent extends Model
{
    use HasPublicId;
    use BelongsToCompany;

    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    protected $table = 'svc_job_events';

    protected $fillable = ['company_id', 'job_card_id', 'from_state', 'to_state', 'note', 'minutes_in_stage', 'technician_id', 'user_id', 'happened_at', 'for_customer', 'part_ask', 'part_qty', 'part_done_at', 'part_done_by'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime', 'for_customer' => 'boolean', 'part_done_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** ⭐ ফাঁক ১৮ — চাহিদার পাতায় কোন কাজের চাওয়া */
    public function job(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }
}
