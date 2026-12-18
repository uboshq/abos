<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * ⭐ দোকানের নিজের একটা পাতা ([[ContentPageController]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property string $slug
 * @property string $title_en
 * @property string|null $title_bn
 * @property string|null $body_en
 * @property string|null $body_bn
 * @property list<int>|null $products
 * @property bool $is_published
 * @property bool $in_footer
 */
class ContentPage extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const MAX_PRODUCTS = 12;

    public const MAX_BODY = 20000;

    protected $table = 'commerce_content_pages';

    protected $fillable = ['company_id', 'storefront_id', 'slug', 'title_en', 'title_bn', 'body_en', 'body_bn', 'seo_description', 'products',
        'is_published', 'in_footer', 'sort', 'created_by'];

    protected function casts(): array
    {
        return ['products' => 'array', 'is_published' => 'boolean', 'in_footer' => 'boolean', 'sort' => 'integer'];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }

    public function title(): string
    {
        return app()->getLocale() === 'bn' && filled($this->title_bn) ? (string) $this->title_bn : $this->title_en;
    }

    /**
     * ⛔ লেখা Markdown থেকে HTML — লেখকের HTML কেটে ফেলা হয়, javascript: ধরনের লিংক নয়; তাই পাতায় কোনো স্ক্রিপ্ট ঢোকে না (CSP-ও বাধা দেয়)।
     */
    public function html(?string $locale = null): string
    {
        $body = ($locale ?? app()->getLocale()) === 'bn' && filled($this->body_bn) ? (string) $this->body_bn : (string) $this->body_en;

        return $body === '' ? '' : Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }
}
