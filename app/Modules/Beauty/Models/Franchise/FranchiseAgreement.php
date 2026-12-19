<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Franchise;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি ফ্র্যাঞ্চাইজ — চুক্তি (ছয় ধরন, এলাকা, রয়্যালটি, মার্কেটিং ফান্ড, দাম, তথ্যের ভাগ); draft → disclosed → signed/active → ended/terminated। */
class FranchiseAgreement extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_franchise_agreements';

    protected $fillable = ['company_id', 'franchisee_company_id', 'parent_agreement_id', 'document_no', 'type', 'territory', 'exclusive', 'opening_schedule', 'initial_fee', 'royalty', 'marketing_percent', 'master_share_percent', 'management_fee_percent', 'profit_share_percent', 'price_mode', 'data_sharing', 'exit_data', 'starts_on', 'ends_on', 'renewal_terms', 'state', 'signed_on', 'end_reason', 'created_by'];

    protected function casts(): array
    {
        return ['territory' => 'array', 'exclusive' => 'boolean', 'opening_schedule' => 'array', 'initial_fee' => 'decimal:4', 'royalty' => 'array', 'marketing_percent' => 'decimal:4', 'master_share_percent' => 'decimal:4', 'management_fee_percent' => 'decimal:4', 'profit_share_percent' => 'decimal:4', 'starts_on' => 'date', 'ends_on' => 'date', 'signed_on' => 'date'];
    }

    /** ছয় ধরন (পরিকল্পনা ৪.১) */
    public const TYPES = ['unit', 'multi', 'area', 'master', 'conversion', 'management'];

    public const STATES = ['draft', 'disclosed', 'signed', 'active', 'ended', 'terminated'];

    /** রয়্যালটির চার রকম (পরিকল্পনা ৪.৩) — minimum বাকি তিনটার সাথেও বসে */
    public const ROYALTY_MODES = ['percent', 'fixed', 'tier'];

    public function franchisee(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Company::class, 'franchisee_company_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_agreement_id');
    }

    public function disclosures(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(FranchiseDisclosure::class, 'agreement_id')->orderByDesc('given_on');
    }

    public function runs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(RoyaltyRun::class, 'agreement_id')->orderByDesc('period');
    }

    public function isLive(): bool
    {
        return in_array($this->state, ['signed', 'active'], true);
    }
}
