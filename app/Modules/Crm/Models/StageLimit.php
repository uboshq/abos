<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ধাপে কত দিন পর সতর্ক (০ = কখনো না), আর পরের কাজ ঠিক থাকা চাই কি না ([[DealAlerts]])। */
class StageLimit extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_stage_limits';

    protected $fillable = ['company_id', 'stage_id', 'stale_days', 'needs_next_step'];

    protected $casts = ['stale_days' => 'integer', 'needs_next_step' => 'boolean'];
}
