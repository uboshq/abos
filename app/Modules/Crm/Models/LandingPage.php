<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * প্রচারণার নিজের পাতা, ভেতরে ওয়েব-ফর্ম ([[LandingPages]])।
 */
class LandingPage extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use ScopedToUserBranch;
    use HasPublicId;

    protected $table = 'crm_landing_pages';

    protected $fillable = ['company_id', 'branch_id', 'web_form_id', 'slug', 'title', 'intro', 'points', 'button_label', 'is_active', 'views', 'created_by'];

    protected function casts(): array
    {
        return ['points' => 'array', 'is_active' => 'boolean', 'views' => 'integer'];
    }
}
