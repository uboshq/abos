<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * কথোপকথনের একটা বার্তা — আসা (in), যাওয়া (out) বা ভেতরের নোট (note)। লেখা কখনো বদলায় না, মোছে না;
 * শুধু পাঠানোর অবস্থা (status) এগোয়।
 */
class ConversationMessage extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_conversation_messages';

    protected $fillable = ['company_id', 'conversation_id', 'direction', 'kind', 'body', 'subject', 'external_id', 'sent_by_user_id', 'canned_reply_id', 'sms_outbox_id', 'status', 'at'];

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $message): void {
            if (array_diff(array_keys($message->getDirty()), ['status', 'updated_at']) !== []) {
                throw new LogicException('A message is never edited — only its delivery status moves.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('A message is never deleted.');
        });
    }
}
