<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ D5ছ — ক্রেতার নিজের রেফারাল কোড ([[Referrals::codeFor()]])।
 *
 * @property int $id
 * @property int $customer_id
 * @property string $code
 */
class ReferralCode extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    protected $table = 'commerce_referral_codes';

    protected $fillable = ['company_id', 'customer_id', 'code'];
}
