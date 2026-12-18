<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * গ্রাহকের নেওয়া একটা সময় ([[Bookings]]) — booked → cancelled; সাথে CRM-এর meeting কাজ।
 */
class Booking extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use ScopedToUserBranch;
    use HasPublicId;

    public const BOOKED = 'booked';

    public const CANCELLED = 'cancelled';

    protected $table = 'crm_bookings';

    protected $fillable = ['company_id', 'branch_id', 'page_id', 'activity_id', 'lead_id', 'name', 'phone', 'email', 'note', 'starts_at', 'ends_at',
        'status', 'cancel_token_hash', 'ip_hash', 'cancelled_at'];

    protected $hidden = ['cancel_token_hash', 'ip_hash'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
