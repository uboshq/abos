<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⓘ লিডের সম্ভাবনা — [[LeadChance]]; রাতের ঘড়ি upsert-এ লেখে (মডেলের ঘটনা ছাড়া), তাই প্রতি রাতের নতুন অঙ্ক অডিটে ভিড় করে না */
class LeadModel extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_lead_models';

    protected $fillable = ['company_id', 'won', 'lost', 'weights', 'trained_at'];

    protected function casts(): array
    {
        return ['weights' => 'array', 'trained_at' => 'datetime', 'won' => 'integer', 'lost' => 'integer'];
    }
}
