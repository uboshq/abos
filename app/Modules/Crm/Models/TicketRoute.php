<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * কে কখন টিকিট পেলেন, কেন ([[TicketRouting]])। kind: auto, manual, waiting। শুধু যোগ হয়।
 */
class TicketRoute extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_ticket_routes';

    public $timestamps = false;

    protected $fillable = ['company_id', 'ticket_id', 'kind', 'user_id', 'load_before', 'capacity', 'reason', 'routed_by', 'routed_at'];

    protected function casts(): array
    {
        return ['load_before' => 'integer', 'capacity' => 'integer', 'routed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('A ticket route is never edited.');
        });

        static::deleting(function (): void {
            throw new LogicException('A ticket route is never deleted.');
        });
    }
}
