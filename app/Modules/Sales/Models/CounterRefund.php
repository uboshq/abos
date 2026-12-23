<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ একটা টাকা ফেরত (CO, মালিকের OK ২১ ডিসেম্বর ২০২৬) — মাল ফেরতের টাকা যে পথে এসেছিল সে পথে, বা গ্রাহকের জমা নগদে।
 *   `parts` = `[{method_id|null, amount, reference|null}]` (null = নগদ, ড্রয়ার থেকে)। নিয়ম আর খাতা [[CounterRefunds]]-এ।
 */
class CounterRefund extends Model
{
    use ScopedToUserBranch;
    use \App\Core\Concerns\HasPublicId;
    use IsAudited;
    use BelongsToCompany;
    use \App\Core\Concerns\ScopedToUserDealers;

    /** মাল ফেরতের টাকা */
    public const RETURN = 'return';

    /** গ্রাহকের জমা টাকা নগদে ফেরত (গ্রাহকের পাতা) */
    public const ADVANCE = 'advance_cash';

    public const WAITING = 'waiting';

    public const PAID = 'paid';

    public const REJECTED = 'rejected';

    /** মালিক নিজে — দ্বিতীয় অনুমোদন লাগে না */
    public const SELF_APPROVED = 'self_approved';

    /** সীমার ভিতরে — কর্মচারী নিজেই (`sales.refund.staff_limit`) */
    public const WITHIN_LIMIT = 'within_limit';

    /** কাউন্টারে মালিকের পিন */
    public const OWNER_PIN = 'owner_pin';

    /** মালিকের কাছে অনুরোধ, তিনি ছাড়লেন */
    public const REQUEST = 'request';

    protected $table = 'sal_counter_refunds';

    protected $fillable = [
        'company_id', 'branch_id', 'customer_id', 'sales_invoice_id', 'sales_return_id', 'kind', 'amount', 'parts', 'reason',
        'status', 'approval', 'asked_by', 'approved_by', 'decided_at', 'voucher_ids',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'parts' => 'array', 'voucher_ids' => 'array', 'decided_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class, 'sales_return_id');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function isWaiting(): bool
    {
        return $this->status === self::WAITING;
    }
}
