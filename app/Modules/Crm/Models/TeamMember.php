<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ CRM দ্বিতীয় ফাঁক ১০ — সুযোগের বা গ্রাহকের দলের একজন ([[Teams]]) */
class TeamMember extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const ROLES = ['sales_engineer', 'executive_sponsor', 'pre_sales', 'support', 'finance', 'other'];

    public const ACCESS = ['read', 'edit'];

    protected $table = 'crm_team_members';

    protected $fillable = ['company_id', 'opportunity_id', 'customer_id', 'user_id', 'role', 'access', 'added_by'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
