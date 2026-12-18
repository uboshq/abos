<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** একটা সতর্কতা — কোন ডিল, কেন (stale / no_next_step), কত দিন, কাকে, কবে ([[DealAlerts]])। */
class DealAlert extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const STALE = 'stale';

    public const NO_NEXT_STEP = 'no_next_step';

    protected $table = 'crm_deal_alerts';

    protected $fillable = ['company_id', 'opportunity_id', 'stage_id', 'reason', 'days', 'told_user_id', 'alerted_on'];

    protected $casts = ['alerted_on' => 'date', 'days' => 'integer'];
}
