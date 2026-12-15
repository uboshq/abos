<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class PlatformTicketMessage extends Model
{
    use \App\Core\Concerns\IsAudited;

    protected $fillable = ['platform_ticket_id', 'user_id', 'from_platform', 'internal', 'body'];

    protected function casts(): array
    {
        return ['from_platform' => 'boolean', 'internal' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
