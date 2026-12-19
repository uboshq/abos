<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Contracts\Drillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * অভিযোগ বা সেবার অনুরোধ ([[TicketDesk]])। status: open, in_progress, resolved, closed। ⛔ শাখার গ্রাহক।
 *
 * ⛔ শাখার দেয়াল (১৭ ডিসেম্বর ২০২৬, abos-64-এর টেস্ট): নম্বর জানলেও অন্য শাখার কর্মী অভিযোগ খুলতে, উত্তর দিতে বা বদলাতে পারেন না — ৪০৪।
 */
class Ticket extends Model implements Drillable
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use ScopedToUserDealers;

    protected $table = 'crm_tickets';

    protected $fillable = ['company_id', 'branch_id', 'ticket_no', 'customer_id', 'contact_name', 'contact_mobile', 'invoice_id', 'subject', 'description', 'category', 'channel', 'priority', 'status', 'assignee_user_id', 'first_response_due', 'resolve_due', 'first_responded_at', 'resolved_at', 'closed_at', 'escalated_at', 'csat_score', 'created_by'];

    /**
     * ⭐ সময় পেরোনো — খোলা বা চলমান, আর সমাধানের সময়সীমা পার (CRM সপ্তম তালিকা ১; হোমের সংখ্যা আর তালিকা একই scope)।
     *
     * @param  \Illuminate\Database\Eloquent\Builder<self>  $query
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public function scopeLate(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereIn('status', ['open', 'in_progress'])
            ->whereNotNull('resolve_due')
            ->where('resolve_due', '<', now());
    }

    protected function casts(): array
    {
        return ['first_response_due' => 'datetime', 'resolve_due' => 'datetime', 'first_responded_at' => 'datetime', 'resolved_at' => 'datetime', 'closed_at' => 'datetime', 'escalated_at' => 'datetime', 'csat_score' => 'integer'];
    }

    /** খোলা = open বা in_progress */
    public function isOpen(): bool
    {
        return in_array($this->status, ['open', 'in_progress'], true);
    }

    // ── Drillable — নিয়ম ১ ────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'crm_ticket';
    }

    public function drillDocumentNo(): string
    {
        return (string) $this->ticket_no;
    }

    public function drillLabel(): string
    {
        return (string) $this->subject;
    }

    public function drillRoute(): array
    {
        return ['crm.ticket.show', ['ticket' => $this->id]];
    }

    /**
     * টিকিটের বার্তা — গ্রাহকের পোর্টাল এই পথেই পড়ে (নিজের টিকিট থেকে, আইডি ধরে আলাদা কোয়েরি নয়)।
     *
     * @return HasMany<TicketMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(TicketMessage::class, 'ticket_id');
    }
}
