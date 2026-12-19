<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ সদস্যের সুবিধা বিলের একটা সেবার লাইনে — ছাড় বা ফ্রি সেশন ([[MembershipBenefits]]; পরিকল্পনা §৭-১০)।
 */
class MembershipBenefitUse extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const FREE = 'free';

    public const DISCOUNT = 'discount';

    protected $table = 'bw_membership_benefit_uses';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['amount_off' => 'decimal:4'];
    }
}
