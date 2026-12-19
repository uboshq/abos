<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি B3 — গ্রাহকের সদস্যপদ — দাম দিনে দিনে আয়ে যায় (released) ([[BeautyPrepaidStore]])।
 */
class Membership extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_memberships';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'released' => 'decimal:4', 'starts_on' => 'date', 'ends_on' => 'date', 'auto_renew' => 'boolean', 'frozen_until' => 'date', 'benefits' => 'array'];
    }
}
