<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * চুক্তির কোম্পানি-সারি: শেষের কত দিন আগে নবায়নের কথা, কত % বাড়িয়ে, খসড়া নিজে হবে কি না ([[ServiceContracts]])।
 */
class ContractSetting extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_contract_settings';

    protected $fillable = ['company_id', 'renew_days_before', 'renew_uplift_pct', 'draft_renewal'];

    protected function casts(): array
    {
        return ['renew_days_before' => 'integer', 'draft_renewal' => 'boolean', 'renew_uplift_pct' => 'decimal:2'];
    }
}
