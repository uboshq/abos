<?php

declare(strict_types=1);

namespace App\Modules\Production\Models;

use App\Core\Concerns\BelongsToCompanyThroughParent;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ পরিদর্শনের এক মাপ — তখনকার নাম, একক আর সীমাসহ (ছক পরে বদলালেও এই রায় বদলায় না) */
class InProcessCheckValue extends Model
{
    use BelongsToCompanyThroughParent;
    use HasPublicId;
    use IsAudited;

    protected $table = 'prd_inprocess_check_values';

    protected $fillable = ['check_id', 'spec_line_id', 'name', 'kind', 'unit', 'min_value', 'max_value', 'value', 'ok', 'passed'];

    protected function casts(): array
    {
        return ['min_value' => 'decimal:4', 'max_value' => 'decimal:4', 'value' => 'decimal:4', 'ok' => 'boolean', 'passed' => 'boolean'];
    }

    protected function companyParent(): string
    {
        return 'inspection';
    }

    /** @return BelongsTo<InProcessCheck, $this> */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(InProcessCheck::class, 'check_id');
    }

    public function auditCompanyId(): ?int
    {
        $id = $this->inspection?->company_id;

        return $id === null ? null : (int) $id;
    }

    public function auditBranchId(): ?int
    {
        $id = $this->inspection?->branch_id;

        return $id === null ? null : (int) $id;
    }
}
