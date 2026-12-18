<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ২৬১ — বসানো যন্ত্রের এক মিটার রিডিং (দশমিকে দুই ঘর, লেখা হিসেবে) */
class EquipmentReading extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_equipment_readings';

    protected $fillable = ['company_id', 'equipment_id', 'reading', 'read_on', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['reading' => 'decimal:2', 'read_on' => 'date'];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}
