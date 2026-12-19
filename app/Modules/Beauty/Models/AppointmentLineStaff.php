<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — বুকিংয়ের এক লাইনে কোন কর্মীর কত ভাগ (দুজনে মিলে এক সেবা)।
 */
class AppointmentLineStaff extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_appointment_line_staff';

    /** money and shares come back as exact decimal strings, never a float */
    protected function casts(): array
    {
        return ['share_percent' => 'decimal:2'];
    }

    protected $guarded = ['id', 'public_id', 'company_id'];
}
