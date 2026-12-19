<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ডেলিভারির জোন (D4, 20 Dec 2026) — এলাকার নামগুলো → কোন কুরিয়ার, কুরিয়ারের শহর/জোন/এলাকার নম্বর, ক্রেতার চার্জ, কত দিনে।
 *
 * @property string $name
 * @property string $areas
 * @property string|null $courier
 * @property int|null $city_ref
 * @property int|null $zone_ref
 * @property int|null $area_ref
 * @property string $charge
 * @property int $days
 * @property bool $is_active
 */
class DeliveryZone extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_delivery_zones';

    protected $fillable = ['company_id', 'name', 'areas', 'courier', 'city_ref', 'zone_ref', 'area_ref', 'charge', 'days', 'is_active'];

    protected function casts(): array
    {
        return ['city_ref' => 'integer', 'zone_ref' => 'integer', 'area_ref' => 'integer', 'days' => 'integer', 'is_active' => 'boolean', 'charge' => 'decimal:4'];
    }

    /** @return list<string> ছোট হাতের, ফাঁকা বাদ */
    public function areaNames(): array
    {
        return array_values(array_filter(array_map(fn (string $a) => mb_strtolower(trim($a)), explode(',', (string) $this->areas)), fn (string $a) => $a !== ''));
    }

    /** ⓘ অর্ডারের এলাকা কোন জোনে — প্রথম চালু জোন যার নামের তালিকায় এলাকাটা আছে */
    public static function forArea(?string $area): ?self
    {
        $needle = mb_strtolower(trim((string) $area));

        if ($needle === '') {
            return null;
        }

        foreach (self::query()->where('is_active', true)->orderBy('id')->get() as $zone) {
            if (in_array($needle, $zone->areaNames(), true)) {
                return $zone;
            }
        }

        return null;
    }
}
