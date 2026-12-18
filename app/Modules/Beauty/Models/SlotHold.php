<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — দ্বৈত বুকিংয়ের দেয়াল — প্রতি ৫ মিনিটের ঘরে এক সারি, unique।
 */
class SlotHold extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_slot_holds';

    protected $guarded = ['id', 'public_id', 'company_id'];
}
