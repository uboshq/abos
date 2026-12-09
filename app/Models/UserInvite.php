<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ লগইনের আমন্ত্রণ — একবারের লিংক, ৭২ ঘণ্টা ([[InviteLinks]])।
 *
 * ⛔ `token_hash` কেবল sha256 — অডিটেও যায় না ([[auditIgnores()]]), পর্দাতেও নয় ($hidden)।
 * ⓘ তৈরি, খরচ আর বাতিল তিনটাই খাতায় ([[IsAudited]]), আর মানুষটির নিজের ইতিহাসেও এক লাইন ([[AuditEngine::recordAction()]])।
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property string $token_hash
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $used_at
 * @property string|null $used_how
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class UserInvite extends Model
{
    use HasPublicId;
    use IsAudited;

    public const PASSWORD = 'password';

    protected $table = 'user_invites';

    protected $fillable = ['company_id', 'user_id', 'token_hash', 'created_by', 'expires_at', 'used_at', 'used_how', 'revoked_at', 'revoked_by'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['token_hash'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** খোলা — খরচ হয়নি, বাতিল হয়নি, মেয়াদ আছে */
    public function isOpen(): bool
    {
        return $this->used_at === null && $this->revoked_at === null && $this->expires_at !== null && $this->expires_at->isFuture();
    }

    /** পর্দার জন্য — open · used · revoked · expired */
    public function state(): string
    {
        return match (true) {
            $this->used_at !== null => 'used',
            $this->revoked_at !== null => 'revoked',
            $this->isOpen() => 'open',
            default => 'expired',
        };
    }
}
