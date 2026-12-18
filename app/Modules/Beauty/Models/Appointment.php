<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — একটা বুকিং — অবস্থা কেবল AppointmentFlow বদলায়; সময় UTC-তে।
 */
class Appointment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_appointments';

    protected $guarded = ['id', 'public_id', 'company_id'];
}
