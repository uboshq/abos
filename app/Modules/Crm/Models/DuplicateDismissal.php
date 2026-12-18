<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * "এই দুই লিড এক মানুষ নয়" — একবার বলা হলে জোড়াটা আর দেখানো হয় না ([[LeadDuplicates]]).
 */
class DuplicateDismissal extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_duplicate_dismissals';

    public $timestamps = false;

    protected $fillable = ['company_id', 'first_lead_id', 'second_lead_id', 'dismissed_by', 'dismissed_at'];

    protected function casts(): array
    {
        return ['dismissed_at' => 'datetime'];
    }
}
