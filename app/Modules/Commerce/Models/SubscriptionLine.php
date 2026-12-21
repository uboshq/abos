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
 * ⭐ D5ঙ — নিয়মিত অর্ডারের পণ্য আর পরিমাণ; দাম প্রতিবার সেদিনের ([[ShopShelf]])।
 *
 * @property int $id
 * @property int $subscription_id
 * @property int $product_id
 * @property string $qty
 */
class SubscriptionLine extends Model
{
    // ⓘ নিজের company_id নেই — কোম্পানির দেয়াল মাথার কাগজ দিয়ে (গভীর অডিট ২১ ডিসেম্বর ২০২৬; [[BelongsToCompanyThroughParent]])
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_subscription_lines';

    protected $fillable = ['subscription_id', 'product_id', 'qty'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** ⓘ অডিটের সারি কার খাতায় — নিজের company_id নেই, তাই মাথার সাবস্ক্রিপশনের কোম্পানি আর তার দোকানের শাখা (ba1 লাল, 20 Dec 2026) */
    public function auditCompanyId(): ?int
    {
        $id = Subscription::query()->whereKey($this->subscription_id)->value('company_id');

        return $id === null ? null : (int) $id;
    }

    public function auditBranchId(): ?int
    {
        $shop = Subscription::query()->whereKey($this->subscription_id)->value('storefront_id');
        $id = $shop === null ? null : Storefront::query()->whereKey($shop)->value('branch_id');

        return $id === null ? null : (int) $id;
    }

    /** @return BelongsTo<Subscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }

    protected function companyParent(): string
    {
        return 'subscription';
    }
}
