<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * কোম্পানির একটা কুরিয়ারের হিসাব (D4, 20 Dec 2026)।
 *
 * ⛔ `credentials` encrypted, `hook_token` গোপন — কোনো পাতায়, JSON-এ বা নিরীক্ষার খাতায় যায় না।
 *
 * @property string $courier
 * @property int $payment_method_id
 * @property array<string, string> $credentials
 * @property string $hook_token
 * @property bool $sandbox
 * @property bool $is_active
 */
class CourierAccount extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⭐ D7 — own = নিজের রাইডার (চাবি নেই, ধাপ [[RiderRun]] থেকে) */
    public const COURIERS = ['pathao', 'steadfast', 'redx', 'own'];

    /** ⓘ বাইরের সার্ভার আছে এমন কুরিয়ার — অঞ্চল (জোন) আর অর্ডারের পাতার বুকিং এগুলোতেই */
    public const OUTSIDE = ['pathao', 'steadfast', 'redx'];

    /** ⓘ প্রতিটা কুরিয়ারের কোন কোন চাবি লাগে — ফর্ম আর যাচাই এখান থেকে */
    public const FIELDS = [
        'pathao' => ['client_id', 'client_secret', 'username', 'password', 'store_id', 'webhook_secret'],
        'steadfast' => ['api_key', 'secret_key'],
        'redx' => ['access_token'],
        'own' => [],
    ];

    protected $table = 'commerce_couriers';

    /** Gap 80: a copy carrying one shop's own keys — only for talking to the courier, never saved */
    private bool $borrowed = false;

    protected $fillable = ['company_id', 'courier', 'payment_method_id', 'credentials', 'hook_token', 'sandbox', 'is_active', 'created_by'];

    protected $hidden = ['credentials', 'hook_token'];

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['credentials', 'hook_token'];
    }

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'sandbox' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * Gap 80: the account as one shop should use it — that shop's own keys if it has them, else the company's.
     * The copy keeps the company account's id (the parcel stays on it) and refuses to be saved or deleted.
     */
    public function forShop(?int $storefrontId): self
    {
        if ($storefrontId === null || ! in_array($this->courier, self::OUTSIDE, true)) {
            return $this;
        }

        $keys = ShopCourierKey::query()->where('courier_id', $this->id)->where('storefront_id', $storefrontId)->first();

        return $keys === null ? $this : $this->withKeys($keys);
    }

    public function withKeys(ShopCourierKey $keys): self
    {
        $copy = clone $this;
        $copy->borrowed = true;
        $copy->credentials = $keys->credentials;
        $copy->syncOriginalAttribute('credentials');

        return $copy;
    }

    public function isBorrowed(): bool
    {
        return $this->borrowed;
    }

    public function save(array $options = []): bool
    {
        if ($this->borrowed) {
            throw new LogicException('A courier account carrying a shop\'s keys is never saved.');
        }

        return parent::save($options);
    }

    public function delete(): ?bool
    {
        if ($this->borrowed) {
            throw new LogicException('A courier account carrying a shop\'s keys is never deleted.');
        }

        return parent::delete();
    }

    public function secret(string $key): string
    {
        return (string) ($this->credentials[$key] ?? '');
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
