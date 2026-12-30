<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ আদেশের এক লট — কোন কাঁচামালের লট ঢুকল (`in`) বা কোন তৈরি মালের লট বেরোল (`out`); লটের বংশলতিকার কাঁচা তথ্য
 *   ([[\App\Modules\Production\Services\LotGenealogy]])। একবার লেখা, বদলায় না।
 */
class ProductionOrderLot extends Model
{
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    public const IN = 'in';

    public const OUT = 'out';

    /** ⭐ মেঝে থেকে গুদামে ফেরা কাঁচামালের লট — বংশলতিকায় `in` থেকে বাদ যায় ([[LotGenealogy::inputs()]]) */
    public const BACK = 'ret';

    protected $table = 'prd_order_lots';

    protected $fillable = ['order_id', 'move_id', 'direction', 'product_id', 'batch_id', 'qty'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4'];
    }

    protected function companyParent(): string
    {
        return 'order';
    }

    /** @return BelongsTo<ProductionOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ProductionOrder::class, 'order_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** ⓘ অডিটের সারি মাথার কাগজের কোম্পানির খাতায় — প্রসঙ্গের নয় ([[BomLine::auditCompanyId()]]-এর একই কারণ) */
    public function auditCompanyId(): ?int
    {
        $id = $this->order?->company_id;

        return $id === null ? null : (int) $id;
    }

    public function auditBranchId(): ?int
    {
        $id = $this->order?->branch_id;

        return $id === null ? null : (int) $id;
    }
}
