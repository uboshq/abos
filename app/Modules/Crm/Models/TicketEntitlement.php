<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * টিকিটটা কোন চুক্তিতে, আর কী অবস্থায় — covered, exhausted, overridden। একবারই লেখা।
 */
class TicketEntitlement extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_ticket_entitlements';

    public $timestamps = false;

    protected $fillable = ['company_id', 'ticket_id', 'contract_id', 'state', 'reason', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('An entitlement decision is never edited.');
        });

        static::deleting(function (): void {
            throw new LogicException('An entitlement decision is never deleted.');
        });
    }
}
