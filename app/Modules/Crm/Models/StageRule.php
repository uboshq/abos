<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ধাপ + ঘর — এই ধাপে ঢুকতে ঘরটা ভরা চাই ([[StageGates]])। */
class StageRule extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_stage_rules';

    protected $fillable = ['company_id', 'stage_id', 'field'];
}
