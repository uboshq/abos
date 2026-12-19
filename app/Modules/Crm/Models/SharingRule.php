<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ CRM পঞ্চম ফাঁক ৩৮ — এক দলের ডিল আরেক দলের কাছে, একটা শাখার ভেতরে ([[SharingRules]]) */
class SharingRule extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    use ScopedToUserBranch;

    public const ACCESS = ['view', 'edit'];

    protected $table = 'crm_sharing_rules';

    protected $fillable = ['company_id', 'branch_id', 'from_territory_id', 'to_territory_id', 'access', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'from_territory_id' => 'integer', 'to_territory_id' => 'integer', 'branch_id' => 'integer'];
    }

    /** @return BelongsTo<Territory, $this> */
    public function fromTeam(): BelongsTo
    {
        return $this->belongsTo(Territory::class, 'from_territory_id');
    }

    /** @return BelongsTo<Territory, $this> */
    public function toTeam(): BelongsTo
    {
        return $this->belongsTo(Territory::class, 'to_territory_id');
    }
}
