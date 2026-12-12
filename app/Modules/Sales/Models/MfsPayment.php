<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একটা MFS চেকআউট — সার্ভার অঙ্কটা ঠিক করে, প্রদানকারী TrxID ফেরত দেয় ([[MfsPaymentService]])।
 *
 * ⓘ অবস্থা: `pending` (চেকআউট খোলা) → `paid` / `failed` / `cancelled`। ফিরে যাওয়া নেই।
 * ⛔ পরিশোধিত চেকআউট একটাই রসিদে খরচ হয় (`voucher_id`); দাতার নম্বরের কেবল শেষ ৩ অঙ্ক থাকে।
 */
class MfsPayment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    protected $table = 'sal_mfs_payments';

    protected $fillable = [
        'company_id', 'mfs_gateway_id', 'bill_no', 'amount', 'status', 'checkout', 'provider_trx_id', 'payer_msisdn',
        'by_hand', 'requested_by', 'decided_by', 'decided_at', 'voucher_id',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'by_hand' => 'boolean', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<MfsGateway, $this> */
    public function gateway(): BelongsTo
    {
        return $this->belongsTo(MfsGateway::class, 'mfs_gateway_id');
    }
}
