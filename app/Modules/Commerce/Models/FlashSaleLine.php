<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D5চ — ফ্ল্যাশ সেলের একটি পণ্য: দাম, মোট সীমা, ক্রেতাপিছু সীমা, বিক্রি হওয়া একক।
 *
 * @property int $id
 * @property int $flash_sale_id
 * @property int $product_id
 * @property string $price
 * @property string|null $units_cap
 * @property string|null $per_buyer
 * @property string $units_sold
 */
class FlashSaleLine extends Model
{
    // ⓘ নিজের company_id নেই — কোম্পানির দেয়াল মাথার কাগজ দিয়ে (গভীর অডিট ২১ ডিসেম্বর ২০২৬; [[BelongsToCompanyThroughParent]])
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_flash_sale_lines';

    protected $fillable = ['flash_sale_id', 'product_id', 'price', 'units_cap', 'per_buyer', 'units_sold'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'units_cap' => 'decimal:4', 'per_buyer' => 'decimal:4', 'units_sold' => 'decimal:4'];
    }

    /** @return BelongsTo<FlashSale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(FlashSale::class, 'flash_sale_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** ⓘ আর কতটা বাকি; null = সীমা নেই */
    public function left(): ?string
    {
        if ($this->units_cap === null) {
            return null;
        }

        $left = bcsub((string) $this->units_cap, (string) $this->units_sold, 4);

        return bccomp($left, '0', 4) > 0 ? $left : '0';
    }

    /** ⓘ অডিটের সারি কার খাতায় — নিজের company_id নেই, তাই মাথার ফ্ল্যাশ সেলের কোম্পানি আর তার দোকানের শাখা (ba1 লাল, 20 Dec 2026) */
    public function auditCompanyId(): ?int
    {
        $id = FlashSale::query()->whereKey($this->flash_sale_id)->value('company_id');

        return $id === null ? null : (int) $id;
    }

    public function auditBranchId(): ?int
    {
        $shop = FlashSale::query()->whereKey($this->flash_sale_id)->value('storefront_id');
        $id = $shop === null ? null : Storefront::query()->whereKey($shop)->value('branch_id');

        return $id === null ? null : (int) $id;
    }

    protected function companyParent(): string
    {
        return 'sale';
    }
}
