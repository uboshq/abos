<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * একটা গ্রাহকের ওপরের প্রতিষ্ঠান — একই শাখার, শুধু সম্পর্ক, টাকার যোগ নেই ([[AccountTree]])।
 */
class AccountParent extends Model
{
    use ScopedToUserDealers;
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_account_parents';

    protected $fillable = ['company_id', 'customer_id', 'parent_customer_id', 'set_by'];
}
