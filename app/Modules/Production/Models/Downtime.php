<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ কাজের জায়গা বন্ধের সময় — বিকল বা সার্ভিস ([[Maintenance]]; প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬)। শেষ না লেখা বিকল এখনো চলছে।
 *   ধারণক্ষমতার ক্যালেন্ডার সেই দিনের মিনিট কাটে; OEE-তে বিকল "সময়ের" ক্ষতি, সার্ভিস পরিকল্পিত (সময় থেকেই বাদ)।
 *
 * @property \Illuminate\Support\Carbon $starts_at
 * @property \Illuminate\Support\Carbon|null $ends_at
 */
class Downtime extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const BREAKDOWN = 'breakdown';

    public const MAINTENANCE = 'maintenance';

    public const KINDS = [self::BREAKDOWN, self::MAINTENANCE];

    protected $table = 'prd_downtimes';

    protected $fillable = ['company_id', 'work_center_id', 'kind', 'plan_id', 'starts_at', 'ends_at', 'reason', 'created_by', 'ended_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** @return BelongsTo<WorkCenter, $this> */
    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id')->withTrashed();
    }

    /** @return BelongsTo<MaintenancePlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(MaintenancePlan::class, 'plan_id');
    }

    public function isOpen(): bool
    {
        return $this->ends_at === null;
    }

    /** ⓘ কোম্পানির কাগজ — কাজের জায়গা কোম্পানির */
    public function auditBranchId(): ?int
    {
        return null;
    }
}
