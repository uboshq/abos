<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ কর্মীর ব্যক্তিগত ব্লক সময় — এই সময়ে ইঞ্জিন তাঁকে বসায় না ([[BeautyWorkingTime::professionalWindows()]])।
 */
class ProfessionalBlock extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_professional_blocks';

    protected $guarded = ['id', 'public_id', 'company_id'];
}
