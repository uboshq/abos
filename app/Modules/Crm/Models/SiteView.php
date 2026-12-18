<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/** ⭐ CRM তৃতীয় ফাঁক ১৮ — একটা পাতা-দেখা ([[SiteTracker]]); দর্শক আর উইজেট ধরে ঘণ্টার সীমা আছে, তাই অডিটের ভার মাপা */
class SiteView extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'crm_site_views';

    protected $fillable = ['company_id', 'branch_id', 'visitor_id', 'path', 'title', 'referrer', 'at'];

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }
}
