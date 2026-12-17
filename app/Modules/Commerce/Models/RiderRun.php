<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D7 (29 Dec 2026) — রাইডারের একটা যাত্রা: একটা অর্ডার, একটা পার্সেল (courier = own)।
 *    ধাপ: assigned → out → delivered | failed ([[QuickCommerce::step()]])।
 */
class RiderRun extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const ASSIGNED = 'assigned';

    public const OUT = 'out';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    public const OPEN = [self::ASSIGNED, self::OUT];

    protected $table = 'commerce_rider_runs';

    protected $fillable = ['company_id', 'rider_id', 'online_order_id', 'shipment_id', 'status', 'note', 'pay', 'out_at', 'done_at',
        'settled_at', 'settled_ref', 'settled_by', 'created_by'];

    protected function casts(): array
    {
        return ['pay' => 'decimal:4', 'out_at' => 'datetime', 'done_at' => 'datetime', 'settled_at' => 'datetime'];
    }

    /** @return BelongsTo<Rider, $this> */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    /** @return BelongsTo<Shipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }
}
