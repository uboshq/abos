<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ CRM তৃতীয় ফাঁক ১৩ — এক মাসের একটা কাজের লক্ষ্য ([[ActivityGoals]]) */
class ActivityGoal extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_activity_goals';

    protected $fillable = ['company_id', 'user_id', 'month', 'metric', 'target', 'set_by'];

    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'target' => 'integer'];
    }
}
