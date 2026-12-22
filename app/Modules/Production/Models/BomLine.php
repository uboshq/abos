<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * BOM-এর একটা সারি — কাঁচামাল (input) বা সাথে বেরোনো উপজাত (by_product)।
 * ⓘ অডিট মাথার কাগজে ([[Bom]]) — সারি মাথার সাথে বদলায়, আলাদা ইতিহাস লাগে না।
 */
class BomLine extends Model
{
    public const INPUT = 'input';

    public const BY_PRODUCT = 'by_product';

    public const KINDS = [self::INPUT, self::BY_PRODUCT];

    protected $table = 'prd_bom_lines';

    protected $fillable = ['bom_id', 'product_id', 'kind', 'qty', 'scrap_percent', 'sort'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'scrap_percent' => 'decimal:2', 'sort' => 'integer'];
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** অপচয় ধরে এক BOM-এ আসলে কত লাগে: qty × (1 + scrap% ÷ 100) */
    public function grossQty(): string
    {
        return bcmul((string) $this->qty, bcadd('1', bcdiv((string) $this->scrap_percent, '100', 6), 6), 6);
    }
}
