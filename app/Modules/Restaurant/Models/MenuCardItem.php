<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ কার্ডের একটা পদ — দাম ফাঁকা হলে পণ্যের বিক্রয়মূল্য; `is_available` বন্ধ = আজ শেষ (১৭ ডিসেম্বর ২০২৬)।
 *
 * @property int $id
 * @property int $menu_card_id
 * @property int $product_id
 * @property string|null $section
 * @property string|null $price
 * @property bool $is_available
 */
class MenuCardItem extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'rest_menu_card_items';

    protected $fillable = ['company_id', 'menu_card_id', 'product_id', 'section', 'price', 'is_available', 'sort'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'is_available' => 'boolean', 'sort' => 'integer'];
    }

    /** ⓘ বিলে যে দাম বসবে। */
    public function effectivePrice(): string
    {
        return $this->price !== null ? (string) $this->price : (string) ($this->product?->sale_price ?? '0');
    }

    /** @return BelongsTo<MenuCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(MenuCard::class, 'menu_card_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
