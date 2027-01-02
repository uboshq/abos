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
 * একটা চালানের পার্সেল, কুরিয়ারের হাতে (২ জানুয়ারি ২০২৭; [[\App\Modules\Sales\Services\ChallanParcels]])।
 *
 * @property int $id
 * @property int $company_id
 * @property int $delivery_challan_id
 * @property int|null $cod_invoice_id
 * @property int $courier_id
 * @property string $courier
 * @property string $our_ref
 * @property string|null $consignment_id
 * @property string|null $tracking_code
 * @property string $status
 * @property string|null $said
 * @property string $ship_name
 * @property string $ship_phone
 * @property string $cod_amount
 * @property string $collected
 * @property string|null $courier_fee
 * @property int|null $cod_voucher_id
 * @property string|null $books_note
 * @property Carbon|null $delivered_at
 * @property Carbon|null $checked_at
 * @property Carbon|null $created_at
 */
class ChallanParcel extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** পাঠানো হয়েছে, উত্তর আসেনি */
    public const SENDING = 'sending';

    /** কুরিয়ার নিল না, বা পোর্টালে নেই */
    public const FAILED = 'failed';

    public const BOOKED = 'booked';

    public const DELIVERED = 'delivered';

    public const PARTIAL = 'partial';

    public const RETURNED = 'returned';

    public const CANCELLED = 'cancelled';

    /** কুরিয়ারের বলা ধাপ — এর বাইরে কিছু বসে না */
    public const STEPS = [self::BOOKED, 'picked', 'in_transit', 'hold', self::DELIVERED, self::PARTIAL, self::RETURNED, self::CANCELLED];

    /** পার্সেল কুরিয়ারের পথে */
    public const MOVING = [self::BOOKED, 'picked', 'in_transit', 'hold'];

    /** এগুলোর পরে একই চালান আবার পাঠানো যায় */
    public const SEND_AGAIN = [self::FAILED, self::RETURNED, self::CANCELLED];

    protected $table = 'sal_parcels';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['cod_amount' => 'decimal:4', 'collected' => 'decimal:4', 'courier_fee' => 'decimal:4', 'weight_grams' => 'integer',
            'delivered_at' => 'datetime', 'checked_at' => 'datetime'];
    }

    /** @return BelongsTo<DeliveryChallan, $this> */
    public function challan(): BelongsTo
    {
        return $this->belongsTo(DeliveryChallan::class, 'delivery_challan_id');
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function codInvoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'cod_invoice_id');
    }

    public function isMoving(): bool
    {
        return in_array($this->status, self::MOVING, true);
    }
}
