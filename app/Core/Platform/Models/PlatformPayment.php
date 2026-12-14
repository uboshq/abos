<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ⭐ বিলের টাকা পাওয়া — bKash, Nagad, ব্যাংক, নগদ, কার্ড; রেফারেন্সসহ (১৫ ডিসেম্বর ২০২৬) */
final class PlatformPayment extends Model
{
    use HasPublicId;
    use IsAudited;

    public const METHODS = ['bkash', 'nagad', 'bank', 'cash', 'card'];

    protected $table = 'platform_payments';

    protected $fillable = ['receipt_no', 'vds', 'platform_invoice_id', 'amount', 'method', 'reference', 'received_on', 'recorded_by'];

    protected function casts(): array
    {
        return ['vds' => 'decimal:2', 'amount' => 'decimal:2', 'received_on' => 'date'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class, 'platform_invoice_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function auditCompanyId(): ?int
    {
        return (int) $this->invoice?->company_id;
    }

    public function auditBranchId(): ?int
    {
        return null;
    }
}
