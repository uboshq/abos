<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * চুক্তির নিজের ঘণ্টা, অগ্রাধিকার প্রতি — থাকলে টিকিট এটাতেই চলে।
 */
class ContractSla extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_contract_sla';

    protected $fillable = ['company_id', 'contract_id', 'priority', 'first_hours', 'resolve_hours'];

    protected function casts(): array
    {
        return ['first_hours' => 'integer', 'resolve_hours' => 'integer'];
    }
}
