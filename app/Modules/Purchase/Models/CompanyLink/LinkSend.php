<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Models\CompanyLink;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ পাঠানোর খাতার এক সারি — নমুনা v5 পর্দা ২৫ (৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ `sent` = কোম্পানি নিয়েছে; `refused` = কারণসহ ফিরিয়েছে বা এখানেই আটকেছে (পণ্য মেলেনি) — ঠিক করে আবার পাঠানো যায়;
 *   `failed` = পৌঁছায়নি (নেট, কোম্পানির সার্ভার) — পরের বার নিজে আবার যায়।
 * ⛔ একই `idempotency_key` দুবার নয় — আবার পাঠানোও একই চাবিতে, তাই কোম্পানিতে একটাই এন্ট্রি হয়।
 *
 * @property int $id
 * @property int $link_id
 * @property \Illuminate\Support\Carbon $for_date
 * @property string $kind
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string|null $source_label
 * @property string $idempotency_key
 * @property int $lines
 * @property string $qty
 * @property string|null $amount
 * @property string $status
 * @property int|null $http_status
 * @property string|null $message
 * @property string|null $remote_id
 * @property array<string, mixed> $payload
 * @property \Illuminate\Support\Carbon $sent_at
 */
class LinkSend extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const STATUSES = ['sent', 'refused', 'failed'];

    protected $table = 'pur_si_sends';

    protected $fillable = [
        'link_id', 'for_date', 'kind', 'source_type', 'source_id', 'source_label', 'idempotency_key', 'lines', 'qty', 'amount',
        'status', 'http_status', 'message', 'remote_id', 'payload', 'sent_at',
    ];

    protected function casts(): array
    {
        return ['for_date' => 'date', 'payload' => 'array', 'sent_at' => 'datetime', 'qty' => 'decimal:3', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<CompanyLink, $this> */
    public function link(): BelongsTo
    {
        return $this->belongsTo(CompanyLink::class, 'link_id');
    }
}
