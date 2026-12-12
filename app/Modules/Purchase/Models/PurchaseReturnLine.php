<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Concerns\HasEnteredPack;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ক্রয় ফেরতের একটা লাইন।
 *
 * @property numeric-string|null $entered_qty   ⓘ HasEnteredPack পড়ে (decimal:4)
 * @property int|null $entered_unit_id
 */
class PurchaseReturnLine extends Model
{
    use BelongsToCompany;
    use HasEnteredPack;
    use HasPublicId;
    use IsAudited;

    protected $table = 'pur_return_lines';

    protected $fillable = [
        'company_id', 'purchase_return_id', 'product_id', 'purchase_bill_line_id',
        'qty', 'entered_qty', 'entered_unit_id',
        'rate', 'tax', 'amount', 'line_no',
        // ⭐ প্রতিটা পিসের নম্বর — {kind, pieces:[{no,no2}]} ([[PurchaseSerials]], 12 Dec 2026)
        'serials',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
            'entered_qty' => 'decimal:4',
            'serials' => 'array',
            'rate' => 'decimal:4',
            'tax' => 'decimal:4',
            'amount' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<PurchaseReturn, $this> */
    public function return(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class, 'purchase_return_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<PurchaseBillLine, $this> */
    public function billLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseBillLine::class, 'purchase_bill_line_id');
    }
}
