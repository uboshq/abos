<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\MasterData\Models\ProductAttribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ এক পণ্যের এক বৈশিষ্ট্যের মান — "RAM / স্টোরেজ = 8GB/256GB" (নমুনা-v2 s7-এর ছাঁকনি; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বৈশিষ্ট্যের নাম আর বাছাইয়ের তালিকা মাস্টার ডেটায় ([[ProductAttribute]]); মান বসে পণ্যের ফর্মে, ইম্পোর্টে, আর প্ল্যাটফর্মের
 *   ক্যাটালগ থেকে কপি হলে নিজে থেকে ([[ProductAttributeValues::fromCatalog()]])। কাউন্টার এগুলো দিয়ে ছাঁকে।
 */
class ProductAttributeValue extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'inv_product_attribute_values';

    protected $fillable = ['company_id', 'product_id', 'attribute_id', 'value', 'created_by'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /** @return BelongsTo<ProductAttribute, $this> */
    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'attribute_id');
    }
}
