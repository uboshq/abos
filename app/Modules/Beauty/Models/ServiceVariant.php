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

    protected $guarded = ['id', 'public_id', 'company_id'];
}
