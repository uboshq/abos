<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * ইভেন্ট বা ওয়েবিনার ([[Events]])।
 */
class Event extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use ScopedToUserBranch;
    use HasPublicId;

    protected $table = 'crm_events';

    protected $fillable = ['company_id', 'branch_id', 'owner_user_id', 'title', 'about', 'starts_at', 'ends_at', 'place', 'online_link', 'seats', 'token', 'is_open', 'created_by'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'seats' => 'integer', 'is_open' => 'boolean'];
    }

    /** ⛔ বাইরের লিংকের চাবি অডিটে নয় — AuditEngine $hidden মানে না */
    public function auditIgnores(): array
    {
        return ['token'];
    }
}
