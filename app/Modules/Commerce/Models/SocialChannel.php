<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D6গ — দোকানের একটা সামাজিক মাধ্যমের সংযোগ (Meta বা TikTok) — পিক্সেল আর সার্ভারের চাবি ([[SocialEvents]])।
 * ⛔ `access_token` encrypted — কোনো পাতায়, JSON-এ বা নিরীক্ষার খাতায় যায় না।
 *
 * @property int $id
 * @property int $storefront_id
 * @property string $kind
 * @property string $pixel_id
 * @property string $access_token
 * @property string|null $test_code
 * @property bool $is_active
 */
class SocialChannel extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** Gap 85: ga4 = Google Analytics 4 (pixel_id = measurement ID G-..., access_token = Measurement Protocol API secret) */
    public const KINDS = ['meta', 'tiktok', 'ga4'];

    protected $table = 'commerce_social_channels';

    protected $fillable = ['company_id', 'storefront_id', 'kind', 'pixel_id', 'access_token', 'test_code', 'is_active', 'last_sent_at', 'last_error'];

    protected $hidden = ['access_token'];

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['access_token'];
    }

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'is_active' => 'boolean', 'last_sent_at' => 'datetime'];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }
}
