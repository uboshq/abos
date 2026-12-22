<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Franchise;

use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি ফ্র্যাঞ্চাইজ — শাখার মান-পরিদর্শন: চেকলিস্টের হ্যাঁ/না আর ভার ধরে স্কোর। */
class Inspection extends Model
{
    use ScopedToUserBranch;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_inspections';

    protected $fillable = ['company_id', 'agreement_id', 'branch_id', 'checklist_id', 'answers', 'score', 'note', 'inspected_by', 'inspected_at'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'score' => 'decimal:2', 'inspected_at' => 'datetime'];
    }

    public function checklist(): BelongsTo
    {
        return $this->belongsTo(InspectionChecklist::class, 'checklist_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Branch::class);
    }
}
