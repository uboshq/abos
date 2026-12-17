<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\MasterData\Models\OpportunityStage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** একটা ধাপ বদল — কোথা থেকে কোথায়, কে, কখন, আগের ধাপে কত দিন ([[StageGates]])। */
class StageMove extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_stage_moves';

    protected $fillable = ['company_id', 'opportunity_id', 'from_stage_id', 'to_stage_id', 'moved_by', 'moved_at', 'days_in_from'];

    protected $casts = ['moved_at' => 'datetime', 'days_in_from' => 'integer'];

    public function fromStage(): BelongsTo
    {
        return $this->belongsTo(OpportunityStage::class, 'from_stage_id')->withTrashed();
    }

    public function toStage(): BelongsTo
    {
        return $this->belongsTo(OpportunityStage::class, 'to_stage_id')->withTrashed();
    }
}
