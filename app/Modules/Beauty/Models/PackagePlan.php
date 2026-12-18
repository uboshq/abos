<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি B3 — পারলারের প্যাকেজের ছাঁচ — দাম, মেয়াদের দিন, কোন সেবা কয় বার, কোন শাখায় চলে ([[BeautyPrepaidStore]])।
 */
class PackagePlan extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_package_plans';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'lines' => 'array', 'branches' => 'array', 'transferable' => 'boolean', 'is_active' => 'boolean'];
    }
}
