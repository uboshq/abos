<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\Branch;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * ⭐ S6 — সেবা চুক্তি (AMC) বা বাড়তি ওয়ারেন্টি ([[ContractService]])।
 * ⓘ খসড়া → চালু (বিল কাউন্টারে) → মেয়াদ শেষ (তারিখ পেরোলে নিজেই) / বাতিল।
 */
class Contract extends Model
{
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use SoftDeletes;

    public const DOC_TYPE = 'SCN';

    public const AMC = 'amc';

    public const EXTENDED = 'extended_warranty';

    public const KINDS = [self::AMC, self::EXTENDED];

    public const LABOUR = 'labour';

    public const PARTS_AND_LABOUR = 'parts_and_labour';

    public const COVERS = [self::LABOUR, self::PARTS_AND_LABOUR];

    public const DRAFT = 'draft';

    public const ACTIVE = 'active';

    public const CANCELLED = 'cancelled';

    protected $table = 'svc_contracts';

    protected $fillable = ['company_id', 'branch_id', 'document_no', 'kind', 'customer_id', 'title', 'starts_on', 'ends_on', 'price',
        'covers', 'visits_per_year', 'terms', 'status', 'sales_invoice_id', 'cancel_reason', 'created_by', 'sla_respond_hours', 'sla_fix_hours', 'renewal_reminded_at', 'renewed_by_id'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'price' => 'decimal:4', 'visits_per_year' => 'integer', 'sla_respond_hours' => 'integer', 'sla_fix_hours' => 'integer', 'renewal_reminded_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ContractItem::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(ContractVisit::class)->orderBy('due_on');
    }

    /** ⭐ ফাঁক ১০৩ — এই চুক্তির নবায়ন (নতুন চুক্তি) */
    /** ⭐ ফাঁক ২৭৮ — এই চুক্তির আওতায় বসানো যন্ত্র */
    public function equipment(): HasMany
    {
        return $this->hasMany(Equipment::class);
    }

    public function renewedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_by_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Sales\Models\SalesInvoice::class, 'sales_invoice_id');
    }

    /** ⓘ পর্দার অবস্থা: চালু চুক্তির তারিখ পেরোলে "মেয়াদ শেষ" */
    public function state(?Carbon $on = null): string
    {
        $on ??= Carbon::today();
        if ($this->status === self::ACTIVE && $this->ends_on->lt($on)) {
            return 'expired';
        }

        return $this->status;
    }

    public function covers(Carbon $on): bool
    {
        return $this->status === self::ACTIVE && $this->starts_on->lte($on) && $this->ends_on->gte($on);
    }
}
