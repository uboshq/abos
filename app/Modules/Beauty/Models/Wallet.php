<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি B3 — গ্রাহকের ওয়ালেট — কোম্পানিতে একটাই; ভরা (loaded) − খরচ (released) = জের ([[BeautyPrepaidStore]])।
 */
class Wallet extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_wallets';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['loaded' => 'decimal:4', 'released' => 'decimal:4'];
    }
}
