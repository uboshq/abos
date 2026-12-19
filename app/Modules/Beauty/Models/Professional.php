<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — পেশাদার কর্মী — HR-এর কর্মী, বুকিংয়ের মুখ; স্তর (জুনিয়র/সিনিয়র/মাস্টার) আর নিয়োগের ধরন (staff/chair_rental/freelance)।
 */
class Professional extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_professionals';

    protected $guarded = ['id', 'public_id', 'company_id'];
}
