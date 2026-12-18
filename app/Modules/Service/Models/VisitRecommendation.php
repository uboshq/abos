<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ৩৫৩ — ভিজিটে টেকনিশিয়ানের পরামর্শ করা আর কোনো কাজ ([[FieldVisit]]); open → won বা declined। */
class VisitRecommendation extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const URGENCY = ['now', 'soon', 'later'];

    public const OPEN = 'open';

    public const WON = 'won';

    public const DECLINED = 'declined';

    protected $table = 'svc_visit_recommendations';

    protected $fillable = ['company_id', 'branch_id', 'field_visit_id', 'job_card_id', 'equipment_id', 'technician_id', 'work', 'est_amount', 'urgency',
        'state', 'decided_note', 'decided_at', 'decided_by', 'created_by'];

    protected function casts(): array
    {
        return ['est_amount' => 'decimal:4', 'decided_at' => 'datetime'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(FieldVisit::class, 'field_visit_id');
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
