<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * মাসের একটা লক্ষ্য — লিফটিং ডিস্ট্রিবিউটর ধরে, সেকেন্ডারি SR ধরে (নমুনা v3 পর্দা ১০)।
 *
 * @property int $id
 * @property int $plan_id
 * @property int $month
 * @property string $kind
 * @property int|null $distributor_id
 * @property int|null $sr_member_id
 * @property string $amount
 */
class TargetLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const KINDS = ['lifting', 'secondary'];

    protected $table = 'si_target_lines';

    protected $fillable = ['plan_id', 'month', 'kind', 'distributor_id', 'sr_member_id', 'amount'];

    protected function casts(): array
    {
        return ['month' => 'integer', 'amount' => 'decimal:4'];
    }

    /** @return BelongsTo<TargetPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(TargetPlan::class, 'plan_id');
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<TeamMember, $this> */
    public function sr(): BelongsTo
    {
        return $this->belongsTo(TeamMember::class, 'sr_member_id');
    }
}
