<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models\Connect;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\SalesIntel\Casts\KindCodeList;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ চেনা হয়নি এমন কোডের জন্য থেমে থাকা পুরো এন্ট্রি (নমুনা v6-এর পর্দা ২৩ ও ২৫; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⛔ অর্ধেক এন্ট্রি কখনো ঢোকে না — ডিপোর বিলের মোট আর আমাদের মোট এক থাকে। সব কোড মেলালে পুরোটা একসাথে ঢোকে।
 * ⓘ `payload` হুবহু পাঠানো তথ্য — ঢোকার সময় আবার একই যাচাই ([[EntryPayload]]) চলে, তাই মাঝে দর/দোকান বদলালেও ভুল ঢোকে না।
 */
class WaitingEntry extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const STATUSES = ['waiting', 'landed', 'dropped'];

    protected $table = 'si_waiting_entries';

    protected $fillable = ['api_key_id', 'idempotency_key', 'kind', 'entry_date', 'payload', 'missing'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'payload' => 'array', 'missing' => KindCodeList::class, 'settled_at' => 'datetime'];
    }

    /** @return BelongsTo<ApiKey, $this> */
    public function key(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }
}
