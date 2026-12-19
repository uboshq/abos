<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ রেফারেলের পুরস্কার — নতুন অতিথির প্রথম পাকা বিলে যিনি নিয়ে এলেন তাঁর স্টোর-ক্রেডিট ([[\App\Modules\Beauty\Customers\GuestReferrals]];
 *   পরিকল্পনার সারি ৪৫)। এক অতিথির জন্য একবারই।
 */
class ReferralReward extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_referral_rewards';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }
}
