<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ গ্যাপ ২০ — দোকানের সাময়িক বন্ধ ([[ShopPauses]])।
 *
 * @property int $storefront_id
 * @property \Illuminate\Support\Carbon $starts_at
 * @property \Illuminate\Support\Carbon|null $ends_at
 * @property string $message_en
 * @property string|null $message_bn
 * @property bool $is_active
 */
class ShopPause extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_shop_pauses';

    protected $fillable = ['company_id', 'storefront_id', 'starts_at', 'ends_at', 'message_en', 'message_bn', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return [
            'storefront_id' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    public function message(): string
    {
        return app()->getLocale() === 'bn' && filled($this->message_bn) ? (string) $this->message_bn : $this->message_en;
    }
}
