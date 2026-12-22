<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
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
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;
    use HasPublicId;
    use IsAudited;

    public const NEW = 'new';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    /** ⭐ ফাঁক ৩৯ — গ্রাহক নিজে লিংক থেকে বাতিল করলেন */
    public const CANCELLED = 'cancelled';

    public const STATES = [self::NEW, self::ACCEPTED, self::DECLINED, self::CANCELLED];

    public const SLOTS = ['morning', 'afternoon', 'evening'];

    protected $table = 'svc_bookings';

    protected $fillable = ['company_id', 'branch_id', 'name', 'phone', 'device_type', 'brand', 'model', 'problem', 'preferred_on',
        'preferred_slot', 'home_visit', 'address', 'state', 'decline_reason', 'job_card_id', 'handled_by', 'handled_at', 'ip', 'manage_token', 'cancelled_at', 'reminded_at', 'walk_in', 'sms_locale'];

    /** ⛔ লিংকের চাবি — পর্দায়, JSON-এ বা অডিটে নয় */
    protected $hidden = ['manage_token'];

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['manage_token'];
    }

    protected function casts(): array
    {
        return ['preferred_on' => 'date', 'home_visit' => 'boolean', 'walk_in' => 'boolean', 'handled_at' => 'datetime', 'cancelled_at' => 'datetime', 'reminded_at' => 'datetime'];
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
