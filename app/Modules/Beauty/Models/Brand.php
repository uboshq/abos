<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — ব্র্যান্ড — চেহারা, সেবা-তালিকা আর দাম; একটা কোম্পানিতে কয়েকটা থাকতে পারে।
 */
class Brand extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_brands';

    protected $guarded = ['id', 'public_id', 'company_id'];
}
