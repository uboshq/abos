<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ⭐ বন্ধের দিন — পুরো কারখানা (work_center_id null: সরকারি ছুটি) বা এক মেশিন/লাইন (মেরামত, বিদ্যুৎ নেই)।
 *   ধারণক্ষমতার ক্যালেন্ডার সেদিন ঐ জায়গায় শূন্য ঘণ্টা ধরে ([[CapacityPlan]]; SAP-এর factory calendar, D365/Odoo-র leaves)।
 *
 * @property Carbon $closed_on
 */
class WorkCenterClosure extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'prd_work_center_closures';

    protected $fillable = ['company_id', 'work_center_id', 'closed_on', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['closed_on' => 'date'];
    }

    /** @return BelongsTo<WorkCenter, $this> */
    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id')->withTrashed();
    }

    /** ⓘ কোম্পানির মাস্টার — শাখার নয় */
    public function auditBranchId(): ?int
    {
        return null;
    }
}
