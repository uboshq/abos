<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Commission;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি কমিশন — এক সারি (সেবা, পণ্য, টিপ, ধাপের বাড়তি, লক্ষ্যের বোনাস, আবার-বুকিং, ভাড়া, ফ্রিল্যান্স); open → approved → paid; মোছে না। */
class CommissionLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_commission_lines';

    protected $fillable = ['company_id', 'branch_id', 'professional_id', 'source', 'source_ref', 'base', 'amount', 'period', 'state', 'payroll_ref', 'accrual_ref', 'note', 'approved_by', 'approved_at', 'payroll_hold'];

    protected function casts(): array
    {
        return ['base' => 'decimal:4', 'amount' => 'decimal:4', 'approved_at' => 'datetime'];
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Beauty\Models\Professional::class);
    }
}
