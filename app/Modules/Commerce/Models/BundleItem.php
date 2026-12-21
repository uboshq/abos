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
 * ⭐ E3 — কিটের একটা উপাদান (কোম্পানি কিট থেকে)।
 *
 * @property int $bundle_id
 * @property int $product_id
 * @property string $qty
 */
class BundleItem extends Model
{
    // ⓘ নিজের company_id নেই — কোম্পানির দেয়াল মাথার কাগজ দিয়ে (গভীর অডিট ২১ ডিসেম্বর ২০২৬; [[BelongsToCompanyThroughParent]])
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    public $timestamps = false;

    protected $table = 'commerce_bundle_items';

    protected $fillable = ['bundle_id', 'product_id', 'qty'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** ⓘ অডিটের সারি কার খাতায় — নিজের company_id নেই, তাই মাথার কিটের কোম্পানি আর তার দোকানের শাখা (ba1 লাল, 20 Dec 2026) */
    public function auditCompanyId(): ?int
    {
        $id = Bundle::query()->whereKey($this->bundle_id)->value('company_id');

        return $id === null ? null : (int) $id;
    }

    public function auditBranchId(): ?int
    {
        $shop = Bundle::query()->whereKey($this->bundle_id)->value('storefront_id');
        $id = $shop === null ? null : Storefront::query()->whereKey($shop)->value('branch_id');

        return $id === null ? null : (int) $id;
    }

    /** @return BelongsTo<Bundle, $this> */
    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class, 'bundle_id');
    }

    protected function companyParent(): string
    {
        return 'bundle';
    }
}
