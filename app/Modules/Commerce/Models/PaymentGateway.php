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
 * কোম্পানির একটা অনলাইন পেমেন্ট গেটওয়ে (D3, 19 Dec 2026)।
 *
 * ⛔ `credentials` encrypted — কোনো পাতায়, JSON-এ বা নিরীক্ষার খাতায় যায় না (`$hidden`, [[auditIgnores()]])।
 *
 * @property string $gateway
 * @property int $payment_method_id
 * @property array<string, string> $credentials
 * @property bool $sandbox
 * @property bool $emi
 * @property bool $is_active
 */
class PaymentGateway extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const GATEWAYS = ['sslcommerz', 'bkash', 'nagad'];

    /** ⓘ প্রতিটা গেটওয়ের কোন কোন চাবি লাগে — ফর্ম আর যাচাই এখান থেকে */
    public const FIELDS = [
        'sslcommerz' => ['store_id', 'store_password'],
        'bkash' => ['username', 'password', 'app_key', 'app_secret'],
        'nagad' => ['merchant_id', 'merchant_private_key', 'nagad_public_key'],
    ];

    protected $table = 'commerce_gateways';

    protected $fillable = ['company_id', 'gateway', 'payment_method_id', 'credentials', 'sandbox', 'emi', 'is_active', 'created_by'];

    protected $hidden = ['credentials'];

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['credentials'];
    }

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'sandbox' => 'boolean', 'emi' => 'boolean', 'is_active' => 'boolean'];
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
