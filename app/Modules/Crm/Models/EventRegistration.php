<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ইভেন্টে একজনের নাম লেখানো ([[Events]]) — registered → attended / no_show / cancelled।
 */
class EventRegistration extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    public const STATUSES = ['registered', 'attended', 'no_show', 'cancelled'];

    protected $table = 'crm_event_registrations';

    protected $fillable = ['company_id', 'event_id', 'lead_id', 'name', 'phone', 'email', 'code', 'status', 'cancel_token_hash', 'attended_at'];

    protected $hidden = ['cancel_token_hash'];

    protected function casts(): array
    {
        return ['attended_at' => 'datetime'];
    }
}
