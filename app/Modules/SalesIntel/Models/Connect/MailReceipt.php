<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models\Connect;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ ইমেইলে আসা একটা বিক্রয়ের ফাইল (পরিকল্পনার গ-৭) — কে পাঠাল, কী হল ([[MailedSales]])।
 *
 * ⓘ ফল: landed = সব ঢুকল (অনুমোদনের অপেক্ষায়) · waiting = কিছু অচেনা কোডের জন্য অপেক্ষায় · stopped = ভুল, কিছুই ঢোকেনি ·
 *   refused = অনুমতি নেই (প্রেরক বা সংযোগ), কিছুই পড়া হয়নি · already = একই ফাইল আগেই এসেছে।
 *
 * @property int $id
 * @property int $company_id
 * @property string $public_id
 * @property int $api_key_id
 * @property string $message_id
 * @property string $sender
 * @property string|null $subject
 * @property string $result
 * @property int $landed
 * @property int $waiting
 * @property list<string>|null $detail
 * @property \Illuminate\Support\Carbon $created_at
 */
class MailReceipt extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const RESULTS = ['landed', 'waiting', 'stopped', 'refused', 'already'];

    protected $table = 'si_mail_receipts';

    protected $fillable = ['api_key_id', 'message_id', 'sender', 'subject', 'result', 'landed', 'waiting', 'detail'];

    protected function casts(): array
    {
        return ['detail' => 'array', 'landed' => 'integer', 'waiting' => 'integer'];
    }

    /** @return BelongsTo<ApiKey, $this> */
    public function key(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }
}
