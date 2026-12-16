<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ S6 — যন্ত্র আনা (pickup) বা দিয়ে আসা (drop): ঠিকানা, দিন, সময়, কে যাবেন, খরচ, ফল */
class Trip extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PICKUP = 'pickup';

    public const DROP = 'drop';

    public const KINDS = [self::PICKUP, self::DROP];

    public const PLANNED = 'planned';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::PLANNED, self::DONE, self::FAILED, self::CANCELLED];

    protected $table = 'svc_job_trips';

    protected $fillable = ['company_id', 'job_card_id', 'kind', 'address', 'contact_phone', 'scheduled_on', 'slot', 'rider',
        'state', 'fee', 'note', 'done_at', 'done_by', 'created_by'];

    protected function casts(): array
    {
        return ['scheduled_on' => 'date', 'done_at' => 'datetime', 'fee' => 'decimal:4'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    /** ⓘ বিলে ওঠে: পরিকল্পিত বা হয়ে যাওয়া যাত্রার খরচ; বাতিল বা ব্যর্থ নয় */
    public function billable(): bool
    {
        return in_array($this->state, [self::PLANNED, self::DONE], true) && bccomp((string) $this->fee, '0', 4) > 0;
    }
}
