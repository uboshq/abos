<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — সেবার রূপ (যেমন লম্বা চুল) — বাড়তি সময় আর দাম।
 */
class ServiceVariant extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_service_variants';

    /** money and shares come back as exact decimal strings, never a float */
    protected function casts(): array
    {
        return ['extra_price' => 'decimal:4'];
    }

    protected $guarded = ['id', 'public_id', 'company_id'];
}
