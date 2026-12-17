<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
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

    protected $table = 'commerce_referral_codes';

    protected $fillable = ['company_id', 'customer_id', 'code'];
}
