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

    /** Beauty digital D7 - the company's webhooks hear every booking and each step, whatever path made it (after the commit) */
    protected static function booted(): void
    {
        static::created(fn (self $a) => \App\Modules\Beauty\Services\Digital\BeautyWebhooks::created($a));
        static::updated(function (self $a): void {
            if ($a->wasChanged('state')) {
                \App\Modules\Beauty\Services\Digital\BeautyWebhooks::moved($a);
            }
        });
    }
}
