<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * সেবা-চুক্তির CRM-এর শর্ত ([[ServiceContracts]]): কটা অভিযোগ চুক্তিতে চলবে, CRM-এ কে দেখেন, নবায়নের কাজ খোলা হয়েছে কি না।
 * ⓘ `contract_id` Service-এর চুক্তি (svc_contracts) — বিদেশি চাবি নয়, যাতে Service ছাড়াও টেবিল দাঁড়ায়।
 */
class ContractTerm extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_contract_terms';

    protected $fillable = ['company_id', 'contract_id', 'tickets_limit', 'owner_user_id', 'renewal_told_at', 'renewal_activity_id'];

    protected function casts(): array
    {
        return ['tickets_limit' => 'integer', 'renewal_told_at' => 'datetime'];
    }
}
