<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ গ্যাপ ২৩ — দোকানের ঘোষণার পট্টি ([[ShopNotices]])।
 *
 * @property int $storefront_id
 * @property \Illuminate\Support\Carbon $starts_at
 * @property \Illuminate\Support\Carbon|null $ends_at
 * @property string $text_en
 * @property string|null $text_bn
 * @property string|null $link_url
 * @property string $tone
 * @property bool $is_active
 */
class ShopNotice extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const TONES = ['info', 'success', 'warning'];

    protected $table = 'commerce_shop_notices';

    protected $fillable = ['company_id', 'storefront_id', 'starts_at', 'ends_at', 'text_en', 'text_bn', 'link_url', 'tone', 'is_active', 'created_by'];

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

    public function text(): string
    {
        return app()->getLocale() === 'bn' && filled($this->text_bn) ? (string) $this->text_bn : $this->text_en;
    }
}
