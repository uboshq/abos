<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Models\CompanyLink;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ আমার পণ্য ↔ কোম্পানির কোড — নমুনা v5 পর্দা ২৪ (৫ ডিসেম্বর ২০২৬)।
 *
 * ⓘ `same_code`: কোড এক, নিজে মিলেছে। `by_hand`: কেউ হাতে বসিয়েছেন।
 *
 * @property int $id
 * @property int $link_id
 * @property int $product_id
 * @property string $remote_code
 * @property string|null $remote_name
 * @property string $how
 */
class LinkProduct extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const HOWS = ['same_code', 'by_hand'];

    protected $table = 'pur_si_link_products';

    protected $fillable = ['link_id', 'product_id', 'remote_code', 'remote_name', 'how'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
