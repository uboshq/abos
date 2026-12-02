<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * বাজেটের একটা ঘর — এলাকা × পণ্য × মাস (নমুনা v3 পর্দা ১০); পণ্য খালি = এলাকার সব পণ্য।
 *
 * @property int $id
 * @property int $plan_id
 * @property int $month
 * @property int $geo_unit_id
 * @property int|null $product_id
 * @property string|null $qty
 * @property string $amount
 */
class BudgetLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'si_budget_lines';

    protected $fillable = ['plan_id', 'month', 'geo_unit_id', 'product_id', 'qty', 'amount'];

    protected function casts(): array
    {
        return ['month' => 'integer', 'qty' => 'decimal:4', 'amount' => 'decimal:4'];
    }

    /** @return BelongsTo<GeoUnit, $this> */
    public function geoUnit(): BelongsTo
    {
        return $this->belongsTo(GeoUnit::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
