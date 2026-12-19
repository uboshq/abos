<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * যিনি টিকিট ধরেন: একসাথে কয়টা (capacity) আর তাঁর দলনেতা ([[TicketRouting]], [[SlaWatch]])।
 */
class DeskMember extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_desk_members';

    protected $fillable = ['company_id', 'user_id', 'lead_user_id', 'capacity', 'skills', 'is_active'];

    protected function casts(): array
    {
        return ['capacity' => 'integer', 'skills' => 'array', 'is_active' => 'boolean'];
    }
}
