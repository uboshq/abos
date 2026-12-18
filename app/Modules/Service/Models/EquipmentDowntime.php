<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** ⭐ ফাঁক ৩৩৯ — যন্ত্র একবার বন্ধ থাকা: কবে থেকে কবে, কেন ([[Equipment]]); up_at ফাঁকা = এখনও বন্ধ। */
class EquipmentDowntime extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_equipment_downtimes';

    protected $fillable = ['company_id', 'equipment_id', 'down_at', 'up_at', 'note', 'down_by', 'up_by'];

    protected function casts(): array
    {
        return ['down_at' => 'datetime', 'up_at' => 'datetime'];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    /** ⭐ ফাঁক ৩৪৬ — কে বন্ধ লিখলেন, কে চালু */
    public function downUser(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'down_by');
    }

    public function upUser(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'up_by');
    }

    /** বন্ধ থাকার ঘণ্টা — সময়কালের ভেতরের অংশটুকু (না দিলে পুরোটা; এখনও বন্ধ হলে এখন পর্যন্ত) */
    public function hours(?Carbon $from = null, ?Carbon $to = null): int
    {
        $start = $from !== null && $this->down_at->lt($from) ? $from : $this->down_at;
        $end = $this->up_at ?? Carbon::now();
        if ($to !== null && $end->gt($to)) {
            $end = $to;
        }

        return $end->lte($start) ? 0 : (int) floor($start->diffInMinutes($end) / 60);
    }
}
