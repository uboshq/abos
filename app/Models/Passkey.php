<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ আঙুল বা মুখের চাবি (passkey) — মালিকের লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬।
 *
 * ⓘ কী থাকে আর কেন — মাইগ্রেশনে (`passkeys`)। বানানো, মেলানো আর বাতিল [[PasskeyService]]-এ, এখানে কেবল আকার।
 *
 * @property int $id
 * @property int $user_id
 * @property string $credential_hash
 * @property string $credential_id
 * @property string $source
 * @property int $sign_count
 * @property string $label
 * @property string|null $aaguid
 * @property \Illuminate\Support\Carbon|null $last_used_at
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Passkey extends Model
{
    use HasPublicId;

    protected $fillable = ['user_id', 'credential_hash', 'credential_id', 'source', 'sign_count', 'label', 'aaguid', 'last_used_at'];

    protected $hidden = ['credential_hash', 'credential_id', 'source'];

    protected function casts(): array
    {
        return [
            // ⓘ সর্বজনীন চাবির খাতা, JSON কলাম ([[PasskeyService::sourceOf()]])
            'source' => 'array',
            'sign_count' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
