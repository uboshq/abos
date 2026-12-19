<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Linen;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ বিউটি §13-70 — তোয়ালে/লন্ড্রির জিনিস (কোম্পানির) আর শাখায় কম-পক্ষে কতটা পরিষ্কার থাকা চাই */
class LinenItem extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_linen_items';

    protected $fillable = ['company_id', 'name', 'min_clean', 'active'];

    protected function casts(): array
    {
        return ['min_clean' => 'integer', 'active' => 'boolean'];
    }
}
