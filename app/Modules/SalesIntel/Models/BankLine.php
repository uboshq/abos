<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ব্যাংকের বিবরণীর একটা সারি — নমুনা v4-এর পর্দা ১৬ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)। জোড়া আর পাকা [[BankMatching]]-এ।
 *
 * @property int $id
 * @property int $company_id
 * @property string $bank_name
 * @property \Illuminate\Support\Carbon $txn_date
 * @property string $description
 * @property string $amount
 * @property string $status
 * @property int|null $entry_id
 * @property int|null $matched_by
 * @property \Illuminate\Support\Carbon|null $matched_at
 * @property string $fingerprint
 */
class BankLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const STATUSES = ['open', 'matched', 'not_ours'];

    protected $table = 'si_bank_lines';

    protected $fillable = ['bank_name', 'txn_date', 'description', 'amount', 'fingerprint', 'created_by'];

    protected function casts(): array
    {
        return ['txn_date' => 'date', 'amount' => 'decimal:4', 'matched_at' => 'datetime'];
    }

    /** @return BelongsTo<Entry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }
}
