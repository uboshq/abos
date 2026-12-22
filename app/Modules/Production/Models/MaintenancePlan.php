<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ⭐ নিয়মিত সার্ভিসের ছক — এক কাজের জায়গায় প্রতি N দিনে বা N ঘণ্টা চলার পরে ([[Maintenance]]; প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬)।
 *   দুটো দিলে যেটা আগে আসে। ⓘ মোছা নেই, বন্ধ আছে।
 *
 * @property Carbon|null $last_done_on
 */
class MaintenancePlan extends Model
{
    use BelongsToCompany;
    use HasActiveState;
    use HasPublicId;
    use IsAudited;

    protected $table = 'prd_maintenance_plans';

    protected $fillable = ['company_id', 'work_center_id', 'name', 'every_days', 'every_run_hours', 'duration_minutes', 'last_done_on', 'is_active', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['every_days' => 'integer', 'every_run_hours' => 'decimal:2', 'duration_minutes' => 'integer', 'last_done_on' => 'date', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<WorkCenter, $this> */
    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id')->withTrashed();
    }

    /** ⓘ কোম্পানির মাস্টার — শাখার নয় */
    public function auditBranchId(): ?int
    {
        return null;
    }
}
