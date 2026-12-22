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

    protected $fillable = ['bom_id', 'work_center_id', 'name', 'minutes', 'setup_minutes', 'sort', 'qc_spec_id'];

    protected function casts(): array
    {
        return ['minutes' => 'decimal:2', 'setup_minutes' => 'decimal:2', 'sort' => 'integer'];
    }

    protected function companyParent(): string
    {
        return 'bom';
    }

    /** @return BelongsTo<Bom, $this> */
    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class, 'bom_id');
    }

    /** @return BelongsTo<QcSpec, $this> ⭐ পরিদর্শন-বিন্দু — এই ধাপে এই ছক ধরে মাপা হয় ([[InProcessChecks]]) */
    public function qcSpec(): BelongsTo
    {
        return $this->belongsTo(QcSpec::class, 'qc_spec_id');
    }

    /** @return BelongsTo<WorkCenter, $this> */
    public function workCenter(): BelongsTo
    {
        return $this->belongsTo(WorkCenter::class, 'work_center_id')->withTrashed();
    }

    /** ⓘ অডিটের সারি মাথার কাগজের কোম্পানির খাতায় — প্রসঙ্গের নয় ([[BomLine::auditCompanyId()]]-এর একই কারণ) */
    public function auditCompanyId(): ?int
    {
        $id = $this->bom?->company_id;

        return $id === null ? null : (int) $id;
    }

    /** ⓘ BOM কোম্পানির মাস্টার, শাখার নয় — অডিটের সারিতে শাখা নেই */
    public function auditBranchId(): ?int
    {
        return null;
    }
}
