<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ S6 ধাপ ৩ — মাঠের সেবা: গ্রাহকের ঠিকানায় একটা যাওয়া ([[FieldService]])।
 * ⓘ পরিকল্পিত → পথে → পৌঁছেছেন → শেষ (গ্রাহকের সই) / ব্যর্থ (কারণ) / বাতিল।
 */
class FieldVisit extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    public const PLANNED = 'planned';

    public const ON_THE_WAY = 'on_the_way';

    public const ARRIVED = 'arrived';

    public const DONE = 'done';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const OPEN = [self::PLANNED, self::ON_THE_WAY, self::ARRIVED];

    public const STATES = [self::PLANNED, self::ON_THE_WAY, self::ARRIVED, self::DONE, self::FAILED, self::CANCELLED];

    protected $table = 'svc_field_visits';

    protected $fillable = ['company_id', 'branch_id', 'job_card_id', 'technician_id', 'address', 'contact_phone', 'latitude', 'longitude',
        'scheduled_at', 'duration_minutes', 'state', 'purpose', 'created_by', 'surcharge', 'surcharge_reason', 'penalty', 'penalty_reason', 'travel_minutes', 'travel_km'];

    /** ⓘ সইয়ের ছবি বড় — তালিকা/অডিটে লাগে না */
    protected $hidden = ['signature'];

    protected function casts(): array
    {
        return ['checks' => 'array', 'photo_ids' => 'array', 'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'arrived_at' => 'datetime', 'finished_at' => 'datetime',
            'duration_minutes' => 'integer', 'surcharge' => 'decimal:4', 'penalty' => 'decimal:4',
            'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'travel_km' => 'decimal:1'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    /** ⭐ ফাঁক ২৩২ — কোন ভিজিটের পরে আবার যাওয়া */
    public function revisitOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revisit_of_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<self, $this> */
    public function revisits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(self::class, 'revisit_of_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->state, self::OPEN, true);
    }

    /** ⓘ মানচিত্রের লিংক — অক্ষাংশ/দ্রাঘিমাংশ থাকলে সেটা, নইলে ঠিকানা দিয়ে খোঁজা (Google Maps-এর সাধারণ লিংক, চাবি লাগে না) */
    public function mapUrl(): string
    {
        $query = $this->latitude !== null && $this->longitude !== null
            ? $this->latitude.','.$this->longitude
            : (string) $this->address;

        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($query);
    }
}
