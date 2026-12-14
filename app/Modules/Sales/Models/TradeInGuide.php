<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\UsedGrade;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ⭐ পুরনো ফোনের দামের গাইড — মডেল × গ্রেড → সবচেয়ে বেশি কত দেওয়া যায় (NEXUS-এর নিয়ম; [[TradeInService::approverFor()]])।
 *
 * ⓘ এক মডেলের এক গ্রেডে একটাই সারি; দাম বদলালে IsAudited আগের দাম রাখে।
 */
class TradeInGuide extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    protected $table = 'sal_trade_in_guides';

    protected $fillable = ['company_id', 'model_product_id', 'grade_id', 'price', 'created_by'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4'];
    }

    /** @return BelongsTo<Product, $this> */
    public function modelProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'model_product_id');
    }

    /** @return BelongsTo<UsedGrade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(UsedGrade::class, 'grade_id');
    }

    /** এই মডেল আর গ্রেডের গাইড-দাম — না থাকলে null */
    public static function priceFor(int $modelId, int $gradeId): ?string
    {
        $price = static::query()->where('model_product_id', $modelId)->where('grade_id', $gradeId)->value('price');

        return $price === null ? null : bcadd((string) $price, '0', 4);
    }
}
