<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * বছরের লক্ষ্য আর বাজেটের একটা সংস্করণ (নমুনা v3 পর্দা ১০, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ অনুমোদিত হলে তালা ([[isLocked()]]) — সারি আর বদলায় না; বদলাতে নতুন সংস্করণ ([[TargetPlans::newVersion()]]),
 *    আগেরটা যেমন ছিল তেমনই থাকে। ⓘ বছরের "চালু" সংস্করণ = সবচেয়ে বড় নম্বরের অনুমোদিত সংস্করণ।
 *
 * @property int $id
 * @property int $company_id
 * @property int $year
 * @property int $version
 * @property string $status
 * @property int|null $supersedes_id
 * @property string|null $note
 * @property \Illuminate\Support\Carbon|null $submitted_at
 * @property \Illuminate\Support\Carbon|null $decided_at
 * @property int|null $decided_by
 */
class TargetPlan extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const STATUSES = ['draft', 'submitted', 'approved', 'returned', 'rejected'];

    protected $table = 'si_target_plans';

    protected $fillable = ['year', 'version', 'note', 'supersedes_id'];

    protected function casts(): array
    {
        return ['year' => 'integer', 'version' => 'integer', 'submitted_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return HasMany<TargetLine, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(TargetLine::class, 'plan_id');
    }

    /** @return HasMany<BudgetLine, $this> */
    public function budgets(): HasMany
    {
        return $this->hasMany(BudgetLine::class, 'plan_id');
    }

    /** @return BelongsTo<TargetPlan, $this> */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** অনুমোদিত বা অপেক্ষায় — সারি বদলায় না */
    public function isLocked(): bool
    {
        return in_array($this->status, ['submitted', 'approved'], true);
    }
}
