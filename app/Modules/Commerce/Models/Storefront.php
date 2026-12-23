<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Modules\Commerce\Support\StorefrontStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * একটা অনলাইন দোকান (NEXUS dc_storefronts)। এক শাখার, এক দামের তালিকার, এক বা একাধিক গুদামের মাল বেচে।
 *
 * ⛔ দাম আর মজুদ এখানে রাখা হয় না: দাম দোকানের দামের তালিকা থেকে, মজুদ দোকানের গুদামগুলো থেকে ([[ShopShelf]])।
 *
 * @property int $branch_id
 * @property string $code
 * @property string $name_en
 * @property string|null $name_bn
 * @property int|null $price_list_id
 * @property StorefrontStatus $status
 * @property string $default_locale
 * @property string $currency
 * @property int|null $low_stock_below
 * @property string|null $preview_password_hash
 * @property bool $noindex
 * @property bool $phone_code_required
 * @property bool $sign_in_google
 * @property bool $sign_in_microsoft
 * @property bool $show_sold_out
 * @property bool $trade_open D5গ — B2B ক্রেতার জন্য খোলা ([[TradeBuyers]])
 * @property int|null $trade_price_list_id
 * @property string $trade_min_order
 * @property string $min_order
 * @property bool $referral_on D5ছ ([[Referrals]])
 * @property string $referral_reward
 * @property string $referral_percent
 * @property string $referral_min_order
 * @property \Illuminate\Support\Carbon|null $live_at
 * @property \Illuminate\Support\Carbon|null $closed_at
 */
