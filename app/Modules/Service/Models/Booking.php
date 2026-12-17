<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ অনলাইনে মেরামতের অনুরোধ ([[BookingDesk]])। ⓘ নতুন → নেওয়া (জব বাঁধা) / না (কারণ সহ)।
 * ⓘ শাখায় সীমা নেই — অনুরোধ আসে কোম্পানির পাতায়; যে শাখা নেয় তার জব।
 */
class Booking extends Model
{
    use BelongsToCompany;

    // ⭐ হেডারের শাখা তালিকাও ছাঁকে ([[ListedInViewedBranch]]; Service পাতার ফাঁক, ১৮ ডিসেম্বর ২০২৬)
    use ListedInViewedBranch;
    use HasPublicId;
    use IsAudited;

    public const NEW = 'new';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const STATES = [self::NEW, self::ACCEPTED, self::DECLINED];

    public const SLOTS = ['morning', 'afternoon', 'evening'];

    protected $table = 'svc_bookings';

    protected $fillable = ['company_id', 'branch_id', 'name', 'phone', 'device_type', 'brand', 'model', 'problem', 'preferred_on',
        'preferred_slot', 'home_visit', 'address', 'state', 'decline_reason', 'job_card_id', 'handled_by', 'handled_at', 'ip'];

    protected function casts(): array
    {
        return ['preferred_on' => 'date', 'home_visit' => 'boolean', 'handled_at' => 'datetime'];
    }

    /** @return BelongsTo<JobCard, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function isNew(): bool
    {
        return $this->state === self::NEW;
    }
}
