<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models\Connect;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ তাদের সফটওয়্যারকে পাঠানো একটা খবর (ওয়েবহুক; নমুনা v6-এর পর্দা ২৭) — কী ঘটল, কতবার চেষ্টা, শেষ উত্তর।
 *
 * ⓘ `public_id` = খবরের নিজের চিহ্ন (`X-SI-Delivery`) — একই খবর আবার এলে তাদের দিকে চেনা যায়।
 *
 * @property int $id
 * @property int $company_id
 * @property string $public_id
 * @property int $api_key_id
 * @property string $event
 * @property array<string, mixed> $payload
 * @property string $status
 * @property int $attempts
 * @property int|null $last_status
 * @property string|null $last_error
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property \Illuminate\Support\Carbon $created_at
 */
class WebhookSend extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const EVENTS = ['entry.landed', 'entry.waiting', 'entry.dropped', 'entry.decided'];

    public const STATUSES = ['pending', 'sent', 'failed'];

    protected $table = 'si_webhook_sends';

    protected $fillable = ['api_key_id', 'event', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'attempts' => 'integer', 'last_status' => 'integer', 'sent_at' => 'datetime'];
    }

    /** @return BelongsTo<ApiKey, $this> */
    public function key(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }
}
