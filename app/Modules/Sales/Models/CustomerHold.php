<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ কারও জন্য ধরে রাখা মাল (মালিক, MRG, ২০ ডিসেম্বর ২০২৬) — কোন গ্রাহক, কোন পণ্য, কত, কতদিন, কেন।
 *
 * ⓘ মাল আটকায় মজুদের নিজের খাতায় — [[StockService::hold()]], উৎস `customer_hold` + এই সারির id ([[STOCK_SOURCE]]), তাই
 *   কাউন্টারের বিক্রয়যোগ্য থেকে বাদ যায়, আর সাধারণ "ছাড়ো" পর্দা এটা ছুঁতে পারে না। লেখে কেবল [[CustomerHolds]]।
 *
 * @property \Illuminate\Support\Carbon $keep_until
 * @property \Illuminate\Support\Carbon|null $released_at
 */
final class CustomerHold extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use \App\Core\Concerns\ScopedToUserDealers;

    public const HELD = 'held';

    public const RELEASED = 'released';

    public const EXPIRED = 'expired';

    /** মজুদের খাতায় উৎসের নাম — [[StockService::hold()]]-এর `sourceType` */
    public const STOCK_SOURCE = \App\Modules\Inventory\Services\StockService::CUSTOMER_HOLD;

    /** মজুদের আটকানোর কারণ-কোড ([[MasterListService::reasonRows()]]) */
    public const REASON = 'HOLD-CUST';

    protected $table = 'sal_customer_holds';

    protected $fillable = [
        'company_id', 'branch_id', 'customer_id', 'product_id', 'warehouse_id', 'batch_id', 'reason_code_id',
        'qty', 'keep_until', 'note', 'status', 'released_at', 'released_by', 'released_why', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
            'keep_until' => 'date',
            'released_at' => 'datetime',
        ];
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::HELD);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }
}
