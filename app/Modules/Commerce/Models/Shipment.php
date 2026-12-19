<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Commerce\Support\ShipmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * অনলাইন অর্ডারের পার্সেল, কুরিয়ারের হাতে (D4, 20 Dec 2026)।
 *
 * @property ShipmentStatus $status
 * @property string $courier
 * @property string $consignment_id
 * @property string|null $tracking_code
 * @property string $cod_amount
 * @property string $collected
 * @property string|null $courier_fee
 * @property int|null $cod_voucher_id
 */
class Shipment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_shipments';

    protected $fillable = [
        'company_id', 'online_order_id', 'courier_id', 'zone_id', 'courier', 'consignment_id', 'tracking_code', 'status',
        'cod_amount', 'collected', 'courier_fee', 'weight_grams', 'cod_voucher_id', 'books_note', 'delivered_at', 'checked_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'weight_grams' => 'integer',
            'delivered_at' => 'datetime',
            'checked_at' => 'datetime',
            'cod_amount' => 'decimal:4',
            'collected' => 'decimal:4',
            'courier_fee' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    /** @return BelongsTo<CourierAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CourierAccount::class, 'courier_id');
    }

    /** @return BelongsTo<DeliveryZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'zone_id');
    }

    /** @return HasMany<ShipmentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderByDesc('id');
    }
}
