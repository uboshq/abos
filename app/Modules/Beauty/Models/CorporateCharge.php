<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ প্রতিষ্ঠানের নামে যাওয়া একটা বিউটি বিল, কার সেবা ([[\App\Modules\Beauty\Customers\CorporateAccounts]]; পরিকল্পনার সারি ৫৭)।
 */
class CorporateCharge extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_corporate_charges';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return [];
    }
}
