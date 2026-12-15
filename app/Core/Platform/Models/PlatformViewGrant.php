<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ সাপোর্টের "কোম্পানির চোখে দেখা"-র সম্মতি (১৬ ডিসেম্বর ২০২৬)।
 * প্ল্যাটফর্ম কর্মী কারণ লিখে চান → কোম্পানির সুপার অ্যাডমিন দেন বা ফেরান → দিলে `hours` ঘণ্টা, কেবল দেখা।
 *
 * @property int $id
 * @property int $company_id
 * @property int $asked_by
 * @property string $reason
 * @property int $hours
 * @property string $status
 * @property int|null $decided_by
 * @property \Illuminate\Support\Carbon|null $decided_at
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $started_at
 * @property \Illuminate\Support\Carbon|null $ended_at
 */
class PlatformViewGrant extends Model
{
    use \App\Core\Concerns\IsAudited;

    protected $fillable = ['company_id', 'asked_by', 'reason', 'hours', 'status', 'decided_by', 'decided_at', 'expires_at', 'started_at', 'ended_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'expires_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function usable(): bool
    {
        return $this->status === 'granted' && $this->expires_at !== null && $this->expires_at->isFuture();
    }
}
