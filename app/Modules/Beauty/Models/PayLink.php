<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Beauty D3 - one ask for money for an appointment (web deposit, or a link staff send). Only the token's sha256 is kept.
 */
class PayLink extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const DEPOSIT = 'deposit';

    public const BALANCE = 'balance';

    /** D5 - a web order (package, membership, wallet, gift card) */
    public const ORDER = 'order';

    /** ⭐ সদস্যপদের নবায়ন — একটা ওয়েব-অর্ডারের লিংক, মেয়াদ + grace পর্যন্ত খোলা ([[\App\Modules\Beauty\Services\MembershipRenewals]]) */
    public const MEMBERSHIP = 'membership';

    /** what staff may send by SMS */
    public const PURPOSES = [self::DEPOSIT, self::BALANCE];

    protected $table = 'bw_pay_links';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'expires_at' => 'datetime', 'paid_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['token_hash'];
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return HasMany<WebPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(WebPayment::class);
    }

    public function isOpen(): bool
    {
        return $this->paid_at === null && $this->cancelled_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
