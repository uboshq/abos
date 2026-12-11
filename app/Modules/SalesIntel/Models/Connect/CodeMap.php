<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models\Connect;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ বাইরের সফটওয়্যারের একটা কোড → আমাদের একটা সারি (নমুনা v6-এর পর্দা ২৫; মালিক, ৭ ডিসেম্বর ২০২৬)।
 *
 * ⓘ একটা চাবি = একটা বাইরের সফটওয়্যার — তাই মেলানো চাবি ধরে: দুই ডিপোর "SR-12" দুজন আলাদা মানুষ হতে পারেন।
 * ⛔ `our_id` খালি থাকলে কোডটা চেনা হয়নি — সেই কোডের এন্ট্রি অপেক্ষায় থাকে ([[WaitingEntry]]), রিপোর্টে গোনা হয় না।
 * ⛔ `suggested_id` কেবল প্রস্তাব — মানুষ পাকা না করলে কোনো এন্ট্রি এর ভরসায় ঢোকে না।
 */
class CodeMap extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const KINDS = ['distributor', 'sr', 'outlet', 'product'];

    public const SUGGESTED_BY = ['phone', 'barcode', 'name'];

    protected $table = 'si_code_maps';

    protected $fillable = ['api_key_id', 'kind', 'their_code', 'hint_name', 'hint_phone', 'hint_barcode', 'suggested_id', 'suggested_by'];

    protected function casts(): array
    {
        return ['mapped_at' => 'datetime'];
    }

    /** @return BelongsTo<ApiKey, $this> */
    public function key(): BelongsTo
    {
        return $this->belongsTo(ApiKey::class, 'api_key_id');
    }

    public function isMapped(): bool
    {
        return $this->our_id !== null;
    }
}
