<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/** ⭐ CRM তৃতীয় ফাঁক ১৭ — সুযোগের এক সারির এক মাসের আয় ([[RevenueSchedules]]) */
class RevenueSchedule extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'crm_revenue_schedules';

    protected $fillable = ['company_id', 'branch_id', 'opportunity_id', 'line_id', 'month', 'amount', 'created_by'];

    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'amount' => 'decimal:4'];
    }
}
