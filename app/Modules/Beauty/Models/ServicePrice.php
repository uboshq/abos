<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — ব্র্যান্ড/শাখা/কর্মীর স্তর ধরে দাম — সবচেয়ে নির্দিষ্টটা জেতে।
 */
class ServicePrice extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_service_prices';

    /** money and shares come back as exact decimal strings, never a float */
    protected function casts(): array
    {
        return ['price' => 'decimal:4'];
    }

    protected $guarded = ['id', 'public_id', 'company_id'];
}
