<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ক্রেতার লগইনের এককালীন কোড (D5খ, 22 Dec 2026)। ⛔ কোড নিজে কোথাও নেই — কেবল HMAC ([[BuyerLogins]])।
 *
 * @property string $phone
 * @property string $code_hash
 * @property int $tries
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $used_at
 */
class BuyerCode extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_buyer_codes';

    protected $fillable = ['company_id', 'storefront_id', 'phone', 'code_hash', 'tries', 'expires_at', 'used_at', 'ip'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return ['tries' => 'integer', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    /** ⓘ কোডের ছাপ (HMAC) অডিটে নয়; চেষ্টার গোনা সারিতেই */
    public function auditIgnores(): array
    {
        return ['code_hash', 'tries'];
    }
}
