<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * বণ্টনের নিয়মের একজন সদস্য, পালার ক্রমসহ।
 */
class AssignmentMember extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_lead_assignment_members';

    /* ⓘ max_open — পঞ্চম ফাঁক ৩৭: একসাথে কয়টা খোলা লিড; খালি = সীমা নেই */
    protected $fillable = ['company_id', 'rule_id', 'user_id', 'sort_order', 'max_open'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'max_open' => 'integer'];
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Models\User, $this> */
    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}
