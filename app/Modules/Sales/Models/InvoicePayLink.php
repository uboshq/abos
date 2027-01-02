<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * একটা বিলের অনলাইনে পরিশোধের লিংক (২ জানুয়ারি ২০২৭; [[\App\Modules\Sales\Services\InvoicePayLinks]])।
 * ⓘ শাখা এখানে লেখা নেই — বিলের শাখাই লিংকের শাখা, আর বিল শাখার দেয়ালের ভেতরে।
 *
 * @property int $id
 * @property int $company_id
 * @property int $sales_invoice_id
 * @property Carbon $expires_at
 * @property Carbon|null $cancelled_at
 */
class InvoicePayLink extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'sal_pay_links';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['token_hash'];
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /** @return HasMany<InvoiceWebPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(InvoiceWebPayment::class, 'pay_link_id');
    }

    public function isOpen(): bool
    {
        return $this->cancelled_at === null && $this->expires_at->isFuture();
    }
}
