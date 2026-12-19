<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\ShopFloor;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Customer\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি — ঘটনার খাতা: দুর্ঘটনা, অভিযোগ, ক্ষতি; কী করা হলো, কে বন্ধ করলেন (সময় UTC-তে, শাখার দেয়ালের ভেতরে) */
class Incident extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use \App\Core\Concerns\ScopedToUserDealers;
    use ScopedToUserBranch;

    public const KINDS = ['accident', 'complaint', 'damage', 'other'];

    public const SEVERITIES = ['low', 'medium', 'high'];

    protected $table = 'bw_incidents';

    protected $fillable = ['company_id', 'branch_id', 'kind', 'severity', 'occurred_at', 'customer_id', 'professional_id', 'summary', 'action_taken',
        'state', 'reported_by', 'closed_by', 'closed_at'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    /**
     * ⛔ ঘটনার সময় ঘরে UTC (মাইগ্রেশন) — Eloquent-এর 'datetime' cast পড়ত অ্যাপের ঘড়িতে (ঢাকা), তাই 10:30-এর ঘটনা পাতায় 04:30
     *   দেখাত (Mac রান ba1)। পড়া UTC ধরে, লেখা সবসময় UTC-তে — পাতা নিজে শাখার ঘড়িতে বদলায়।
     */
    protected function occurredAt(): Attribute
    {
        return Attribute::make(
            get: fn (?string $v): ?CarbonImmutable => $v === null ? null : CarbonImmutable::parse($v, 'UTC'),
            set: fn ($v): ?string => $v === null ? null : ($v instanceof \DateTimeInterface ? CarbonImmutable::instance($v) : CarbonImmutable::parse((string) $v, 'UTC'))->utc()->format('Y-m-d H:i:s'),
        );
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Professional, $this> */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
