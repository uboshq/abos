<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * সুযোগের বিক্রির কৃতিত্বে একজনের ভাগ — সব ভাগ মিলে ১০০% ([[OpportunitySplits]])।
 */
class OpportunitySplit extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_opportunity_splits';

    protected $fillable = ['company_id', 'opportunity_id', 'user_id', 'share_pct'];

    protected function casts(): array
    {
        return ['share_pct' => 'decimal:2'];
    }
}
