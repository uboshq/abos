<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * অনলাইন অর্ডার — বিক্রয় আদেশের অনলাইন খোলস (D2, 18 Dec 2026)।
 *
 * ⛔ মাল, দাম, অঙ্ক আর মজুদ ধরা এখানে নেই — সব [[SalesOrder]]-এ; এখানে কেবল দোকান, পৌঁছানো, ঠিকানা, ঝুঁকি আর ধাপ।
 *
 * @property OnlineOrderStatus $status
 * @property Fulfilment $fulfilment
 */
class OnlineOrder extends Model
{
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_orders';

    protected $fillable = [
        'company_id', 'storefront_id', 'sales_order_id', 'customer_id', 'warehouse_id', 'fulfilment', 'channel', 'status',
        'ship_name', 'ship_phone', 'ship_address', 'ship_area', 'pickup_branch_id', 'risk_score', 'risk_reasons', 'note',
        'ready_at', 'handed_over_at', 'cancelled_at', 'cancel_reason', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'fulfilment' => Fulfilment::class,
            'status' => OnlineOrderStatus::class,
            'risk_score' => 'integer',
            'risk_reasons' => 'array',
            'ready_at' => 'datetime',
            'handed_over_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function pickupBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'pickup_branch_id');
    }
}
