<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * জরিপের কোম্পানি-সারি: CSAT/NPS চালু, দেরি, কম নম্বর, ক্লান্তির দিন, মেয়াদ ([[Surveys]])।
 */
class SurveySetting extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_survey_settings';

    protected $fillable = ['company_id', 'csat_enabled', 'csat_delay_hours', 'csat_low_score', 'nps_enabled', 'nps_active_days', 'nps_per_year', 'nps_low_score', 'fatigue_days', 'expires_days'];

    protected function casts(): array
    {
        return ['csat_enabled' => 'boolean', 'nps_enabled' => 'boolean', 'csat_delay_hours' => 'integer', 'csat_low_score' => 'integer', 'nps_active_days' => 'integer', 'nps_per_year' => 'integer', 'nps_low_score' => 'integer', 'fatigue_days' => 'integer', 'expires_days' => 'integer'];
    }
}
