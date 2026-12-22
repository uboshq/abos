<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * ⭐ কাজের জায়গা — মেশিন, লাইন বা হাতের কাজের টেবিল; ঘণ্টায় শ্রমের হার আর মেশিনের হার আলাদা (প্রোডাকশন স্যুট ধাপ ৪)।
 * ⓘ আলাদা কেন: পার্থক্যের রিপোর্টে "লোক বেশি লাগল" আর "মেশিন বেশি চলল" দুইটা আলাদা কথা।
 *
 * @property int|null $shifts
 * @property string|null $shift_hours
 * @property int|null $units
 * @property string|null $efficiency
 * @property string|null $off_days
 */
class WorkCenter extends Model
{
    use BelongsToCompany;
    use HasActiveState;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    /** ⭐ outside = বাইরের কারিগর (ধাপ ৫): সময় লেখা নয়, মাল পাঠানো আর মজুরির বিল */
    public const OUTSIDE = 'outside';

    public const KINDS = ['machine', 'line', 'manual', self::OUTSIDE];

    protected $table = 'prd_work_centers';

    protected $fillable = ['company_id', 'code', 'name_en', 'name_bn', 'kind', 'labour_rate', 'machine_rate', 'is_active', 'note', 'created_by',
        'shifts', 'shift_hours', 'units', 'efficiency', 'off_days'];

    /** ⓘ ISO বার — ১ সোম … ৭ রবি; বাংলাদেশের সাপ্তাহিক ছুটি শুক্র (৫) */
    public const WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];

    protected function casts(): array
    {
        return ['labour_rate' => 'decimal:4', 'machine_rate' => 'decimal:4', 'is_active' => 'boolean',
            'shifts' => 'integer', 'shift_hours' => 'decimal:2', 'units' => 'integer', 'efficiency' => 'decimal:2'];
    }

    public function name(?string $locale = null): string
    {
        $bn = ($locale ?? app()->getLocale()) === 'bn' && (string) $this->name_bn !== '';

        return (string) ($bn ? $this->name_bn : $this->name_en);
    }

    /** ঘণ্টার মোট হার — শ্রম + মেশিন */
    public function isOutside(): bool
    {
        return $this->kind === self::OUTSIDE;
    }

    /** @return list<int> সাপ্তাহিক ছুটির বার (ISO) */
    public function offDays(): array
    {
        $days = array_map('intval', array_filter(explode(',', (string) ($this->off_days ?? '')), fn (string $d) => trim($d) !== ''));

        return array_values(array_intersect(self::WEEKDAYS, $days));
    }

    /**
     * ⭐ একটা খোলা দিনের মিনিট = শিফট × শিফটের ঘণ্টা × ৬০ × একসাথে চলা মেশিন × দক্ষতা % (SAP-এর available capacity:
     *   operating time × capacities × utilisation)। সাপ্তাহিক ছুটির দিনে শূন্য; বন্ধের তালিকা [[CapacityPlan]] দেখে।
     */
    public function minutesOn(CarbonInterface $day): string
    {
        if ($this->isOutside() || in_array($day->dayOfWeekIso, $this->offDays(), true)) {
            return '0';
        }

        $hours = bcmul((string) max(0, (int) $this->shifts), (string) ($this->shift_hours ?? '0'), 4);
        $minutes = bcmul(bcmul($hours, '60', 4), (string) max(0, (int) $this->units), 4);

        return bcdiv(bcmul($minutes, (string) ($this->efficiency ?? '100'), 4), '100', 2);
    }

    /**
     * ⭐ বন্ধের পরে দিনের মিনিট (রক্ষণাবেক্ষণ, ২৩ ডিসেম্বর ২০২৬) — বিকল বা সার্ভিসের ঘড়ির মিনিট দিনের ঘড়ির মিনিটের অংশ হিসেবে কাটা,
     *   দক্ষতা আর মেশিন সংখ্যা আগের মতোই ([[Maintenance::downMinutes()]])। পুরো দিন বন্ধ = শূন্য।
     */
    public function minutesAfterDown(CarbonInterface $day, int $downMinutes): string
    {
        $full = $this->minutesOn($day);
        // ⓘ bcmath — ঘণ্টা দশমিকে (৭.৫), float নয় (MoneyIsNeverAFloatTest)
        $clock = bcmul(bcmul((string) max(0, (int) $this->shifts), (string) ($this->shift_hours ?? '0'), 4), '60', 4);
        if ($downMinutes <= 0 || bccomp($clock, '0', 4) <= 0) {
            return $full;
        }
        $remaining = bcsub($clock, (string) $downMinutes, 4);
        $left = bccomp($remaining, '0', 4) > 0 ? bcdiv($remaining, $clock, 6) : '0';

        return bcmul($full, $left, 2);
    }

    public function hourlyRate(): string
    {
        return bcadd((string) $this->labour_rate, (string) $this->machine_rate, 4);
    }
}
