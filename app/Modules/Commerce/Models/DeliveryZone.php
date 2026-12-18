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
        return ['city_ref' => 'integer', 'zone_ref' => 'integer', 'area_ref' => 'integer', 'days' => 'integer', 'is_active' => 'boolean'];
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

    /** ⭐ গ্যাপ ৫৬ — মালের অঙ্ক ধরে চার্জের ধাপ @return \Illuminate\Database\Eloquent\Relations\HasMany<ZoneRate, $this> */
    public function rates(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ZoneRate::class, 'zone_id')->orderBy('goods_from');
    }

    /**
     * ⭐ গ্যাপ ৫৬ — এই অঙ্কের মালে চার্জ: সবচেয়ে বড় যে ধাপের goods_from ≤ মাল, তার চার্জ; কোনো ধাপ না মিললে মূল চার্জ।
     * ⓘ ধাপ মূল চার্জের কম হয় না ([[CourierController::saveZone()]]) — কম মানে ছাড়, সেটা ফ্রি ডেলিভারির সই হওয়া নিয়মে।
     */
    public function chargeFor(string $goods): string
    {
        $rate = $this->rates()->where('goods_from', '<=', $goods)->reorder('goods_from', 'desc')->first();

        return $rate !== null ? (string) $rate->charge : (string) $this->charge;
    }

    /** ⓘ ফর্মে দেখানো লেখা: প্রতি লাইনে "মাল=চার্জ" */
    public function ratesText(): string
    {
        return $this->rates->map(fn (ZoneRate $r) => rtrim(rtrim((string) $r->goods_from, '0'), '.').'='.rtrim(rtrim((string) $r->charge, '0'), '.'))->implode("\n");
    }
}
