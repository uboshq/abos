<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ রেস্টুরেন্টের যন্ত্রপাতি — চুলা, ফ্রিজ, ওভেন; কবে সার্ভিস হলো, পরেরটা কবে ([[EquipmentController]]) */
class Equipment extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    public const WORKING = 'working';

    public const DOWN = 'down';

    public const RETIRED = 'retired';

    public const STATUSES = [self::WORKING, self::DOWN, self::RETIRED];

    protected $table = 'rest_equipment';

    protected $fillable = [
        'company_id', 'branch_id', 'name', 'code', 'location', 'bought_on',
        'service_every_days', 'last_serviced_on', 'status', 'note', 'created_by',
    ];

    protected $casts = [
        'bought_on' => 'immutable_date',
        'last_serviced_on' => 'immutable_date',
        'service_every_days' => 'integer',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** পরের সার্ভিস — শেষ সার্ভিস (না থাকলে কেনার দিন) + নিয়মের দিন; নিয়ম না থাকলে নেই */
    public function nextServiceOn(): ?CarbonImmutable
    {
        $from = $this->last_serviced_on ?? $this->bought_on;

        return $this->service_every_days && $from !== null ? $from->addDays($this->service_every_days) : null;
    }

    public function serviceDueWithin(int $days): bool
    {
        $next = $this->nextServiceOn();

        return $this->status !== self::RETIRED && $next !== null && $next->lte(CarbonImmutable::today()->addDays($days));
    }
}