class Storefront extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⭐ হেডারের শাখা — দোকানের তালিকা আর দোকান ধরে চলা সব তালিকা (storefronts.branch_id)
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;
    use SoftDeletes;

    protected $table = 'commerce_storefronts';

    /** ⓘ নতুন দোকান বিজ্ঞাপনের মাপের আগে জিজ্ঞেস করে (abos-64; আন্তর্জাতিক নিয়ম) — দোকান বন্ধ করতে পারে */
    protected $attributes = ['ads_consent' => true];

    protected $fillable = [
        'company_id', 'branch_id', 'code', 'name_en', 'name_bn', 'price_list_id', 'status', 'default_locale', 'currency', 'show_currencies', 'ads_consent',
        'low_stock_below', 'preview_password_hash', 'noindex', 'phone_code_required', 'sign_in_google', 'sign_in_microsoft',
        'show_sold_out', 'trade_open', 'trade_price_list_id', 'trade_min_order', 'min_order', 'cod_max', 'cod_otp_over',
        'slots_on', 'ask_bin', 'slot_windows', 'slot_days', 'slot_capacity', 'slot_lead_minutes', 'cart_steps', 'cart_coupon', 'gift_wrap_product_id',
        'pickup_hours', 'pickup_note', 'pickup_lat', 'pickup_lng', 'prices_ex_vat',
        'referral_on', 'referral_reward', 'referral_percent', 'referral_min_order', 'live_at', 'closed_at', 'created_by', 'robots_txt',
        // ⭐ গ্যাপ ৩০ — টাকা না এলে কত ঘণ্টা পরে নিজে বাতিল; খালি = বন্ধ ([[UnpaidOrderCancels]])
        'unpaid_cancel_hours', 'unpaid_cancel_since', 'buyer_cancel_minutes', 'max_orders_per_day',
        // ⭐ গ্যাপ ৩২ — দোকান থেকে নেওয়ায় কোড লাগে ([[PickupCodes]])
        'pickup_code_required', 'zones_only', 'buyers_only', 'terms_slug', 'buyer_address_edit', 'price_drop_sms', 'order_sms', 'cart_reminders', 'feed_in_stock_only',
    ];

    // ⭐ D6খ — ফিডের চাবিও গোপন
    protected $hidden = ['preview_password_hash', 'feed_token', 'api_key_hash'];

    /**
     * ⭐ হেডারের শাখার দোকানগুলোর id (মুছে ফেলাও) — দোকান ধরে চলা তালিকার whereIn('storefront_id', …)-এ।
     *
     * @return Builder<static>
     */
    public static function viewedIds(): Builder
    {
        return static::query()->withTrashed()->inViewedBranch()->select('commerce_storefronts.id');
    }

    /** ⛔ গোপন ঘর অডিটের ঘর-ধরা ইতিহাসেও নয় — AuditEngine $hidden দেখে না */
    public function auditIgnores(): array
    {
        return ['preview_password_hash', 'feed_token', 'api_key_hash'];
    }

    protected function casts(): array
    {
        return [
            'status' => StorefrontStatus::class,
            'low_stock_below' => 'integer',
            'unpaid_cancel_hours' => 'integer',
            'unpaid_cancel_since' => 'datetime',
            'buyer_cancel_minutes' => 'integer',
            'max_orders_per_day' => 'integer',
            'noindex' => 'boolean',
            'phone_code_required' => 'boolean',
            'pickup_code_required' => 'boolean',
            'zones_only' => 'boolean',
            'buyers_only' => 'boolean',
            // ⭐ গ্যাপ ৪৬ ([[BuyerAddressFix]])
            'buyer_address_edit' => 'boolean',
            'price_drop_sms' => 'boolean',
            'order_sms' => 'boolean',
            'cart_reminders' => 'boolean',
            'feed_in_stock_only' => 'boolean',
            'sign_in_google' => 'boolean',
            'sign_in_microsoft' => 'boolean',
            'show_sold_out' => 'boolean',
            // ⭐ D6 — ক্রেতাকে আর কোন মুদ্রায় দাম দেখানো যায় (আন্দাজে)
            'show_currencies' => 'array',
            // ⭐ D6 কনসেন্ট — বিজ্ঞাপনের মাপের আগে জিজ্ঞেস
            'ads_consent' => 'boolean',
            'trade_open' => 'boolean',
            'trade_price_list_id' => 'integer',
            'trade_min_order' => 'decimal:4',
            'min_order' => 'decimal:4',
            'cod_max' => 'decimal:4',
            'cod_otp_over' => 'decimal:4',
            'slots_on' => 'boolean',
            'ask_bin' => 'boolean',
            'slot_windows' => 'array',
            'slot_days' => 'integer',
            'slot_capacity' => 'integer',
            'slot_lead_minutes' => 'integer',
            'cart_steps' => 'array',
            'prices_ex_vat' => 'boolean',
            'pickup_lat' => 'decimal:7',
            'pickup_lng' => 'decimal:7',
            'referral_on' => 'boolean',
            'referral_reward' => 'decimal:4',
            'referral_percent' => 'decimal:2',
            'referral_min_order' => 'decimal:4',
            'live_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** @return HasMany<StorefrontDomain, $this> */
    public function domains(): HasMany
    {
        return $this->hasMany(StorefrontDomain::class);
    }

    /** @return HasMany<StorefrontWarehouse, $this> */
    public function warehouses(): HasMany
    {
        return $this->hasMany(StorefrontWarehouse::class);
    }

    /** @return HasMany<StorefrontProduct, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(StorefrontProduct::class);
    }

    /**
     * ⭐ E6 — ফেলে যাওয়া কার্টের ধাপ (প্রতিটা আগেরটার কত ঘণ্টা পরে); ফাঁকা = আগের নিয়ম ([[CartReminders]])।
     *
     * @return list<int>
     */
    public function cartSteps(): array
    {
        return array_values(array_filter(array_map('intval', (array) ($this->cart_steps ?? [])), fn (int $h) => $h >= 1));
    }

    /**
     * ⭐ দোকান কি ভ্যাটসহ দাম দেখায় — বিক্রির ভ্যাট চালু আর দোকান "ভ্যাট ছাড়া দেখাও" বাছেনি (ডিফল্ট ভ্যাটসহ)।
     * ⓘ ভ্যাট বন্ধ থাকলে প্রশ্নই নেই — দাম যা, বিলও তা।
     */
    public function showsVatInside(): bool
    {
        return (bool) app(\App\Core\Services\SettingsService::class)->get('sales.vat_enabled', false) && ! $this->prices_ex_vat;
    }

    /** ⭐ E10 — পিকআপের জায়গার ম্যাপ-লিংক (দুই স্থানাঙ্কই থাকলে); কেবল লিংক — পাতায় বাইরের কিছু চলে না (CSP) */
    private static function plainDegrees(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    public function mapLink(): ?string
    {
        if ($this->pickup_lat === null || $this->pickup_lng === null) {
            return null;
        }

        // ⓘ ক-৬ (১৯ ডিসেম্বর ২০২৬): decimal:7 লেখাটাই, শেষের শূন্য ছাঁটা — float-এ ঘোরানো লাগে না
        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode(self::plainDegrees((string) $this->pickup_lat).','.self::plainDegrees((string) $this->pickup_lng));
    }

    /** ⓘ পর্দার ভাষায় নাম; বাংলা না থাকলে ইংরেজি। */
    public function name(): string
    {
        return app()->getLocale() === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : $this->name_en;
    }
}
