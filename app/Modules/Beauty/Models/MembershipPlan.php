<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি B3 — সদস্যপদের ছাঁচ — মেয়াদ (মাস/ত্রৈমাসিক/বছর), দাম, সুবিধা ([[BeautyPrepaidStore]])।
 */
class MembershipPlan extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_membership_plans';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'benefits' => 'array', 'priority_booking' => 'boolean', 'is_active' => 'boolean'];
    }
}
