<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — একটা সেবা — সময়, প্রস্তুতি/পরিষ্কার, রং বসার সময় (processing), দাম, ভ্যাট আর কোন পণ্য দিয়ে বিল হয়।
 */
class Service extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_services';

    /** money and shares come back as exact decimal strings, never a float */
    protected function casts(): array
    {
        return ['price' => 'decimal:4'];
    }

    protected $guarded = ['id', 'public_id', 'company_id'];
}
