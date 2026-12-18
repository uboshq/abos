<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/** ⭐ CRM পঞ্চম ফাঁক ৩৯ — কোন হারানো ডিলের জন্য কাজ বসল ([[WinBack]]) */
class WinBackReminder extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    use ScopedToUserBranch;

    protected $table = 'crm_winback_reminders';

    protected $fillable = ['company_id', 'branch_id', 'rule_id', 'opportunity_id', 'activity_id'];
}
