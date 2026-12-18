<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
