<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি B3 — গ্রাহকের কেনা প্যাকেজ — দায়ের জের (price − released) আর প্রতিটা সেবার বাকি সেশন (lines) ([[BeautyPrepaidStore]])।
 */
class Package extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_packages';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'released' => 'decimal:4', 'lines' => 'array', 'unit_values' => 'array', 'branches' => 'array', 'starts_on' => 'date', 'expires_on' => 'date'];
    }
}
