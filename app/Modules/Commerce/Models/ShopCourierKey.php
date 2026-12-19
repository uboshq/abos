<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gap 80 — one shop's own keys at one courier (its own merchant account). Booking and tracking for that shop's orders
 * use these keys ([[CourierAccount::forShop()]]); everything else (COD method, hook address, on/off) stays the company's.
 *
 * ⛔ `credentials` encrypted — never on a page, in JSON or in the audit book.
 *
 * @property int $storefront_id
 * @property int $courier_id
 * @property array<string, string> $credentials
 */
class ShopCourierKey extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_shop_courier_keys';

    protected $fillable = ['company_id', 'storefront_id', 'courier_id', 'credentials', 'created_by'];

    protected $hidden = ['credentials'];

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['credentials'];
    }

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array'];
    }

    /** @return BelongsTo<CourierAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CourierAccount::class, 'courier_id');
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }
}
