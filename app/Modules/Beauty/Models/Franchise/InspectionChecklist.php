<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Franchise;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ বিউটি ফ্র্যাঞ্চাইজ — পরিদর্শনের চেকলিস্ট: প্রশ্ন আর ভার ([{text, weight}])। */
class InspectionChecklist extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_inspection_checklists';

    protected $fillable = ['company_id', 'name', 'items', 'active'];

    protected function casts(): array
    {
        return ['items' => 'array', 'active' => 'boolean'];
    }
}
