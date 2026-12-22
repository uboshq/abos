<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Commission;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ বিউটি কমিশন — কর্মীর পরিকল্পনা, চেয়ার-ভাড়া আর ফ্রিল্যান্সের হার। ধরন (staff / chair_rental / freelance) থাকে কর্মীর সারিতে, bw_professionals.engagement।
 *
 * @property array<string, mixed>|null $rules নিজের হারের নিয়ম ('array' cast — larastan casts() দেখে না)
 */
class PayTerm extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_pay_terms';

    protected $fillable = ['company_id', 'professional_id', 'plan_id', 'rent_amount', 'freelance_percent', 'rules'];

    protected function casts(): array
    {
        return ['rent_amount' => 'decimal:4', 'freelance_percent' => 'decimal:4', 'rules' => 'array'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CommissionPlan::class, 'plan_id');
    }

    public function professional(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Beauty\Models\Professional::class);
    }
}
