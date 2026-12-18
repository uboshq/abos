<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * লিডের স্কোরের একটা নিয়ম — কোম্পানির নিজের কোড আর পয়েন্ট ([[LeadScoring]])।
 */
class ScoreRule extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_score_rules';

    protected $fillable = ['company_id', 'code', 'name_en', 'name_bn', 'points', 'is_active'];

    protected function casts(): array
    {
        return ['points' => 'integer', 'is_active' => 'boolean'];
    }
}
