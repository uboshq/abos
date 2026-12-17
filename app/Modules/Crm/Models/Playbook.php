<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** প্লেবুক — ধাপ অনুযায়ী প্রশ্ন, উত্তর ডিলে ([[Playbooks]], দ্বিতীয় ফাঁক ৫)। */
class Playbook extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_playbooks';

    protected $fillable = ['company_id', 'name', 'guidance', 'stage_id', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean', 'stage_id' => 'integer'];

    public function questions(): HasMany
    {
        return $this->hasMany(PlaybookQuestion::class)->orderBy('sort_order')->orderBy('id');
    }
}
