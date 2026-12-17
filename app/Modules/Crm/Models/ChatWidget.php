<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ওয়েবসাইটের চ্যাট-উইজেট — টোকেনই দরজা, বার্তা নামে নিজের শাখার ইনবক্সে ([[LiveChat]])। */
class ChatWidget extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_chat_widgets';

    protected $fillable = ['company_id', 'branch_id', 'name', 'token', 'origins', 'greeting', 'hourly_cap', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean', 'hourly_cap' => 'integer'];

    /** @return list<string> */
    public function originList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->origins) ?: [])));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
