<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * অগ্রাধিকার প্রতি প্রথম উত্তর আর সমাধানের ঘণ্টা — কোম্পানির নিজের ([[TicketDesk::hours()]])।
 */
class SlaPolicy extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_sla_policies';

    protected $fillable = ['company_id', 'priority', 'first_response_hours', 'resolve_hours'];

    protected function casts(): array
    {
        return ['first_response_hours' => 'integer', 'resolve_hours' => 'integer'];
    }
}
