<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ বিউটি — বিউটি চালানো শাখার সময়, টাইমজোন, মুদ্রা আর অনলাইন বুকিংয়ের সীমা।
 */
class BranchProfile extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_branch_profiles';

    protected $guarded = ['id', 'public_id', 'company_id'];
}
