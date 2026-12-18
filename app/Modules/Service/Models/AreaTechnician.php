<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ৩১১ — এলাকার নিজের টেকনিশিয়ান (FSM-এর "territory owner"): সেই এলাকার যন্ত্রের ভিজিটে আগে থেকে বাছা */
class AreaTechnician extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_area_technicians';

    protected $fillable = ['company_id', 'area', 'technician_id', 'created_by'];

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class)->withoutGlobalScopes();
    }

    /** এলাকার টেকনিশিয়ানের id (না থাকলে null) */
    public static function for(?string $area): ?int
    {
        $area = trim((string) $area);
        if ($area === '') {
            return null;
        }
        $id = self::query()->where('area', $area)->value('technician_id');

        return $id === null ? null : (int) $id;
    }
}
