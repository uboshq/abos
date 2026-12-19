<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ রেফার হয়ে আসা নতুন অতিথির একবারের কুপন — প্রচারের রেফারেল-কুপন থেকে, প্রথম বিউটি বিলে নিজে বসে
 *   ([[\App\Modules\Beauty\Customers\GuestReferrals::welcome()]]; পরিকল্পনার সারি ৪৫)।
 */
class ReferralWelcome extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_referral_welcomes';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return [];
    }
}
