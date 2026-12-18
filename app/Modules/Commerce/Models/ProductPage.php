<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * পণ্যের ওয়েবের লেখা — সব দোকানে এক। নাম, কোড আর দাম পণ্যের নিজের, এখানে বদলায় না।
 *
 * @property int $product_id
 * @property string $slug
 * @property string|null $title_en
 * @property string|null $title_bn
 * @property string|null $description_en
 * @property string|null $description_bn
 * @property string|null $seo_title
 * @property string|null $seo_description
 */
class ProductPage extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_product_pages';

    protected $fillable = ['company_id', 'product_id', 'slug', 'title_en', 'title_bn', 'description_en', 'description_bn', 'seo_title', 'seo_description', 'video_url', 'created_by'];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
        ];
    }
}
