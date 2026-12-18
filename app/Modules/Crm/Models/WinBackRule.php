<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/** ⭐ CRM পঞ্চম ফাঁক ৩৯ — হারানো ডিল ফেরানোর নিয়ম ([[WinBack]]) */
class WinBackRule extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    use ScopedToUserBranch;

    protected $table = 'crm_winback_rules';

    protected $fillable = ['company_id', 'branch_id', 'reason', 'days', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'is_active' => 'boolean', 'branch_id' => 'integer'];
    }
}
