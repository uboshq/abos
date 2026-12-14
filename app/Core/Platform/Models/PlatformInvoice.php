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

/**
 * ⭐ কোম্পানির মাসিক বিল (মালিক, ১৫ ডিসেম্বর ২০২৬) — [[\App\Core\Platform\Billing\PlatformBilling]] বানায়।
 * ⓘ এক কোম্পানির এক মাসে একটাই (unique company_id+period)। ⛔ মোছা নয় — বাতিল (void), কারণসহ।
 */
final class PlatformInvoice extends Model
{
    use HasPublicId;
    use IsAudited;

    public const OPEN = 'open';

    public const PARTLY = 'partly';

    public const PAID = 'paid';

    public const VOID = 'void';

    protected $table = 'platform_invoices';

    protected $fillable = ['number', 'company_id', 'period', 'issued_on', 'due_on', 'platform_plan_id', 'lines', 'subtotal', 'discount', 'vat', 'total', 'paid', 'status', 'created_by'];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date', 'due_on' => 'date', 'lines' => 'array',
            'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'vat' => 'decimal:2', 'total' => 'decimal:2', 'paid' => 'decimal:2',
        ];
    }

    public function due(): string
    {
        return bcsub((string) $this->total, (string) $this->paid, 2);
    }

    public function overdue(): bool
    {
        return in_array($this->status, [self::OPEN, self::PARTLY], true) && $this->due_on->lt(today());
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlatformPlan::class, 'platform_plan_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PlatformPayment::class);
    }

    public function notices(): HasMany
    {
        return $this->hasMany(PlatformBillNotice::class);
    }

    public function auditCompanyId(): ?int
    {
        return (int) $this->company_id;
    }

    public function auditBranchId(): ?int
    {
        return null;
    }
}
