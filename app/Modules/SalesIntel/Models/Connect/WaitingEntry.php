<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models\Connect;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\SalesIntel\Models\Entry;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ চেনা হয়নি এমন কোডের জন্য থেমে থাকা পুরো এন্ট্রি (নমুনা v6-এর পর্দা ২৩ ও ২৫; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⛔ অর্ধেক এন্ট্রি কখনো ঢোকে না — ডিপোর বিলের মোট আর আমাদের মোট এক থাকে। সব কোড মেলালে পুরোটা একসাথে ঢোকে।
 * ⓘ `payload` হুবহু পাঠানো তথ্য — ঢোকার সময় আবার একই যাচাই ([[EntryPayload]]) চলে, তাই মাঝে দর/দোকান বদলালেও ভুল ঢোকে না।
 *
 * @property array<string, mixed> $payload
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
        return ['entry_date' => 'date', 'payload' => 'array', 'settled_at' => 'datetime'];
    }

    /**
     * কোন কোডগুলো বাকি — প্রতিটা `['kind' => …, 'code' => …]`, ঠিক এই ক্রমে।
     *
     * ⓘ কেন হাতে: কলামটা MySQL JSON, আর MySQL JSON-এর ভেতরের চাবি নিজের নিয়মে সাজিয়ে রাখে (সমান লম্বা হলে বর্ণানুক্রমে —
     *   "code" আগে, "kind" পরে)। তাই ফিরে পড়লে ক্রম বদলে যেত: 202 উত্তরে, ওয়েবহুকে আর "আমার পাঠানোর ফল"-এ একই তালিকা
     *   দুই চেহারায় যেত (Mac q11 / sidbg ১১ ডিসেম্বর ২০২৬)। পড়ার সময় একই ক্রমে বসানো হয়।
     *
     * @return Attribute<list<array{kind: string, code: string}>, list<array{kind: string, code: string}>>
     */
    protected function missing(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): array => array_values(array_map(
                fn (array $m): array => ['kind' => (string) ($m['kind'] ?? ''), 'code' => (string) ($m['code'] ?? '')],
                array_filter((array) json_decode($value ?? '[]', true), 'is_array'),
            )),
            set: fn (?array $value): string => (string) json_encode(array_values($value ?? [])),
        );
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
