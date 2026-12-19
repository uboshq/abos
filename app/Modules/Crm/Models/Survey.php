<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\ScopedToUserDealers;
use Illuminate\Database\Eloquent\Model;

/**
 * একটা জরিপ — CSAT (১–৫) বা NPS (০–১০), এক মানুষের এক লিংক, একবারই উত্তর ([[Surveys]])।
 */
class Survey extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use ScopedToUserDealers;

    protected $table = 'crm_surveys';

    protected $fillable = ['company_id', 'branch_id', 'kind', 'customer_id', 'mobile', 'ticket_id', 'owner_user_id', 'token', 'status', 'sent_at', 'expires_at', 'answered_at', 'score', 'comment', 'followup_activity_id', 'skip_reason'];

    /* ⛔ বাইরের লিংকের চাবি — JSON-এ নয় */
    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'expires_at' => 'datetime', 'answered_at' => 'datetime', 'score' => 'integer'];
    }

    /** ⛔ বাইরের লিংকের চাবি অডিটে নয় — AuditEngine $hidden মানে না */
    public function auditIgnores(): array
    {
        return ['token'];
    }
}
