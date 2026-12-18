<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ ফাঁক ১৫০ — একটা দূরের সেশন: উপায়, শুরু, মিনিট, ফল, টীকা। ⛔ আইডি/পাসওয়ার্ড নয়। */
class RemoteSession extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const VIAS = ['anydesk', 'teamviewer', 'quick_assist', 'rustdesk', 'other'];

    public const OUTCOMES = ['fixed', 'partly', 'not_fixed', 'needs_bench'];

    protected $table = 'svc_remote_sessions';

    protected $fillable = ['company_id', 'job_card_id', 'via', 'started_at', 'minutes', 'outcome', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'minutes' => 'integer'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
