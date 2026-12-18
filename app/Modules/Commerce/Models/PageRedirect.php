<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ E1 — পণ্যের পাতার পুরনো ঠিকানা → এখনকার ঠিকানায় 301 ([[ProductPages::moved()]])।
 * ⓘ লক্ষ্য slug নয়, পণ্য — তাই ঠিকানা আবার বদলালেও পুরনো সব ঠিকানা সোজা নতুনটায় যায় (শিকল হয় না)।
 *
 * @property int $id
 * @property int $product_id
 * @property string $from_slug
 * @property int $hits
 */
class PageRedirect extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_page_redirects';

    protected $fillable = ['company_id', 'product_id', 'from_slug', 'hits', 'last_hit_at', 'created_by'];

    protected function casts(): array
    {
        return ['hits' => 'integer', 'last_hit_at' => 'datetime'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
