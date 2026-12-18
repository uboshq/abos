<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ CRM তৃতীয় ফাঁক ১১ — সুযোগে একজন মানুষের ভূমিকা ([[Contacts]]) */
class DealContact extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const ROLES = ['decision_maker', 'economic_buyer', 'champion', 'influencer', 'evaluator', 'user', 'other'];

    protected $table = 'crm_deal_contacts';

    protected $fillable = ['company_id', 'opportunity_id', 'contact_id', 'role', 'is_primary', 'added_by'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
