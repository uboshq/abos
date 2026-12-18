<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * নতুন লিড কার হাতে যাবে — প্রথম যে নিয়ম মেলে ([[LeadAssignment]])। method: one_person, round_robin, least_loaded।
 */
class AssignmentRule extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_lead_assignment_rules';

    protected $fillable = ['company_id', 'name', 'sort_order', 'is_active', 'source', 'location_id', 'method', 'last_assigned_user_id'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<AssignmentMember, $this> পালার ক্রমে */
    public function members(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(AssignmentMember::class, 'rule_id')->orderBy('sort_order')->orderBy('id');
    }
}
