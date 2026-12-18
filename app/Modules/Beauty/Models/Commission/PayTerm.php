<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Commission;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি কমিশন — কর্মীর পাওনার ধরন: employee (কমিশন বেতনে), chair_rental (ভাড়া দেন, কমিশন নেই), freelance (সেবা ধরে পাওনা, বেতনে নয়)। */
class PayTerm extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_pay_terms';

    protected $fillable = ['company_id', 'professional_id', 'plan_id', 'model', 'rent_amount', 'freelance_percent'];

    protected function casts(): array
    {
        return ['rent_amount' => 'decimal:4', 'freelance_percent' => 'decimal:4'];
    }

    public const MODELS = ['employee', 'chair_rental', 'freelance'];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CommissionPlan::class, 'plan_id');
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Beauty\Models\Professional::class);
    }
}
