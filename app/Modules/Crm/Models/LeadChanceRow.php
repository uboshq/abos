<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⓘ লিডের সম্ভাবনা — [[LeadChance]]; রাতের ঘড়ি upsert-এ লেখে (মডেলের ঘটনা ছাড়া), তাই প্রতি রাতের নতুন অঙ্ক অডিটে ভিড় করে না */
class LeadChanceRow extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_lead_chances';

    protected $fillable = ['company_id', 'lead_id', 'chance', 'reasons', 'scored_at'];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'scored_at' => 'datetime', 'chance' => 'integer'];
    }
}
