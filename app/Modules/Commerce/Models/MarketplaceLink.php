<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D6ঘ — Daraz/Shopify/WooCommerce জোড়া ([[Marketplaces]])। ⛔ `credentials` encrypted, পাতায়/JSON-এ/নিরীক্ষায় নয়।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $customer_id
 * @property string $kind
 * @property string $name
 * @property array<string, string> $credentials
 * @property string $hook_token
 * @property bool $is_active
 * @property bool $push_stock
 */
class MarketplaceLink extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    public const KINDS = ['daraz', 'shopify', 'woocommerce'];

    /** ⓘ প্রতিটার কোন ঘর লাগে — ফর্ম আর যাচাই এখান থেকে */
    public const FIELDS = [
        'daraz' => ['app_key', 'app_secret', 'access_token'],
        'shopify' => ['shop_domain', 'admin_token', 'webhook_secret', 'location_id'],
        'woocommerce' => ['base_url', 'consumer_key', 'consumer_secret', 'webhook_secret'],
    ];

    /** ⓘ এগুলো গোপন নয় — পাতায় দেখানো যায় */
    public const PLAIN = ['shop_domain', 'base_url', 'location_id', 'app_key'];

    protected $table = 'commerce_marketplace_links';

    protected $fillable = ['company_id', 'storefront_id', 'customer_id', 'kind', 'name', 'credentials', 'hook_token', 'is_active', 'push_stock',
        'pulled_until', 'last_push_at', 'last_error'];

    protected $hidden = ['credentials', 'hook_token'];

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['credentials', 'hook_token'];
    }

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'is_active' => 'boolean', 'push_stock' => 'boolean', 'pulled_until' => 'datetime', 'last_push_at' => 'datetime'];
    }

    public function secret(string $key): string
    {
        return (string) ($this->credentials[$key] ?? '');
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
