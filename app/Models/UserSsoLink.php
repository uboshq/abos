<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একজন মানুষের Google / Microsoft / অফিসের SSO অ্যাকাউন্ট — মানুষটি নিজে জোড়েন, ভিতরে থেকে, আবার পাসওয়ার্ড দিয়ে
 * ([[SingleSignOn]])।
 *
 * ⛔ ঢোকার সময় খোঁজা কেবল (company_id, provider, issuer, subject) দিয়ে। `email` কেবল দেখানোর — খোঁজায় কখনো নয়।
 * ⓘ জোড়া আর খোলা দুইটাই খাতায় ([[IsAudited]]) — কে কবে কোন বাইরের অ্যাকাউন্টকে নিজের দরজার চাবি বানালেন।
 */
class UserSsoLink extends Model
{
    use HasPublicId;
    use IsAudited;

    protected $table = 'user_sso_links';

    protected $fillable = ['company_id', 'user_id', 'provider', 'issuer', 'subject', 'email', 'last_used_at'];

    protected $hidden = ['subject'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
