<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * পণ্যের তিন দর, কবে থেকে — নমুনা v4-এর পর্দা ১৪ (মালিক "ok", ৫ ডিসেম্বর ২০২৬)। [[ProductPrices]] পড়ে আর লেখে।
 *
 * @property int $id
 * @property int $company_id
 * @property int $product_id
 * @property string|null $company_rate
 * @property string|null $distributor_rate
 * @property string|null $outlet_rate
 * @property \Illuminate\Support\Carbon $effective_from
 * @property int|null $created_by
 */
class ProductPrice extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ তিন দরের নাম — ফর্ম, Excel আর তালিকা একই ক্রমে */
    public const RATES = ['company_rate', 'distributor_rate', 'outlet_rate'];

    protected $table = 'si_product_prices';

    protected $fillable = ['product_id', 'company_rate', 'distributor_rate', 'outlet_rate', 'effective_from', 'created_by'];

    protected function casts(): array
    {
        return ['company_rate' => 'decimal:4', 'distributor_rate' => 'decimal:4', 'outlet_rate' => 'decimal:4', 'effective_from' => 'date'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
