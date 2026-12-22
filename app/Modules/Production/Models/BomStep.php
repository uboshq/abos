<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ BOM-এর এক ধাপ (routing operation) — কোন কাজের জায়গায়, এক ফলনে কত মিনিট, আর আদেশপ্রতি প্রস্তুতির মিনিট */
class BomStep extends Model
{
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    protected $table = 'prd_bom_steps';

    protected $fillable = ['bom_id', 'work_center_id', 'name', 'minutes', 'setup_minutes', 'sort'];

    protected function casts(): array
    {
        return ['minutes' => 'decimal:2', 'setup_minutes' => 'decimal:2', 'sort' => 'integer'];
    }

    protected function companyParent(): string
    {
        return 'bom';
    }

    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id')->withTrashed();
    }
}
