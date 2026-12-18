<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * একটা ভাগ — নিয়মে (dynamic) বা হাতে বাছা (static) গ্রাহকের দল ([[Segments]]).
 */
class Segment extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_segments';

    protected $fillable = ['company_id', 'name', 'kind', 'rules', 'last_count', 'counted_at', 'retired_at', 'created_by'];

    protected function casts(): array
    {
        return ['rules' => 'array', 'last_count' => 'integer', 'counted_at' => 'datetime', 'retired_at' => 'datetime'];
    }
}
