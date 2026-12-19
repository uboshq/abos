<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * দেরির সিঁড়ির এক ধাপ — প্রতি টিকিটে প্রতি ধাপ একবার ([[SlaWatch]])। level: warning, first_answer_late, resolution_late।
 */
class TicketEscalation extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_ticket_escalations';

    public $timestamps = false;

    protected $fillable = ['company_id', 'ticket_id', 'level', 'holder_user_id', 'told_user_ids', 'due_at', 'at', 'reason'];

    protected function casts(): array
    {
        return ['told_user_ids' => 'array', 'due_at' => 'datetime', 'at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('An escalation step is never edited.');
        });

        static::deleting(function (): void {
            throw new LogicException('An escalation step is never deleted.');
        });
    }
}
