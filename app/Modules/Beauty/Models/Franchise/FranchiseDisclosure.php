<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Franchise;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি ফ্র্যাঞ্চাইজ — তথ্যপত্র দেওয়া, প্রাপ্তি স্বীকার আর সইয়ের আগে ভাবার দিন। */
class FranchiseDisclosure extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_franchise_disclosures';

    protected $fillable = ['company_id', 'agreement_id', 'version', 'attachment_id', 'given_on', 'acknowledged_on', 'cooling_days', 'created_by'];

    protected function casts(): array
    {
        return ['given_on' => 'date', 'acknowledged_on' => 'date', 'cooling_days' => 'integer'];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(FranchiseAgreement::class, 'agreement_id');
    }

    /** সইয়ের আগের দিন যেদিন শেষ — দেওয়ার দিন + ভাবার দিন */
    public function coolingEnds(): \Illuminate\Support\Carbon
    {
        return $this->given_on->copy()->addDays((int) $this->cooling_days);
    }
}
