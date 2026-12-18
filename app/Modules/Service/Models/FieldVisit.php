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

    /** ⭐ ফাঁক ৩০৭ — ব্যর্থ/বাতিলের কারণ-কোড (Salesforce FSM-এর "cannot complete reason") */
    public const FAIL_CODES = ['not_home', 'no_access', 'part_missing', 'wrong_address', 'weather', 'customer_cancelled', 'other'];

    public const STATES = [self::PLANNED, self::ON_THE_WAY, self::ARRIVED, self::DONE, self::FAILED, self::CANCELLED];

    protected $table = 'svc_field_visits';

    protected $fillable = ['company_id', 'branch_id', 'job_card_id', 'technician_id', 'address', 'contact_phone', 'latitude', 'longitude',
        'scheduled_at', 'duration_minutes', 'state', 'purpose', 'created_by', 'surcharge', 'surcharge_reason', 'penalty', 'penalty_reason', 'travel_minutes', 'travel_km', 'stop_no', 'trip_expense', 'trip_expense_note', 'reschedule_count', 'reschedule_reason', 'fail_code', 'reminded_for', 'safety', 'hazard_note', 'helper_technician_id', 'visit_rating', 'visit_comment', 'internal_note'];

    /** ⓘ সইয়ের ছবি বড় — তালিকা/অডিটে লাগে না */
    protected $hidden = ['signature'];

    protected function casts(): array
    {
        return ['checks' => 'array', 'safety' => 'array', 'photo_ids' => 'array', 'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'arrived_at' => 'datetime', 'finished_at' => 'datetime',
            'duration_minutes' => 'integer', 'surcharge' => 'decimal:4', 'penalty' => 'decimal:4', 'trip_expense' => 'decimal:4', 'reschedule_count' => 'integer', 'reminded_for' => 'date', 'visit_rating' => 'integer',
            'latitude' => 'decimal:7', 'longitude' => 'decimal:7'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    /** ⭐ ফাঁক ৩২৯ — সাথে যাওয়া সহকারী টেকনিশিয়ান */
    public function helper(): BelongsTo
    {
        return $this->belongsTo(Technician::class, 'helper_technician_id');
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

    /**
     * ⭐ ফাঁক ২৬৯ — পৌঁছানোর সময়ের ফালি (ServiceTitan-এর "arrival window"): নির্ধারিত সময় থেকে `service.field.arrival_window_minutes`
     *   মিনিট (০ = বন্ধ, তখন null) — গ্রাহককে "১০:০০–১২:০০-এর মধ্যে" বলা যায়।
     */
    public function arrivalWindow(): ?string
    {
        $minutes = max(0, (int) app(\App\Core\Services\SettingsService::class)->get('service.field.arrival_window_minutes', 0));

        return $minutes === 0 || $this->scheduled_at === null ? null
            : $this->scheduled_at->format('H:i').'–'.$this->scheduled_at->copy()->addMinutes($minutes)->format('H:i');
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

    /**
     * ⭐ ফাঁক ৩০৯ — ভিজিটের টেকনিশিয়ানের কাজের যন্ত্রের দক্ষতা নেই (বা সনদ শেষ): দিনের কাগজে আর ভিজিটের পাতায় সতর্কতা
     *   (Zoho FSM-এর "skill mismatch"); যন্ত্রের ধরন "other" বা অজানা হলে সতর্কতা নয়।
     */
    public function lacksSkill(): bool
    {
        $type = (string) ($this->job?->device_type ?? '');
        if ($type === '' || ! in_array($type, Technician::SKILLS, true) || $this->technician === null) {
            return false;
        }

        return ! $this->technician->skilledIn($type);
    }
}
