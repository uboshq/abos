<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * পণ্যের একটা ছবি। sort 1 = প্রধান ছবি।
 *
 * @property int $product_id
 * @property string $path
 * @property string|null $alt
 * @property int $sort
 */
class ProductImage extends Model
{
    use \App\Core\Concerns\IsAudited;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_product_images';

    protected $fillable = ['company_id', 'product_id', 'path', 'alt', 'sort', 'created_by'];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'sort' => 'integer',
        ];
    }
}
