<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একটা বিলের বাংলা QR — সার্ভার অঙ্ক আর বিল নম্বর বসায়, ব্যাংক "টাকা এল" বলে ([[QrPaymentService]])।
 *
 * ⓘ অবস্থা: `pending` (QR দেখানো, ১০ মিনিট) → `paid` / `failed` / `expired` / `cancelled`; ফিরে যাওয়া নেই।
 *   `orphan` — ব্যাংকের খবর এসেছে, কিন্তু অপেক্ষায় কোনো QR ছিল না; দিনশেষের মেলানোর জন্য রাখা, বিলে খরচ হয় না।
 * ⛔ পরিশোধিত QR একটাই রসিদে খরচ হয় (`voucher_id`); দাতার হিসাবের কেবল শেষ ৩ অঙ্ক থাকে।
 */
class QrPayment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    public const ORPHAN = 'orphan';

    protected $table = 'sal_qr_payments';

    protected $fillable = [
        'company_id', 'payment_method_id', 'bill_no', 'amount', 'payload', 'payload_hash', 'status', 'expires_at',
        'bank_ref', 'payer_account', 'requested_by', 'decided_by', 'decided_at', 'voucher_id',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'expires_at' => 'datetime', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /** অপেক্ষায় ছিল, কিন্তু ১০ মিনিট পেরিয়ে গেছে — খাতায় এখনো `pending` লেখা থাকলেও */
    public function hasLapsed(): bool
    {
        return $this->status === self::PENDING && ($this->expires_at === null || ! $this->expires_at->isFuture());
    }
}
