<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * টিকিটে গ্রাহককে উত্তর বা ভেতরের নোট — শুধু যোগ হয়।
 */
class TicketMessage extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_ticket_messages';

    protected $fillable = ['company_id', 'ticket_id', 'body', 'is_internal', 'from_customer', 'author_user_id'];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean', 'from_customer' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('A ticket message is never edited — write a new one.');
        });

        static::deleting(function (): void {
            throw new LogicException('A ticket message is never deleted.');
        });
    }
}
