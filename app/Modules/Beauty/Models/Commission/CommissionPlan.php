<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Commission;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি কমিশন — পরিকল্পনা: নিয়ম json ([[CommissionEngine]] পড়ে) — service/product {type: percent|fixed, value}, per_service, tiers, target, rebook_bonus। */
class CommissionPlan extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_commission_plans';

    protected $fillable = ['company_id', 'name', 'rules', 'active'];

    protected function casts(): array
    {
        return ['rules' => 'array', 'active' => 'boolean'];
    }
}
