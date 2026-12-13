<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Support\Money;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * দাম বদলের কাগজের একটা সারি — একটা পণ্য, কাগজ তোলার মুহূর্তের কেনা দাম আর বিক্রয়-দাম, আর চাওয়া নতুন দাম।
 *
 * ⓘ waiting → applied (বসেছে) বা skipped (বসেনি — `note`-এ কারণ: মাঝে দাম অন্য পথে বদলেছিল, পণ্য বন্ধ…)।
 */
class PriceChangeLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const WAITING = 'waiting';

    public const APPLIED = 'applied';

    public const SKIPPED = 'skipped';

    protected $table = 'sal_price_change_lines';

    protected $fillable = ['company_id', 'price_change_id', 'product_id', 'cost', 'old_price', 'new_price', 'status', 'note'];

    protected function casts(): array
    {
        return [
            'cost' => 'decimal:4',
            'old_price' => 'decimal:4',
            'new_price' => 'decimal:4',
        ];
    }

    public function belowCost(): bool
    {
        return $this->cost !== null && bccomp((string) $this->new_price, (string) $this->cost, 4) < 0;
    }

    /** "+৳2,000 · +8.7%" — অনুমোদনকারী আর ছাপায় একই লেখা */
    public function changeText(): string
    {
        $diff = bcsub((string) $this->new_price, (string) $this->old_price, 4);
        $sign = bccomp($diff, '0', 4) >= 0 ? '+' : '−';
        $abs = ltrim($diff, '-');
        $pct = bccomp((string) $this->old_price, '0', 4) > 0
            ? self::tenths(bcdiv(bcmul($abs, '100', 6), (string) $this->old_price, 6))
            : null;

        return $sign.Money::format($abs).($pct === null ? '' : ' · '.$sign.$pct.'%');
    }

    /** @return BelongsTo<PriceChange, $this> */
    /** শতাংশ এক ঘর দশমিকে, অর্ধেক হলে উপরে — bcmath-এ, float নয় ([[MoneyIsNeverAFloatTest]]); ঋণাত্মক আসে না (abs থেকে) */
    private static function tenths(string $percent): string
    {
        $rounded = bcdiv(bcadd(bcmul($percent, '10', 6), '0.5', 6), '1', 0);
        $whole = bcdiv($rounded, '10', 0);

        return number_format((int) $whole).'.'.bcmod($rounded, '10');
    }

    public function priceChange(): BelongsTo
    {
        return $this->belongsTo(PriceChange::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
