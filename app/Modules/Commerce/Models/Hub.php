<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D7 (29 Dec 2026) — হাব / ডার্ক স্টোর: দোকানের একটা গুদাম, কিছু এলাকায় মিনিটে পৌঁছায় ([[QuickCommerce::hubFor()]])।
 *
 * @property list<string> $areas
 */
class Hub extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_hubs';

    protected $fillable = ['company_id', 'storefront_id', 'warehouse_id', 'name', 'areas', 'promise_minutes', 'opens_at', 'closes_at', 'max_open', 'is_active'];

    protected function casts(): array
    {
        return ['areas' => 'array', 'promise_minutes' => 'integer', 'max_open' => 'integer', 'is_active' => 'boolean'];
    }

    /** ⓘ এলাকার নাম ছোট হাতের, ফাঁকা বাদ — মেলানো এভাবেই */
    public static function key(?string $area): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string) $area) ?? ''));
    }

    public function serves(?string $area): bool
    {
        $key = self::key($area);

        return $key !== '' && in_array($key, array_map(self::key(...), $this->areas ?? []), true);
    }

    /** ⓘ খোলার সময় না দিলে সারাদিন; রাত পেরোনো সময়ও চলে (যেমন 18:00–02:00) */
    public function isOpenAt(\DateTimeInterface $at): bool
    {
        if ($this->opens_at === null || $this->closes_at === null) {
            return true;
        }

        $now = $at->format('H:i:s');
        $open = substr((string) $this->opens_at, 0, 8);
        $close = substr((string) $this->closes_at, 0, 8);

        return $open <= $close ? ($now >= $open && $now < $close) : ($now >= $open || $now < $close);
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
