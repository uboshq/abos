<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি — কোটেশনের এক কিস্তি (সারি 52): তারিখ, অঙ্ক, শেষ পাঠানো পে-লিংক — টাকা এলো কি না লিংকেই লেখা। */
class QuoteInstallment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_quote_installments';

    protected $fillable = ['quote_id', 'seq', 'due_on', 'amount', 'pay_link_id', 'paid_at', 'paid_by', 'receipt_voucher_id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'amount' => 'decimal:4', 'seq' => 'integer', 'paid_at' => 'datetime'];
    }

    /** লিংকে বা ডেস্কে — টাকা এসেছে কি না */
    public function isPaid(): bool
    {
        return $this->paid_at !== null || $this->payLink?->paid_at !== null;
    }

    /** @return BelongsTo<PayLink, $this> */
    public function payLink(): BelongsTo
    {
        return $this->belongsTo(PayLink::class);
    }
}
