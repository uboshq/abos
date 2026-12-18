<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ২৬২ — বসানো যন্ত্রের একটা সার্ভিস; সময়মতো = যেদিন বাকি ছিল তার মধ্যে বা আগে */
class EquipmentService extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_equipment_services';

    protected $fillable = ['company_id', 'equipment_id', 'done_on', 'was_due_on', 'reading', 'note', 'done_by'];

    protected function casts(): array
    {
        return ['done_on' => 'date', 'was_due_on' => 'date', 'reading' => 'decimal:2'];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function doer(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'done_by');
    }

    public function onTime(): ?bool
    {
        return $this->was_due_on === null ? null : $this->done_on->lte($this->was_due_on);
    }
}
