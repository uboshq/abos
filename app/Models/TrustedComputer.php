<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ যে কম্পিউটারে ৩০ দিন দুই ধাপের কোড চাওয়া হয় না — মালিকের লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬।
 *
 * ⓘ কেন সারি, আর কেন কেবল ছাপ — মাইগ্রেশনে লেখা (`trusted_computers`)। চাবি বানানো, চেনা আর বাতিল
 * [[TrustedComputers]]-এ, এখানে কেবল আকার।
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property string $label
 * @property string|null $ip_address
 * @property \Illuminate\Support\Carbon|null $last_used_at
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
class TrustedComputer extends Model
{
    use HasPublicId;

    protected $fillable = ['user_id', 'token_hash', 'label', 'ip_address', 'last_used_at', 'expires_at', 'revoked_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * এখনো চলে — বাতিল নয়, মেয়াদও শেষ নয়।
     *
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }
}
