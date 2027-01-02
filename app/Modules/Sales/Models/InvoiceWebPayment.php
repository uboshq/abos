<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * বিলের লিংকে গেটওয়েতে একবারের চেষ্টা (২ জানুয়ারি ২০২৭)।
 *
 * @property int $id
 * @property int $company_id
 * @property int $pay_link_id
 * @property int $gateway_id
 * @property string $gateway
 * @property string $amount
 * @property string $currency
 * @property string $status
 * @property string $tran_id
 * @property string|null $session_ref
 * @property string|null $gateway_ref
 * @property string|null $failed_reason
 * @property int|null $receipt_voucher_id
 * @property int $rechecks
 * @property Carbon|null $paid_at
 */
class InvoiceWebPayment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const STARTED = 'started';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    protected $table = 'sal_web_payments';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'raw' => 'array', 'paid_at' => 'datetime', 'rechecks' => 'integer'];
    }

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['raw'];
    }

    /** @return BelongsTo<InvoicePayLink, $this> */
    public function payLink(): BelongsTo
    {
        return $this->belongsTo(InvoicePayLink::class, 'pay_link_id');
    }
}
