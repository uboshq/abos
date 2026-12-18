<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * নিয়মে চলা কাজ — ঘটনা, শর্ত, কাজ ([[Workflows]])।
 */
class Workflow extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_workflows';

    protected $fillable = ['company_id', 'name', 'trigger', 'conditions', 'actions', 'wait_days', 'sort_order', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['conditions' => 'array', 'actions' => 'array', 'sort_order' => 'integer', 'wait_days' => 'integer', 'is_active' => 'boolean'];
    }
}
