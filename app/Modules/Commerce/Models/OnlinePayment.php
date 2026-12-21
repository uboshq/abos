<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Commerce\Support\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * অনলাইনে টাকা নেওয়ার একটা চেষ্টা (D3, 19 Dec 2026) — হিসাব বন্ধ থাকলে কমার্সের আদায়ের খাতা এটাই।
 *
 * @property PaymentStatus $status
 * @property string $amount
 * @property string $tran_id
 * @property string|null $session_ref
 * @property string|null $gateway_ref
 */
class OnlinePayment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_payments';

    protected $fillable = [
        'company_id', 'online_order_id', 'gateway_id', 'gateway', 'amount', 'currency', 'status', 'tran_id', 'session_ref',
        'gateway_ref', 'receipt_voucher_id', 'overpaid', 'refunded_amount', 'refund_ref', 'failed_reason', 'raw', 'paid_at', 'refunded_at',
        'gateway_fee', 'gateway_fee_from',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'decimal:4',
            'refunded_amount' => 'decimal:4',
            'overpaid' => 'decimal:4',
            'gateway_fee' => 'decimal:4',
            'raw' => 'array',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    /** @return HasMany<OnlineRefund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(OnlineRefund::class, 'online_payment_id');
    }

    /** @return BelongsTo<PaymentGateway, $this> */
    public function gatewayAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'gateway_id');
    }
}
