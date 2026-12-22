<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Modules\Inventory\Models\Product;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BOM-এর একটা সারি — কাঁচামাল (input) বা সাথে বেরোনো উপজাত (by_product)।
 *
 * @property string|null $cost_share
 */
class BomLine extends Model
{
    use HasPublicId;
    use IsAudited;

    public const INPUT = 'input';

    public const BY_PRODUCT = 'by_product';

    public const KINDS = [self::INPUT, self::BY_PRODUCT];

    protected $table = 'prd_bom_lines';

    protected $fillable = ['bom_id', 'product_id', 'kind', 'qty', 'scrap_percent', 'sort', 'cost_share'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'scrap_percent' => 'decimal:2', 'sort' => 'integer', 'cost_share' => 'decimal:2'];
    }

    /** @return BelongsTo<Bom, $this> */
    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    /** @return BelongsTo<\App\Modules\Inventory\Models\Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** অপচয় ধরে এক BOM-এ আসলে কত লাগে: qty × (1 + scrap% ÷ 100) */
    public function grossQty(): string
    {
        return bcmul((string) $this->qty, bcadd('1', bcdiv((string) $this->scrap_percent, '100', 6), 6), 6);
    }

    /** ⓘ অডিটের সারি মাথার কাগজের কোম্পানির খাতায় — প্রসঙ্গের নয় ([[\App\Modules\Accounts\Models\VoucherAllocation::auditCompanyId()]]-এর একই কারণ) */
    public function auditCompanyId(): ?int
    {
        $id = $this->bom?->company_id;

        return $id === null ? null : (int) $id;
    }

    /** ⓘ BOM কোম্পানির মাস্টার, শাখার নয় — অডিটের সারিতে শাখা নেই */
    public function auditBranchId(): ?int
    {
        return null;
    }
}
