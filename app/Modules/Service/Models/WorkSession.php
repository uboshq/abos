<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** ⭐ ফাঁক ৭৬ (CRM রিভিউ) — কাজের ঘড়ির একবার চালু থেকে থামা: কোন টেকনিশিয়ান, কোন কাজ, কখন। কেবল যোগ হয়, বদলায় না। */
class WorkSession extends Model
{
    use HasPublicId;
    use IsAudited;
    use BelongsToCompany;

    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    protected $table = 'svc_work_sessions';

    /** ⭐ ফাঁক ১৮৮ — ঘড়ি থামানোর কারণ */
    public const STOP_REASONS = ['break', 'waiting_parts', 'customer_call', 'other_job', 'end_of_day', 'other'];

    protected $fillable = ['company_id', 'job_card_id', 'technician_id', 'started_at', 'ended_at', 'minutes', 'stop_reason'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
