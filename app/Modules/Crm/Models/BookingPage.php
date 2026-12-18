<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * একজন বিক্রয়কর্মীর বুকিং লিংক ([[Bookings]])। ⓘ টোকেনই খোলা লিংকের চাবি; বন্ধ লিংকে নতুন সময় নেওয়া যায় না।
 */
class BookingPage extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use ScopedToUserBranch;
    use HasPublicId;

    protected $table = 'crm_booking_pages';

    protected $fillable = ['company_id', 'branch_id', 'owner_user_id', 'title', 'token', 'duration_minutes', 'buffer_minutes', 'weekdays',
        'day_start', 'day_end', 'notice_hours', 'horizon_days', 'per_day_limit', 'location', 'is_active', 'created_by'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['weekdays' => 'array', 'duration_minutes' => 'integer', 'buffer_minutes' => 'integer', 'notice_hours' => 'integer',
            'horizon_days' => 'integer', 'per_day_limit' => 'integer', 'is_active' => 'boolean'];
    }

    /** ⛔ বাইরের লিংকের চাবি অডিটে নয় — AuditEngine $hidden মানে না */
    public function auditIgnores(): array
    {
        return ['token'];
    }
}
