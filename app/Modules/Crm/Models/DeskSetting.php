<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * টিকিট ডেস্কের কোম্পানি-সারি: সতর্ক করার ভাগ (%) আর তত্ত্বাবধায়ক ([[SlaWatch]])।
 */
class DeskSetting extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_desk_settings';

    /* ⓘ anger_* — পঞ্চম ফাঁক ৩৬, রাগ বাড়লে সতর্কতা ([[AngerWatch]]) */
    protected $fillable = ['company_id', 'warn_percent', 'supervisor_user_id', 'skill_wait_minutes', 'anger_repeat_count', 'anger_repeat_days', 'anger_words'];

    protected function casts(): array
    {
        return ['warn_percent' => 'integer', 'skill_wait_minutes' => 'integer', 'anger_repeat_count' => 'integer', 'anger_repeat_days' => 'integer'];
    }
}
