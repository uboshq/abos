<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * উৎপাদন আদেশের একটা চলাচল — একবার লেখা, বদলায় না (ভুল হলে উল্টো চলাচল: ফেরত কাঁচামাল)।
 * ⓘ অডিট আদেশের মাথায় ([[ProductionOrder]]); মজুদের নিজের খাতাও এই চলাচল ধরে।
 */
class ProductionOrderMove extends Model
{
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    public const ISSUE = 'issue';

    public const RETURN = 'return';

    public const OUTPUT = 'output';

    public const BY_PRODUCT = 'by_product';

    public const SCRAP = 'scrap';

    protected $table = 'prd_order_moves';

    protected $fillable = ['order_id', 'product_id', 'kind', 'qty', 'cost', 'moved_on', 'note', 'created_by'];

    /** ⓘ নিজের company_id নেই — দেয়াল কাগজের (order); সরাসরি কোয়েরিও অন্য কোম্পানির সারি পায় না */
    protected function companyParent(): string
    {
        return 'order';
    }

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'cost' => 'decimal:4', 'moved_on' => 'date'];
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

    /** ⓘ অডিটের সারি মাথার কাগজের কোম্পানির খাতায় — প্রসঙ্গের নয় ([[\App\Modules\Accounts\Models\VoucherAllocation::auditCompanyId()]]-এর একই কারণ) */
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
