<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D5জ — চেকআউটে থেমে যাওয়া কার্ট ([[CartReminders]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int|null $customer_id
 * @property string $phone
 * @property string $phone_key
 * @property array<int, array{product_id: int, qty: string}> $lines
 * @property bool $consent
 * @property string $status
 * @property int $reminders
 * @property string $token
 * @property string|null $coupon_code
 */
class Cart extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const OPEN = 'open';

    public const CONVERTED = 'converted';

    public const STOPPED = 'stopped';

    public const EXPIRED = 'expired';

    /** ⓘ সর্বোচ্চ মনে করানো, আর কত দিন পর্যন্ত */
    public const MAX_REMINDERS = 2;

    public const KEEP_DAYS = 7;

    /** ⭐ E6 — দোকানের নিজের ধাপ: সর্বোচ্চ কয়টা, আর সব মিলিয়ে কত ঘণ্টা (কার্ট থাকে [[KEEP_DAYS]] দিন) */
    public const MAX_STEPS = 5;

    public const MAX_STEP_HOURS = 168;

    protected $table = 'commerce_carts';

    protected $fillable = ['company_id', 'storefront_id', 'customer_id', 'phone', 'phone_key', 'name', 'lines', 'consent', 'status', 'reminders', 'last_reminded_on', 'token', 'coupon_code'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'consent' => 'boolean', 'last_reminded_on' => 'date', 'reminders' => 'integer'];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class, 'storefront_id');
    }

    /** ⓘ ফেরার লিংকের টোকেন গোপন, phone_key খোঁজার ছাপ, মনে করানোর গোনা যন্ত্রের — অডিটে কেবল কার্টের সারি আর অবস্থা */
    public function auditIgnores(): array
    {
        return ['token', 'phone_key', 'reminders', 'last_reminded_on'];
    }
}
