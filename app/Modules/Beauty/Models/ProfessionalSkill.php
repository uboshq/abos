<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — কর্মীর দক্ষতা, স্তর আর সার্টিফিকেটের মেয়াদ।
 */
class ProfessionalSkill extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_professional_skills';

    protected $guarded = ['id', 'public_id', 'company_id'];
}
