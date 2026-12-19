<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ৪২ — শাখার ১:১ মেইল কোন ভাগের বাক্স থেকে যায় (`mailbox` = Mail-এর বাক্সের public_id; [[SalesEmails]])। */
class BranchSender extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_branch_senders';

    protected $fillable = ['company_id', 'branch_id', 'mailbox', 'created_by'];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
