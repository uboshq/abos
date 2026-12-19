<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ গ্যাপ ৫৬ — জোনের চার্জের একটা ধাপ: মাল goods_from বা বেশি হলে চার্জ ([[DeliveryZone::chargeFor()]])।
 *
 * @property int $zone_id
 * @property string $basis goods | weight (গ্যাপ ৬৬)
 * @property string $goods_from ধাপের শুরু — মালের অঙ্ক, বা ওজনে গ্রাম
 * @property string $charge
 */
class ZoneRate extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ জোনপিছু বড়জোর এত ধাপ */
    public const MAX_PER_ZONE = 10;

    /** ⭐ গ্যাপ ৬৬ — ধাপের ভিত্তি: মালের অঙ্ক বা ওজন (গ্রাম) */
    public const GOODS = 'goods';

    public const WEIGHT = 'weight';

    protected $table = 'commerce_zone_rates';

    protected $fillable = ['company_id', 'zone_id', 'basis', 'goods_from', 'charge'];

    protected function casts(): array
    {
        return ['goods_from' => 'decimal:4', 'charge' => 'decimal:4'];
    }

    /** @return BelongsTo<DeliveryZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'zone_id');
    }
}
