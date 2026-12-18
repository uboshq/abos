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
 * এক ইনবক্সের একটা কথোপকথন — এক শাখা, এক মাধ্যম, এক ঠিকানা (মোবাইল বা ইমেইল) ([[Inbox]])।
 */
class Conversation extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserDealers;
    /* ⛔ শাখার দেয়াল — অন্য শাখার কথোপকথন পর্দার কোনো পথেই খোলে না ([[InboxController]]); গেটওয়ের পথ [[Inbox]] দেয়াল ছাড়া খোঁজে */
    use ScopedToUserBranch;

    protected $table = 'crm_conversations';

    protected $fillable = ['company_id', 'branch_id', 'channel', 'address', 'contact_name', 'customer_id', 'ticket_id', 'owner_user_id', 'status', 'unread', 'last_in_at', 'last_message_at', 'last_text', 'waiting_since', 'first_human_at', 'closed_at'];

    protected function casts(): array
    {
        return ['unread' => 'integer', 'last_in_at' => 'datetime', 'last_message_at' => 'datetime', 'waiting_since' => 'datetime', 'first_human_at' => 'datetime', 'closed_at' => 'datetime'];
    }
}
