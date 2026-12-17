<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * ওয়েবসাইটে বসানো লিডের ফর্ম — এক শাখার, এক টোকেনে ডাকা ([[WebForms]]).
 */
class WebForm extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    /* ⛔ শাখার দেয়াল — অন্য শাখার ফর্ম আর তার লিড পর্দায় খোলে না; ওয়েবসাইটের জমা অতিথির পথ, দেয়াল সেখানে খাটে না */
    use ScopedToUserBranch;

    protected $table = 'crm_web_forms';

    protected $fillable = ['company_id', 'branch_id', 'name', 'token', 'consent_text', 'thank_you', 'per_hour_limit', 'is_active', 'owner_user_id'];

    /* ⛔ বাইরের লিংকের চাবি — JSON-এ নয় */
    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['per_hour_limit' => 'integer', 'is_active' => 'boolean'];
    }

    /** ⛔ বাইরের লিংকের চাবি অডিটে নয় — AuditEngine $hidden মানে না */
    public function auditIgnores(): array
    {
        return ['token'];
    }
}
