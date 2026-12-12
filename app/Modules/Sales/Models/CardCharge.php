<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একটা কার্ড-চার্জ — সার্ভার অঙ্কটা ঠিক করে মেশিনে পাঠায়, মেশিন অনুমোদন নম্বর ফেরত দেয় ([[CardChargeService]])।
 *
 * ⓘ অবস্থা: `sent` (মেশিনে গেছে) → `approved` / `declined` / `cancelled`। ফিরে যাওয়া নেই।
 * ⛔ অনুমোদিত চার্জ একটাই রসিদে খরচ হয় (`voucher_id`) — একই স্লিপ দুই বিলে চলে না।
 */
class CardCharge extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const SENT = 'sent';

    public const APPROVED = 'approved';

    public const DECLINED = 'declined';

    public const CANCELLED = 'cancelled';

    protected $table = 'sal_card_charges';

    protected $fillable = [
        'company_id', 'card_terminal_id', 'bill_no', 'amount', 'status', 'approval_code', 'card_last4', 'scheme', 'rrn',
        'by_hand', 'requested_by', 'typed_by', 'decided_by', 'decided_at', 'voucher_id',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'by_hand' => 'boolean', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<CardTerminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(CardTerminal::class, 'card_terminal_id');
    }
}
