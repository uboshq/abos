<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\User;
use App\Modules\Sales\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ৯ — একটা একত্র করার খাতা: বাদ পড়া লিড আগে কেমন ছিল, রাখা লিডে কোন ঘর এল, কয়টা কী সরল।
 *
 * @property array<string, mixed> $dropped_before
 * @property array<string, mixed> $filled
 * @property array<string, int> $moved
 */
class LeadMerge extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'crm_lead_merges';

    protected $fillable = ['company_id', 'branch_id', 'kept_lead_id', 'dropped_lead_id', 'dropped_no', 'dropped_before', 'filled', 'moved', 'merged_by', 'merged_at'];

    protected function casts(): array
    {
        return ['dropped_before' => 'array', 'filled' => 'array', 'moved' => 'array', 'merged_at' => 'immutable_datetime'];
    }

    public function kept(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'kept_lead_id')->withoutGlobalScopes();
    }

    public function dropped(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'dropped_lead_id')->withoutGlobalScopes();
    }

    public function mergedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'merged_by');
    }
}
