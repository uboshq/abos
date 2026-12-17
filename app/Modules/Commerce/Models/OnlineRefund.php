<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * অনলাইনে নেওয়া টাকার একটা ফেরত (D3-২, 17 Dec 2026) — [[OnlinePayments::refund()]]।
 *
 * @property string $amount
 * @property string $ref
 * @property bool $by_gateway
 */
class OnlineRefund extends Model
{
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'commerce_refunds';

    protected $fillable = ['company_id', 'online_payment_id', 'amount', 'ref', 'by_gateway', 'reason', 'voucher_id', 'books_note', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'by_gateway' => 'boolean'];
    }

    /** @return BelongsTo<OnlinePayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(OnlinePayment::class, 'online_payment_id');
    }
}
